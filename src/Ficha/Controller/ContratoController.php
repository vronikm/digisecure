<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Controller;

use DigiSecure\Ficha\Application\Contrato\ConfigurarContratoService;
use DigiSecure\Ficha\Application\Contrato\ContratoLaboralService;
use DigiSecure\Ficha\Application\Contrato\DocumentosContratacionService;
use DigiSecure\Ficha\Domain\Contrato\ContratoPlantilla;
use DigiSecure\Ficha\Infrastructure\FichaRepository;
use DigiSecure\Kernel\Http\FlashBag;
use DigiSecure\Kernel\Http\Request;
use DigiSecure\Kernel\Http\Response;
use DigiSecure\Kernel\View\ViewRenderer;
use DigiSecure\Security\Auth\AuthenticatedUser;
use DigiSecure\Security\Csrf\CsrfGuard;
use DigiSecure\Shared\Domain\DomainException;

/**
 * Contratacion laboral del empleado.
 *
 * Rutas:
 *   GET|POST /configuracion/contrato           (configuracion.contrato)
 *   GET|POST /guardias/{id}/contratacion        (guardias.editar) datos laborales
 *   GET      /guardias/{id}/contrato.pdf        (guardias.editar) contrato de trabajo
 *   GET      /guardias/{id}/aviso-iess.pdf      (guardias.editar) datos para el IESS
 *
 * Los PDF y el formulario llevan sueldo y cedula: se piden con
 * guardias.editar (no basta guardias.ver) y nunca para el autoservicio.
 */
final class ContratoController
{
    private const CAMPOS = ['fecha_ingreso', 'cargo', 'sueldo', 'horas_semanales', 'lugar_trabajo'];
    private const CAMPOS_CONFIG = ['representante_legal', 'representante_cedula', 'cargo_sugerido', 'sueldo_sugerido', 'horas_semanales', 'texto_plantilla'];

    public function __construct(
        private readonly ViewRenderer $view,
        private readonly FlashBag $flash,
        private readonly FichaRepository $fichas,
        private readonly ContratoLaboralService $contratos,
        private readonly ConfigurarContratoService $configuracion,
        private readonly DocumentosContratacionService $documentos,
    ) {
    }

    // ------------------------------------------------------------------
    // Configuracion -> Contrato de trabajo
    // ------------------------------------------------------------------

    public function configuracion(Request $request, CsrfGuard $csrf): Response
    {
        return $this->vistaConfiguracion($request, $csrf, $this->configuracion->vista());
    }

    public function guardarConfiguracion(Request $request, CsrfGuard $csrf): Response
    {
        $user = $this->usuario($request);
        $input = [];
        foreach (self::CAMPOS_CONFIG as $campo) {
            $input[$campo] = (string) $request->post($campo, '');
        }
        $restaurar = (string) $request->post('accion', '') === 'restaurar';

        try {
            $this->configuracion->guardar($input, $restaurar, $user->id, $request->clientIp());
        } catch (DomainException $e) {
            $vista = ['texto' => $input['texto_plantilla'], 'usa_modelo_base' => false] + $input;
            return $this->vistaConfiguracion($request, $csrf, $vista, $e->getMessage());
        }

        $this->flash->success(
            $restaurar ? 'Se restauró el modelo base del contrato.' : 'La configuración del contrato quedó guardada.',
            'Contrato de trabajo',
        );

        return Response::redirect($this->securePath($request, '/configuracion/contrato'));
    }

    // ------------------------------------------------------------------
    // Datos laborales de una ficha
    // ------------------------------------------------------------------

    public function formulario(Request $request, CsrfGuard $csrf, string $id): Response
    {
        $ficha = $this->fichaDelPersonal($request, $id);
        if ($ficha === null) {
            return $this->view->response('errors/404', [], 404);
        }

        return $this->vistaFormulario($request, $csrf, $ficha, $this->contratos->valoresFormulario($id, date('Y-m-d')));
    }

    public function guardar(Request $request, CsrfGuard $csrf, string $id): Response
    {
        $ficha = $this->fichaDelPersonal($request, $id);
        if ($ficha === null) {
            return $this->view->response('errors/404', [], 404);
        }
        $input = [];
        foreach (self::CAMPOS as $campo) {
            $input[$campo] = trim((string) $request->post($campo, ''));
        }

        try {
            $this->contratos->registrarDesdeFicha($id, $input, $this->usuario($request)->id, $request->clientIp());
        } catch (DomainException $e) {
            return $this->vistaFormulario($request, $csrf, $ficha, $input, $e->getMessage());
        }

        $this->flash->success('Ya puedes descargar el contrato y la hoja para el aviso de entrada al IESS.', 'Datos de contratación guardados');

        return Response::redirect($this->securePath($request, "/guardias/{$id}"));
    }

    // ------------------------------------------------------------------
    // PDF
    // ------------------------------------------------------------------

    public function contratoPdf(Request $request, string $id): Response
    {
        return $this->pdf($request, $id, fn(string $uid, string $ip): array => $this->documentos->contrato($id, $uid, $ip));
    }

    public function avisoIessPdf(Request $request, string $id): Response
    {
        return $this->pdf($request, $id, fn(string $uid, string $ip): array => $this->documentos->avisoEntradaIess($id, $uid, $ip));
    }

    /**
     * @param callable(string, string): array{pdf: string, filename: string} $generar
     */
    private function pdf(Request $request, string $id, callable $generar): Response
    {
        $user = $this->usuario($request);
        if ($user->esAutoservicio()) {
            return $this->view->response('errors/404', [], 404);
        }

        try {
            $r = $generar($user->id, $request->clientIp());
        } catch (DomainException $e) {
            $this->flash->warning($e->getMessage(), 'No se pudo generar el documento');
            return Response::redirect($this->securePath($request, "/guardias/{$id}"));
        }

        return new Response(
            status: Response::STATUS_OK,
            body: $r['pdf'],
            headers: [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $r['filename'] . '"',
                'Content-Length' => (string) \strlen($r['pdf']),
                'Cache-Control' => 'private, no-store',
                'Pragma' => 'no-cache',
            ],
        );
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $vista
     */
    private function vistaConfiguracion(Request $request, CsrfGuard $csrf, array $vista, ?string $error = null): Response
    {
        return $this->view->response('contrato/configuracion', [
            'user' => $this->usuario($request),
            'csrfToken' => $csrf->token(),
            'currentPath' => $request->path,
            'config' => $vista,
            'variables' => ContratoPlantilla::VARIABLES,
            'error' => $error,
        ], $error !== null ? 422 : 200);
    }

    /**
     * @param array<string, mixed> $ficha
     * @param array<string, string> $valores
     */
    private function vistaFormulario(Request $request, CsrfGuard $csrf, array $ficha, array $valores, ?string $error = null): Response
    {
        return $this->view->response('contrato/datos', [
            'user' => $this->usuario($request),
            'csrfToken' => $csrf->token(),
            'currentPath' => $request->path,
            'ficha' => $ficha,
            'valores' => $valores,
            'error' => $error,
        ], $error !== null ? 422 : 200);
    }

    /** @return array<string, mixed>|null */
    private function fichaDelPersonal(Request $request, string $id): ?array
    {
        if ($this->usuario($request)->esAutoservicio()) {
            return null;
        }

        return $this->fichas->findFichaById($id);
    }

    private function usuario(Request $request): AuthenticatedUser
    {
        $user = $request->attribute('auth_user');
        if (!$user instanceof AuthenticatedUser) {
            throw new \RuntimeException('Usuario no autenticado.');
        }

        return $user;
    }

    private function securePath(Request $request, string $path): string
    {
        $formatter = $request->attribute('secure_url');
        if (!\is_callable($formatter)) {
            return $path;
        }
        try {
            $secure = $formatter($path);
        } catch (\Throwable) {
            return $path;
        }

        return \is_string($secure) && $secure !== '' ? $secure : $path;
    }
}

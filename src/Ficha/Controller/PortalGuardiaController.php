<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Controller;

use DigiSecure\Kernel\Error\ErrorHandler;
use DigiSecure\Kernel\Http\Request;
use DigiSecure\Kernel\Http\Response;
use DigiSecure\Kernel\View\ViewRenderer;
use DigiSecure\Ficha\Application\ResumenPortalGuardiaService;
use DigiSecure\Security\Auth\AuthenticatedUser;
use DigiSecure\Security\Csrf\CsrfGuard;
use DigiSecure\Kernel\Http\FlashBag;

/**
 * Portal del guardia contratado (rol 'guardia').
 *
 *   GET /mi-portal             portada: documentos por corregir/vencer y asignaciones
 *   GET /mi-portal/ficha       lleva a su ficha (solo lectura)
 *   GET /mi-portal/documentos  lleva a su expediente documental
 *
 * Las rutas no reciben IDs: siempre se resuelve la ficha del usuario en sesion.
 * Quien no es guardia de portal vuelve al dashboard.
 */
final class PortalGuardiaController
{
    public function __construct(
        private readonly ViewRenderer $view,
        private readonly ResumenPortalGuardiaService $resumen,
        private readonly ErrorHandler $errorHandler,
        private readonly FlashBag $flash,
    ) {
    }

    public function index(Request $request, CsrfGuard $csrf): Response
    {
        $user = $request->attribute('auth_user');
        if (!$user instanceof AuthenticatedUser || !$user->esGuardiaPortal()) {
            return Response::redirect('/dashboard');
        }

        $error = false;
        try {
            $datos = $this->resumen->resumen($user->id);
        } catch (\Throwable $e) {
            $this->errorHandler->report($e);
            $error = true;
            $datos = ['ficha' => null, 'expediente_id' => null, 'documentos' => null, 'asignaciones' => []];
        }

        return $this->view->response('portal/index', [
            'user' => $user,
            'csrfToken' => $csrf->token(),
            'currentPath' => $request->path,
            'error' => $error,
            'diasAviso' => ResumenPortalGuardiaService::DIAS_AVISO,
        ] + $datos);
    }

    public function ficha(Request $request): Response
    {
        return $this->irA($request, '');
    }

    public function documentos(Request $request): Response
    {
        return $this->irA($request, '/expediente');
    }

    private function irA(Request $request, string $sufijo): Response
    {
        $user = $request->attribute('auth_user');
        if (!$user instanceof AuthenticatedUser || !$user->esGuardiaPortal()) {
            return Response::redirect('/dashboard');
        }

        $ficha = $this->resumen->resumen($user->id)['ficha'];
        if ($ficha === null) {
            $this->flash->info('Todavía no encontramos tu ficha. Comunícate con Talento Humano.');
            return Response::redirect('/mi-portal');
        }

        return Response::redirect($this->securePath($request, '/guardias/' . (string) $ficha['id'] . $sufijo));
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

<?php

declare(strict_types=1);

namespace DigiSecure\Kernel\Middleware;

use DigiSecure\Kernel\Http\Request;
use DigiSecure\Kernel\Http\Response;
use DigiSecure\Security\Auth\AuthenticatedUser;

/**
 * Confina al guardia contratado (unico rol 'guardia') a su portal:
 * inicio /mi-portal, su ficha en solo lectura, su expediente documental
 * (ver y cargar renovaciones), su perfil y cambio de contraseña.
 *
 * Es la contraparte de AspiranteGateMiddleware para el empleado ya contratado.
 * La propiedad real de la ficha/documento se valida otra vez en los
 * controladores (AuthenticatedUser::esAutoservicio()).
 *
 * Debe ejecutarse DESPUES de AuthenticationMiddleware (necesita 'auth_user').
 */
final class GuardiaPortalGateMiddleware implements MiddlewareInterface
{
    public const INICIO = '/mi-portal';

    /** Rutas exactas permitidas. */
    private const PERMITIDAS = [
        self::INICIO,
        '/mi-portal/ficha',
        '/mi-portal/documentos',
        '/perfil',
        '/perfil/password',
        '/logout',
    ];

    /** Rutas que encajan en un patron pero no son del guardia. */
    private const EXCLUIDAS = [
        '/guardias/crear',
        '/guardias/prefill',
    ];

    private const PREFIJOS = [
        '/assets/',
    ];

    /**
     * Rutas con IDs tokenizados o planos. Sin /editar, /revision, /completar,
     * PDFs ni historial: la ficha del empleado es de solo lectura para el.
     */
    private const PATRONES = [
        '#^/guardias/[A-Za-z0-9_-]+$#',
        '#^/guardias/[A-Za-z0-9_-]+/(croquis|foto)$#',
        '#^/guardias/[A-Za-z0-9_-]+/expediente$#',
        '#^/expedientes/[A-Za-z0-9_-]+/documento/[A-Za-z0-9_-]+$#',
        '#^/expedientes/documento/[A-Za-z0-9_-]+$#',
        '#^/expedientes/documento/[A-Za-z0-9_-]+/(descargar|ver)$#',
    ];

    public function process(Request $request, RequestHandlerInterface $next): Response
    {
        $user = $request->attribute('auth_user');

        if (!$user instanceof AuthenticatedUser || !$user->esGuardiaPortal()) {
            return $next->handle($request);
        }

        if (self::permitida($request->path)) {
            return $next->handle($request);
        }

        if ($request->isAjax()) {
            return Response::json(['error' => 'Acceso denegado'], 403);
        }

        return Response::redirect(self::INICIO);
    }

    public static function permitida(string $path): bool
    {
        if (in_array($path, self::PERMITIDAS, true)) {
            return true;
        }

        if (in_array($path, self::EXCLUIDAS, true)) {
            return false;
        }

        foreach (self::PREFIJOS as $prefijo) {
            if (str_starts_with($path, $prefijo)) {
                return true;
            }
        }

        foreach (self::PATRONES as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }
}

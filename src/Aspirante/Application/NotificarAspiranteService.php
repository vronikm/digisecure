<?php

declare(strict_types=1);

namespace DigiSecure\Aspirante\Application;

use DigiSecure\Aspirante\Infrastructure\AspiranteRepository;
use DigiSecure\Aspirante\Infrastructure\AvisosAspiranteMailer;
use DigiSecure\Kernel\Error\ErrorHandler;

/**
 * Avisa por correo al aspirante / guardia cuando el personal toma una
 * decision sobre su proceso. Es un efecto secundario: si el correo falla se
 * reporta y la accion del personal (rechazar, devolver, contratar) sigue
 * valida. Nunca lanza excepciones; cada metodo devuelve true solo si el
 * correo salio, para que la pantalla no prometa un aviso que no llego.
 */
final class NotificarAspiranteService
{
    public function __construct(
        private readonly AspiranteRepository $repo,
        private readonly AvisosAspiranteMailer $mailer,
        private readonly ErrorHandler $errorHandler,
        private readonly string $appUrl,
    ) {
    }

    public function documentoRechazado(string $fichaId, string $documento, string $motivo): bool
    {
        return $this->seguro(function () use ($fichaId, $documento, $motivo): bool {
            $c = $this->repo->contactoAutoservicioDeFicha($fichaId);
            return $c !== null && $this->mailer->documentoRechazado($c['email'], $c['nombres'], $documento, $motivo, $this->url('/login'));
        });
    }

    public function fichaDevuelta(string $fichaId, string $observaciones): bool
    {
        return $this->seguro(function () use ($fichaId, $observaciones): bool {
            $c = $this->repo->contactoAutoservicioDeFicha($fichaId);
            return $c !== null && $this->mailer->fichaDevuelta($c['email'], $c['nombres'], $observaciones, $this->url('/login'));
        });
    }

    public function contratado(string $aspiranteId): bool
    {
        return $this->seguro(function () use ($aspiranteId): bool {
            $a = $this->repo->findDetalle($aspiranteId);
            return $a !== null && trim((string) ($a['correo'] ?? '')) !== ''
                && $this->mailer->contratado((string) $a['correo'], (string) ($a['nombres'] ?? ''), $this->url('/login'));
        });
    }

    public function postulacionCerrada(string $aspiranteId): bool
    {
        return $this->seguro(function () use ($aspiranteId): bool {
            $a = $this->repo->findDetalle($aspiranteId);
            // Solo a quien verifico su correo: evita escribir a direcciones
            // que nunca se confirmaron.
            return $a !== null && (int) ($a['email_verificado'] ?? 0) === 1 && trim((string) ($a['correo'] ?? '')) !== ''
                && $this->mailer->postulacionCerrada((string) $a['correo'], (string) ($a['nombres'] ?? ''));
        });
    }

    private function url(string $ruta): string
    {
        return rtrim($this->appUrl, '/') . $ruta;
    }

    /**
     * @param callable(): bool $envio
     */
    private function seguro(callable $envio): bool
    {
        try {
            return $envio();
        } catch (\Throwable $e) {
            $this->errorHandler->report($e);
            return false;
        }
    }
}

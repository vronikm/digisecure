<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Application;

use DigiSecure\Ficha\Domain\Enum\EstadoFicha;
use DigiSecure\Ficha\Infrastructure\FichaRepository;
use DigiSecure\Security\Audit\AuditLogger;
use DigiSecure\Shared\Domain\DomainException;

/**
 * Talento Humano devuelve una ficha EN_REVISION a BORRADOR con observaciones,
 * para que el aspirante corrija sus datos y la vuelva a enviar.
 *
 * Las observaciones quedan en la auditoria ('ficha.devuelta'); de ahi las lee
 * el panel del aspirante (FichaRepository::ultimaDevolucionVigente). El aviso
 * por correo lo dispara el controlador despues de esta operacion.
 */
final class DevolverFichaService
{
    public const MIN_OBSERVACIONES = 10;
    public const MAX_OBSERVACIONES = 2000;

    public function __construct(
        private readonly FichaRepository $fichas,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return string observaciones normalizadas (las que se guardaron)
     * @throws DomainException
     */
    public function execute(string $fichaId, string $observaciones, string $usuarioId, string $ip): string
    {
        $observaciones = self::normalizar($observaciones);
        $largo = mb_strlen($observaciones);
        if ($largo < self::MIN_OBSERVACIONES) {
            throw new DomainException('Escribe qué debe corregir el aspirante (mínimo ' . self::MIN_OBSERVACIONES . ' caracteres).');
        }
        if ($largo > self::MAX_OBSERVACIONES) {
            throw new DomainException('Las observaciones no pueden superar ' . self::MAX_OBSERVACIONES . ' caracteres.');
        }

        $ficha = $this->fichas->findFichaById($fichaId);
        if ($ficha === null) {
            throw new DomainException('Ficha no encontrada.');
        }
        if ((string) ($ficha['estado'] ?? '') !== EstadoFicha::EN_REVISION->value) {
            throw new DomainException('Solo se puede devolver una ficha que está en revisión.');
        }

        $this->fichas->update($fichaId, [
            'estado' => EstadoFicha::BORRADOR->value,
            'updated_by' => $usuarioId,
        ]);

        $this->audit->log(
            'ficha.devuelta',
            $usuarioId,
            'ficha',
            $fichaId,
            detalles: [
                'estado_anterior' => EstadoFicha::EN_REVISION->value,
                'estado_nuevo' => EstadoFicha::BORRADOR->value,
                'correlativo' => (string) ($ficha['correlativo'] ?? ''),
                'observaciones' => $observaciones,
            ],
            nivel: 'info',
            ip: $ip,
        );

        return $observaciones;
    }

    /** Quita espacios sobrantes y limita los saltos de linea consecutivos. */
    public static function normalizar(string $texto): string
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $texto = (string) preg_replace("/[ \t]+/u", ' ', $texto);
        $texto = (string) preg_replace("/\n{3,}/", "\n\n", $texto);

        return trim($texto);
    }
}

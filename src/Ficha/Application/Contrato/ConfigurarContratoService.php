<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Application\Contrato;

use DigiSecure\Ficha\Domain\Contrato\ContratoPlantilla;
use DigiSecure\Ficha\Domain\Contrato\DatosContratacion;
use DigiSecure\Ficha\Infrastructure\ContratoLaboralRepository;
use DigiSecure\Security\Audit\AuditLogger;
use DigiSecure\Shared\Domain\DomainException;

/**
 * Configuracion -> Contrato de trabajo: representante legal que firma,
 * valores sugeridos al contratar y texto del contrato.
 */
final class ConfigurarContratoService
{
    public const TEXTO_MAXIMO = 60000;

    public function __construct(
        private readonly ContratoLaboralRepository $repo,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return array{representante_legal: string, representante_cedula: string, cargo_sugerido: string,
     *               sueldo_sugerido: string, horas_semanales: string, texto: string, usa_modelo_base: bool}
     */
    public function vista(): array
    {
        $c = $this->repo->configuracion() ?? [];
        $texto = isset($c['texto_plantilla']) && trim((string) $c['texto_plantilla']) !== '' ? (string) $c['texto_plantilla'] : null;

        return [
            'representante_legal' => (string) ($c['representante_legal'] ?? ''),
            'representante_cedula' => (string) ($c['representante_cedula'] ?? ''),
            'cargo_sugerido' => (string) ($c['cargo_sugerido'] ?? 'Guardia de seguridad'),
            'sueldo_sugerido' => isset($c['sueldo_sugerido']) ? (string) $c['sueldo_sugerido'] : '',
            'horas_semanales' => (string) ($c['horas_semanales'] ?? DatosContratacion::HORAS_MAXIMAS),
            'texto' => $texto ?? ContratoPlantilla::MODELO_BASE,
            'usa_modelo_base' => $texto === null,
        ];
    }

    /** Texto vigente del contrato (el propio de la empresa o el modelo base). */
    public function textoVigente(): string
    {
        return $this->vista()['texto'];
    }

    /**
     * @param array<string, mixed> $input
     * @throws DomainException
     */
    public function guardar(array $input, bool $restaurarModeloBase, string $usuarioId, string $ip): void
    {
        $errores = [];
        $limpiar = static fn(mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v));

        $representante = $limpiar($input['representante_legal'] ?? '');
        if (mb_strlen($representante) > 160) {
            $errores[] = 'El nombre del representante legal no puede superar 160 caracteres.';
        }
        $cedula = $limpiar($input['representante_cedula'] ?? '');
        if ($cedula !== '' && preg_match('/^\d{10}$/', $cedula) !== 1) {
            $errores[] = 'La cédula del representante debe tener 10 dígitos.';
        }
        $cargo = $limpiar($input['cargo_sugerido'] ?? '');
        if (mb_strlen($cargo) < 3 || mb_strlen($cargo) > 120) {
            $errores[] = 'El cargo sugerido debe tener entre 3 y 120 caracteres.';
        }
        $sueldoTexto = $limpiar($input['sueldo_sugerido'] ?? '');
        $sueldo = $sueldoTexto !== '' ? DatosContratacion::normalizarMonto($sueldoTexto) : null;
        if ($sueldoTexto !== '' && $sueldo === null) {
            $errores[] = 'El sueldo sugerido no es un monto válido.';
        }
        $horasTexto = $limpiar($input['horas_semanales'] ?? '');
        $horas = ctype_digit($horasTexto) ? (int) $horasTexto : 0;
        if ($horas < 1 || $horas > DatosContratacion::HORAS_MAXIMAS) {
            $errores[] = 'Las horas semanales sugeridas deben estar entre 1 y ' . DatosContratacion::HORAS_MAXIMAS . '.';
        }

        $texto = null;
        if (!$restaurarModeloBase) {
            $texto = trim(str_replace(["\r\n", "\r"], "\n", (string) ($input['texto_plantilla'] ?? '')));
            if ($texto === '' || $texto === trim(ContratoPlantilla::MODELO_BASE)) {
                $texto = null;
            } elseif (mb_strlen($texto) > self::TEXTO_MAXIMO) {
                $errores[] = 'El texto del contrato es demasiado largo.';
            } else {
                $desconocidas = ContratoPlantilla::variablesDesconocidas($texto);
                if ($desconocidas !== []) {
                    $errores[] = 'El texto tiene variables que el sistema no reconoce: ' . implode(', ', $desconocidas) . '.';
                }
            }
        }

        if ($errores !== []) {
            throw new DomainException(implode(' ', $errores));
        }

        $this->repo->guardarConfiguracion([
            'representante_legal' => $representante !== '' ? $representante : null,
            'representante_cedula' => $cedula !== '' ? $cedula : null,
            'cargo_sugerido' => $cargo,
            'sueldo_sugerido' => $sueldo,
            'horas_semanales' => $horas,
            'texto_plantilla' => $texto,
        ], $usuarioId);

        $this->audit->log(
            'contrato.configuracion_actualizada',
            $usuarioId,
            'contrato_configuracion',
            null,
            detalles: ['modelo_base' => $texto === null, 'largo_texto' => $texto !== null ? mb_strlen($texto) : 0],
            ip: $ip,
        );
    }
}

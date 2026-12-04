<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Domain\Contrato;

use DigiSecure\Shared\Domain\DomainException;

/**
 * Datos de la relacion laboral que se capturan al contratar: alimentan el
 * contrato de trabajo y la hoja para el aviso de entrada al IESS.
 *
 * Inmutable y siempre valido: solo se construye con desdeFormulario().
 */
final class DatosContratacion
{
    /** Jornada ordinaria maxima semanal (Codigo del Trabajo). */
    public const HORAS_MAXIMAS = 40;
    public const TIPO_CONTRATO = 'INDEFINIDO';
    public const PERIODO_PRUEBA_DIAS = 90;
    /** Una fecha de ingreso mas lejana que esto suele ser un error de tipeo. */
    private const DIAS_FUTURO_MAXIMO = 90;

    private function __construct(
        public readonly string $fechaIngreso,
        public readonly string $cargo,
        public readonly string $sueldo,
        public readonly int $horasSemanales,
        public readonly ?string $lugarTrabajo,
    ) {
    }

    /**
     * @param array<string, mixed> $input campos fecha_ingreso, cargo, sueldo, horas_semanales, lugar_trabajo
     * @throws DomainException con todos los errores encontrados
     */
    public static function desdeFormulario(array $input, string $hoy): self
    {
        $errores = [];

        $fecha = trim((string) ($input['fecha_ingreso'] ?? ''));
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if ($f === false || $f->format('Y-m-d') !== $fecha) {
            $errores[] = 'Indica una fecha de ingreso válida.';
        } else {
            $limite = (new \DateTimeImmutable($hoy))->modify('+' . self::DIAS_FUTURO_MAXIMO . ' days');
            if ($f > $limite) {
                $errores[] = 'La fecha de ingreso no puede ser posterior a ' . $limite->format('d/m/Y') . '.';
            } elseif ($f < new \DateTimeImmutable('1990-01-01')) {
                $errores[] = 'La fecha de ingreso es demasiado antigua.';
            }
        }

        $cargo = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['cargo'] ?? '')));
        if (mb_strlen($cargo) < 3 || mb_strlen($cargo) > 120) {
            $errores[] = 'El cargo debe tener entre 3 y 120 caracteres.';
        }

        $sueldo = self::normalizarMonto((string) ($input['sueldo'] ?? ''));
        if ($sueldo === null) {
            $errores[] = 'Indica el sueldo mensual en dólares (por ejemplo 482.00).';
        }

        $horasTexto = trim((string) ($input['horas_semanales'] ?? ''));
        $horas = ctype_digit($horasTexto) ? (int) $horasTexto : 0;
        if ($horas < 1 || $horas > self::HORAS_MAXIMAS) {
            $errores[] = 'Las horas semanales deben estar entre 1 y ' . self::HORAS_MAXIMAS . '.';
        }

        $lugar = trim((string) preg_replace('/\s+/u', ' ', (string) ($input['lugar_trabajo'] ?? '')));
        if (mb_strlen($lugar) > 160) {
            $errores[] = 'El lugar de trabajo no puede superar 160 caracteres.';
        }

        if ($errores !== []) {
            throw new DomainException(implode(' ', $errores));
        }

        /** @var string $sueldo */
        return new self($fecha, $cargo, $sueldo, $horas, $lugar !== '' ? $lugar : null);
    }

    /**
     * "482", "482.5", "482,50" o "1.250,00" -> "482.00" / "1250.00".
     * Devuelve null si no es un monto positivo con hasta 2 decimales.
     */
    public static function normalizarMonto(string $texto): ?string
    {
        $t = str_replace([' ', '$', 'USD'], '', trim($texto));
        if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $t) === 1) {
            $t = str_replace(['.', ','], ['', '.'], $t);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $t) === 1) {
            $t = str_replace(',', '', $t);
        } else {
            $t = str_replace(',', '.', $t);
        }

        if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $t) !== 1) {
            return null;
        }
        $valor = round((float) $t, 2);

        return $valor > 0 ? number_format($valor, 2, '.', '') : null;
    }

    /**
     * @return array<string, mixed> columnas de contratos_laborales
     */
    public function aFila(): array
    {
        return [
            'fecha_ingreso' => $this->fechaIngreso,
            'cargo' => $this->cargo,
            'sueldo' => $this->sueldo,
            'horas_semanales' => $this->horasSemanales,
            'tipo_contrato' => self::TIPO_CONTRATO,
            'periodo_prueba_dias' => self::PERIODO_PRUEBA_DIAS,
            'lugar_trabajo' => $this->lugarTrabajo,
        ];
    }
}

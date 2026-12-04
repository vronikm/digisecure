<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Domain\Contrato;

/**
 * Convierte un monto en dolares a letras, como se escribe en los contratos:
 *   482.00  -> "CUATROCIENTOS OCHENTA Y DOS CON 00/100 DÓLARES DE LOS ESTADOS UNIDOS DE AMÉRICA"
 *   1250.5  -> "MIL DOSCIENTOS CINCUENTA CON 50/100 DÓLARES ..."
 *
 * Soporta hasta 999 999 999,99.
 */
final class MontoEnLetras
{
    private const UNIDADES = [
        '', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE',
    ];
    private const DECENAS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
    private const CENTENAS = [
        '', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS',
    ];

    public static function dolares(string|float $monto): string
    {
        $centavosTotales = (int) round((float) $monto * 100);
        if ($centavosTotales < 0 || $centavosTotales >= 100_000_000_000) {
            throw new \InvalidArgumentException('Monto fuera de rango.');
        }
        $entero = intdiv($centavosTotales, 100);
        $centavos = $centavosTotales % 100;

        return sprintf(
            '%s CON %02d/100 DÓLARES DE LOS ESTADOS UNIDOS DE AMÉRICA',
            self::numero($entero),
            $centavos,
        );
    }

    public static function numero(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }

        $partes = [];
        $millones = intdiv($n, 1_000_000);
        $miles = intdiv($n % 1_000_000, 1000);
        $resto = $n % 1000;

        if ($millones > 0) {
            $partes[] = $millones === 1 ? 'UN MILLÓN' : self::apocope(self::hasta999($millones)) . ' MILLONES';
        }
        if ($miles > 0) {
            $partes[] = $miles === 1 ? 'MIL' : self::apocope(self::hasta999($miles)) . ' MIL';
        }
        if ($resto > 0) {
            $partes[] = self::hasta999($resto);
        }

        return implode(' ', $partes);
    }

    private static function hasta999(int $n): string
    {
        if ($n === 100) {
            return 'CIEN';
        }
        $centena = intdiv($n, 100);
        $resto = $n % 100;
        $texto = self::CENTENAS[$centena];

        if ($resto > 0) {
            if ($resto < 30) {
                $dos = self::UNIDADES[$resto];
            } else {
                $unidad = $resto % 10;
                $dos = self::DECENAS[intdiv($resto, 10)] . ($unidad > 0 ? ' Y ' . self::UNIDADES[$unidad] : '');
            }
            $texto = trim($texto . ' ' . $dos);
        }

        return $texto;
    }

    /** "VEINTIUNO MIL" -> "VEINTIÚN MIL", "TREINTA Y UNO MIL" -> "TREINTA Y UN MIL". */
    private static function apocope(string $texto): string
    {
        if (str_ends_with($texto, 'VEINTIUNO')) {
            return substr($texto, 0, -strlen('VEINTIUNO')) . 'VEINTIÚN';
        }
        if (str_ends_with($texto, 'UNO')) {
            return substr($texto, 0, -3) . 'UN';
        }

        return $texto;
    }
}

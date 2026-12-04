<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Expediente;

use DigiSecure\Expediente\Application\RecalcularProgresoExpediente;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RecalcularProgresoExpedienteTest extends TestCase
{
    #[Test]
    public function bloque_a_incompleto_deja_el_expediente_incompleto(): void
    {
        $p = RecalcularProgresoExpediente::calcular(['total' => 26, 'aceptados' => 25], ['total' => 4, 'aceptados' => 4]);

        self::assertSame('INCOMPLETO', $p['estado']);
        self::assertSame(26, $p['bloque_a_total']);
        self::assertSame(25, $p['bloque_a_aceptados']);
    }

    #[Test]
    public function bloque_a_completo_con_b_pendiente(): void
    {
        $p = RecalcularProgresoExpediente::calcular(['total' => 26, 'aceptados' => 26], ['total' => 4, 'aceptados' => 1]);

        self::assertSame('BLOQUE_A_COMPLETO', $p['estado']);
    }

    #[Test]
    public function ambos_bloques_completos(): void
    {
        $p = RecalcularProgresoExpediente::calcular(['total' => 26, 'aceptados' => 26], ['total' => 4, 'aceptados' => 4]);

        self::assertSame('COMPLETO', $p['estado']);
    }

    #[Test]
    public function bloque_b_sin_obligatorios_cuenta_como_completo(): void
    {
        $p = RecalcularProgresoExpediente::calcular(['total' => 3, 'aceptados' => 3], ['total' => 0, 'aceptados' => 0]);

        self::assertSame('COMPLETO', $p['estado']);
    }

    #[Test]
    public function sin_obligatorios_en_bloque_a_nunca_esta_completo(): void
    {
        // Evita "contratable" por una configuracion vacia.
        $p = RecalcularProgresoExpediente::calcular(['total' => 0, 'aceptados' => 0], ['total' => 0, 'aceptados' => 0]);

        self::assertSame('INCOMPLETO', $p['estado']);
    }

    #[Test]
    public function un_total_mayor_al_guardado_reabre_el_bloque(): void
    {
        // Caso real: se guardo 25/25 y luego la configuracion paso a exigir 26.
        $p = RecalcularProgresoExpediente::calcular(['total' => 26, 'aceptados' => 25], ['total' => 0, 'aceptados' => 0]);

        self::assertSame('INCOMPLETO', $p['estado']);
    }
}

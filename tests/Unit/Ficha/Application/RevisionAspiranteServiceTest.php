<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Ficha\Application;

use DigiSecure\Ficha\Application\DevolverFichaService;
use DigiSecure\Ficha\Application\RevisionAspiranteService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RevisionAspiranteServiceTest extends TestCase
{
    #[Test]
    public function puede_enviar_con_todo_cargado_y_nada_rechazado(): void
    {
        self::assertSame([], RevisionAspiranteService::pendientes('BORRADOR', $this->docs(total: 26)));
    }

    #[Test]
    public function exige_cargar_los_obligatorios(): void
    {
        $p = RevisionAspiranteService::pendientes('BORRADOR', $this->docs(total: 26, sinCargar: 3));

        self::assertSame(['Faltan cargar 3 documentos obligatorios.'], $p);
    }

    #[Test]
    public function exige_reemplazar_rechazados_y_vencidos(): void
    {
        $p = RevisionAspiranteService::pendientes('BORRADOR', $this->docs(total: 26, sinCargar: 1, porCorregir: 2));

        self::assertSame([
            'Falta cargar 1 documento obligatorio.',
            'Tienes 2 documentos rechazados o vencidos por reemplazar.',
        ], $p);
    }

    #[Test]
    public function sin_expediente_no_se_puede_enviar(): void
    {
        $p = RevisionAspiranteService::pendientes('BORRADOR', $this->docs(total: 0));

        self::assertCount(1, $p);
        self::assertStringContainsString('expediente', $p[0]);
    }

    #[Test]
    public function fuera_de_borrador_no_hay_checklist(): void
    {
        $pendiente = $this->docs(total: 26, sinCargar: 5, porCorregir: 1);

        self::assertSame([], RevisionAspiranteService::pendientes('EN_REVISION', $pendiente));
        self::assertSame([], RevisionAspiranteService::pendientes('COMPLETA', $pendiente));
    }

    #[Test]
    public function normaliza_las_observaciones_de_la_devolucion(): void
    {
        self::assertSame(
            "Corrige la dirección.\n\nAgrega una referencia.",
            DevolverFichaService::normalizar("  Corrige   la\tdirección.\r\n\r\n\r\n\r\nAgrega una referencia.  "),
        );
    }

    /**
     * @return array{total: int, sin_cargar: int, por_corregir: list<array<string, mixed>>}
     */
    private function docs(int $total, int $sinCargar = 0, int $porCorregir = 0): array
    {
        return [
            'total' => $total,
            'sin_cargar' => $sinCargar,
            'por_corregir' => array_fill(0, $porCorregir, ['doc_id' => 'x']),
        ];
    }
}

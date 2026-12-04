<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Ficha\Application;

use DigiSecure\Ficha\Application\ResumenPortalGuardiaService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ResumenPortalGuardiaServiceTest extends TestCase
{
    private const HOY = '2026-12-04';

    #[Test]
    public function clasifica_por_estado_y_vencimiento(): void
    {
        $tipos = [
            $this->tipo('CEDULA'),
            $this->tipo('ANTECEDENTES'),
            $this->tipo('CERT_MEDICO'),
            $this->tipo('CURSO'),
            $this->tipo('FOTO'),
            $this->tipo('OPCIONAL', obligatorio: 0),
        ];
        $docs = [
            $this->doc('d1', 'CEDULA', 'ACEPTADO', vence: '2027-06-01'),
            $this->doc('d2', 'ANTECEDENTES', 'RECHAZADO', observacion: 'Ilegible'),
            $this->doc('d3', 'CERT_MEDICO', 'ACEPTADO', vence: '2026-12-20'),
            $this->doc('d4', 'CURSO', 'VENCIDO', vence: '2026-11-30'),
            $this->doc('d5', 'OPCIONAL', 'RECHAZADO'),
        ];

        $r = ResumenPortalGuardiaService::clasificarDocumentos($tipos, $docs, self::HOY);

        self::assertSame(5, $r['total']);
        self::assertSame(2, $r['aceptados']);
        self::assertSame(1, $r['sin_cargar'], 'FOTO no tiene archivo');
        self::assertSame(['d2', 'd4'], array_column($r['por_corregir'], 'doc_id'), 'los opcionales no generan tareas');
        self::assertSame('Ilegible', $r['por_corregir'][0]['observacion']);
        self::assertSame(['d3'], array_column($r['por_vencer'], 'doc_id'));
    }

    #[Test]
    public function por_vencer_incluye_hoy_y_el_dia_limite_pero_no_despues(): void
    {
        $tipos = [$this->tipo('A'), $this->tipo('B'), $this->tipo('C')];
        $docs = [
            $this->doc('hoy', 'A', 'ACEPTADO', vence: '2026-12-04'),
            $this->doc('limite', 'B', 'ACEPTADO', vence: '2027-01-03'),
            $this->doc('fuera', 'C', 'ACEPTADO', vence: '2027-01-04'),
        ];

        $r = ResumenPortalGuardiaService::clasificarDocumentos($tipos, $docs, self::HOY);

        self::assertSame(['hoy', 'limite'], array_column($r['por_vencer'], 'doc_id'));
    }

    #[Test]
    public function cuenta_cada_espacio_de_los_tipos_con_varios_documentos(): void
    {
        $tipos = [$this->tipo('CERTIFICADOS', numero: 3)];
        $docs = [
            $this->doc('c1', 'CERTIFICADOS', 'ACEPTADO', indice: 1),
            $this->doc('c3', 'CERTIFICADOS', 'EN_REVISION', indice: 3),
        ];

        $r = ResumenPortalGuardiaService::clasificarDocumentos($tipos, $docs, self::HOY);

        self::assertSame(3, $r['total']);
        self::assertSame(1, $r['aceptados']);
        self::assertSame(1, $r['en_revision']);
        self::assertSame(1, $r['sin_cargar']);
    }

    #[Test]
    public function sin_tipos_ni_documentos_todo_en_cero(): void
    {
        $r = ResumenPortalGuardiaService::clasificarDocumentos([], [], self::HOY);

        self::assertSame(0, $r['total']);
        self::assertSame([], $r['por_corregir']);
        self::assertSame([], $r['por_vencer']);
    }

    /** @return array<string, mixed> */
    private function tipo(string $codigo, int $obligatorio = 1, int $numero = 1): array
    {
        return ['id' => 't-' . $codigo, 'codigo' => $codigo, 'nombre' => $codigo, 'obligatorio' => $obligatorio, 'numero_documentos' => $numero];
    }

    /** @return array<string, mixed> */
    private function doc(string $id, string $codigo, string $estado, ?string $vence = null, string $observacion = '', int $indice = 1): array
    {
        return [
            'id' => $id,
            'documento_tipo_id' => 't-' . $codigo,
            'tipo_codigo' => $codigo,
            'documento_indice' => $indice,
            'archivo_nombre_storage' => $id . '.pdf',
            'estado' => $estado,
            'observacion_revisor' => $observacion,
            'fecha_vencimiento' => $vence,
        ];
    }
}

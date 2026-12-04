<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Ficha\Domain;

use DigiSecure\Ficha\Domain\Contrato\ContratoPlantilla;
use DigiSecure\Ficha\Domain\Contrato\DatosContratacion;
use DigiSecure\Ficha\Domain\Contrato\MontoEnLetras;
use DigiSecure\Shared\Domain\DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ContratoDominioTest extends TestCase
{
    private const HOY = '2026-12-04';

    #[Test]
    public function acepta_datos_validos_y_normaliza(): void
    {
        $d = DatosContratacion::desdeFormulario([
            'fecha_ingreso' => '2026-12-07', 'cargo' => '  Guardia   de seguridad ', 'sueldo' => '482,5',
            'horas_semanales' => '40', 'lugar_trabajo' => '',
        ], self::HOY);

        self::assertSame('Guardia de seguridad', $d->cargo);
        self::assertSame('482.50', $d->sueldo);
        self::assertSame(40, $d->horasSemanales);
        self::assertNull($d->lugarTrabajo);
        self::assertSame('INDEFINIDO', $d->aFila()['tipo_contrato']);
        self::assertSame(90, $d->aFila()['periodo_prueba_dias']);
    }

    #[Test]
    public function reune_todos_los_errores(): void
    {
        try {
            DatosContratacion::desdeFormulario([
                'fecha_ingreso' => '2026-02-30', 'cargo' => 'X', 'sueldo' => 'abc', 'horas_semanales' => '48',
            ], self::HOY);
            self::fail('Debio rechazar');
        } catch (DomainException $e) {
            self::assertStringContainsString('fecha de ingreso', $e->getMessage());
            self::assertStringContainsString('cargo', $e->getMessage());
            self::assertStringContainsString('sueldo', $e->getMessage());
            self::assertStringContainsString('entre 1 y 40', $e->getMessage());
        }
    }

    #[Test]
    public function rechaza_fecha_muy_lejana(): void
    {
        $this->expectException(DomainException::class);
        DatosContratacion::desdeFormulario([
            'fecha_ingreso' => '2027-06-01', 'cargo' => 'Guardia', 'sueldo' => '482', 'horas_semanales' => '40',
        ], self::HOY);
    }

    /** @return iterable<string, array{0: string, 1: string|null}> */
    public static function montos(): iterable
    {
        yield 'entero' => ['482', '482.00'];
        yield 'coma decimal' => ['482,5', '482.50'];
        yield 'miles con punto' => ['1.250,00', '1250.00'];
        yield 'miles con coma' => ['1,250.75', '1250.75'];
        yield 'con simbolo' => ['$ 500', '500.00'];
        yield 'cero' => ['0', null];
        yield 'negativo' => ['-10', null];
        yield 'tres decimales' => ['10.123', null];
        yield 'texto' => ['quinientos', null];
    }

    #[Test]
    #[DataProvider('montos')]
    public function normaliza_montos(string $entrada, ?string $esperado): void
    {
        self::assertSame($esperado, DatosContratacion::normalizarMonto($entrada));
    }

    /** @return iterable<string, array{0: int, 1: string}> */
    public static function numeros(): iterable
    {
        yield [1, 'UNO'];
        yield [15, 'QUINCE'];
        yield [21, 'VEINTIUNO'];
        yield [100, 'CIEN'];
        yield [101, 'CIENTO UNO'];
        yield [482, 'CUATROCIENTOS OCHENTA Y DOS'];
        yield [1000, 'MIL'];
        yield [1250, 'MIL DOSCIENTOS CINCUENTA'];
        yield [21000, 'VEINTIÚN MIL'];
        yield [31500, 'TREINTA Y UN MIL QUINIENTOS'];
        yield [100000, 'CIEN MIL'];
        yield [1000000, 'UN MILLÓN'];
        yield [2500001, 'DOS MILLONES QUINIENTOS MIL UNO'];
    }

    #[Test]
    #[DataProvider('numeros')]
    public function escribe_numeros_en_letras(int $n, string $esperado): void
    {
        self::assertSame($esperado, MontoEnLetras::numero($n));
    }

    #[Test]
    public function escribe_el_sueldo_con_centavos(): void
    {
        self::assertSame(
            'CUATROCIENTOS OCHENTA Y DOS CON 50/100 DÓLARES DE LOS ESTADOS UNIDOS DE AMÉRICA',
            MontoEnLetras::dolares('482.50'),
        );
    }

    #[Test]
    public function la_plantilla_reemplaza_y_deja_linea_si_falta_el_dato(): void
    {
        $texto = ContratoPlantilla::render(
            'Empleador {{empresa.razon_social}}, representante {{ empresa.representante_legal }}.',
            ['empresa.razon_social' => 'GEMESEG', 'empresa.representante_legal' => ''],
        );

        self::assertSame('Empleador GEMESEG, representante ' . ContratoPlantilla::VACIO . '.', $texto);
    }

    #[Test]
    public function el_modelo_base_solo_usa_variables_conocidas(): void
    {
        self::assertSame([], ContratoPlantilla::variablesDesconocidas(ContratoPlantilla::MODELO_BASE));
    }

    #[Test]
    public function detecta_variables_mal_escritas_y_llaves_sin_cerrar(): void
    {
        self::assertSame(['empresa.rucc'], ContratoPlantilla::variablesDesconocidas('RUC {{empresa.rucc}}'));
        self::assertNotSame([], ContratoPlantilla::variablesDesconocidas('RUC {{empresa.ruc}'));
        self::assertNotSame([], ContratoPlantilla::variablesDesconocidas('RUC {empresa.ruc}}'));
    }

    #[Test]
    public function divide_el_texto_en_bloques(): void
    {
        $bloques = ContratoPlantilla::bloques("# TITULO\n\n## PRIMERA\nTexto de la\nprimera cláusula.\n\n\nOtro párrafo.");

        self::assertSame([
            ['tipo' => 'titulo', 'texto' => 'TITULO'],
            ['tipo' => 'subtitulo', 'texto' => 'PRIMERA'],
            ['tipo' => 'parrafo', 'texto' => 'Texto de la primera cláusula.'],
            ['tipo' => 'parrafo', 'texto' => 'Otro párrafo.'],
        ], $bloques);
    }
}

<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Kernel\Middleware;

use DigiSecure\Kernel\Middleware\GuardiaPortalGateMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class GuardiaPortalGateMiddlewareTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string}>
     */
    public static function rutasDelPortal(): iterable
    {
        yield 'portada' => ['/mi-portal'];
        yield 'atajo ficha' => ['/mi-portal/ficha'];
        yield 'atajo documentos' => ['/mi-portal/documentos'];
        yield 'cambiar clave' => ['/perfil/password'];
        yield 'su ficha' => ['/guardias/sut1_abc'];
        yield 'su foto' => ['/guardias/sut1_abc/foto'];
        yield 'su expediente' => ['/guardias/sut1_abc/expediente'];
        yield 'formulario de carga' => ['/expedientes/sut1_exp/documento/sut1_tipo'];
        yield 'detalle documento' => ['/expedientes/documento/sut1_doc'];
        yield 'visor' => ['/expedientes/documento/sut1_doc/ver'];
        yield 'descarga' => ['/expedientes/documento/sut1_doc/descargar'];
        yield 'estaticos' => ['/assets/css/ds-system.css'];
    }

    #[Test]
    #[DataProvider('rutasDelPortal')]
    public function permite_las_rutas_de_su_portal(string $path): void
    {
        self::assertTrue(GuardiaPortalGateMiddleware::permitida($path));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function rutasAjenas(): iterable
    {
        yield 'dashboard' => ['/dashboard'];
        yield 'listado de guardias' => ['/guardias'];
        yield 'crear ficha' => ['/guardias/crear'];
        yield 'editar ficha' => ['/guardias/sut1_abc/editar'];
        yield 'enviar a revision' => ['/guardias/sut1_abc/revision'];
        yield 'pdf de la ficha' => ['/guardias/sut1_abc/declaracion-lealtad.pdf'];
        yield 'historial' => ['/guardias/sut1_abc/fichas'];
        yield 'revisar documento' => ['/expedientes/documento/sut1_doc/revisar'];
        yield 'listado expedientes' => ['/expedientes'];
        yield 'asignaciones' => ['/asignaciones'];
        yield 'reclutamiento' => ['/reclutamiento'];
        yield 'usuarios' => ['/usuarios'];
    }

    #[Test]
    #[DataProvider('rutasAjenas')]
    public function bloquea_lo_que_no_es_de_su_portal(string $path): void
    {
        self::assertFalse(GuardiaPortalGateMiddleware::permitida($path));
    }
}

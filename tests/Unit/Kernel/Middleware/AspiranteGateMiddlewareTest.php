<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Kernel\Middleware;

use DigiSecure\Kernel\Http\Request;
use DigiSecure\Kernel\Http\Response;
use DigiSecure\Kernel\Middleware\AspiranteGateMiddleware;
use DigiSecure\Kernel\Middleware\RequestHandlerInterface;
use DigiSecure\Security\Auth\AuthenticatedUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AspiranteGateMiddlewareTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $serverOriginal = [];

    protected function setUp(): void
    {
        $this->serverOriginal = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverOriginal;
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function rutasDelAspirante(): iterable
    {
        yield 'su ficha' => ['/guardias/sut1_abc'];
        yield 'su expediente' => ['/guardias/sut1_abc/expediente'];
        yield 'detalle de documento' => ['/expedientes/documento/sut1_doc'];
        yield 'descargar documento' => ['/expedientes/documento/sut1_doc/descargar'];
        yield 'visor del documento' => ['/expedientes/documento/sut1_doc/ver'];
        yield 'enviar su ficha a revision' => ['/guardias/sut1_abc/revision'];
    }

    #[Test]
    #[DataProvider('rutasDelAspirante')]
    public function deja_pasar_las_rutas_de_su_flujo(string $path): void
    {
        self::assertTrue($this->pasa($path));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function rutasAjenas(): iterable
    {
        yield 'revisar documento' => ['/expedientes/documento/sut1_doc/revisar'];
        yield 'reclutamiento' => ['/reclutamiento'];
        yield 'dashboard' => ['/dashboard'];
        yield 'devolver ficha (solo personal)' => ['/guardias/sut1_abc/devolver'];
        yield 'completar ficha (solo personal)' => ['/guardias/sut1_abc/completar'];
        yield 'ver con sufijo' => ['/expedientes/documento/sut1_doc/ver/otra'];
    }

    #[Test]
    #[DataProvider('rutasAjenas')]
    public function redirige_lo_que_no_es_de_su_flujo(string $path): void
    {
        self::assertFalse($this->pasa($path));
    }

    private function pasa(string $path): bool
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $path;
        $request = Request::fromGlobals()->withAttribute('auth_user', new AuthenticatedUser(
            id: 'u1',
            tenantId: 't1',
            email: 'aspirante@example.test',
            nombres: 'Ana',
            apellidos: 'Prueba',
            cargo: 'Aspirante (guardia)',
            estado: 'activo',
            tenantNombre: 'GEMESEG',
            tenantEstado: 'activo',
            permisos: [],
            roles: [['codigo' => 'aspirante', 'nombre' => 'Aspirante']],
        ));

        $siguiente = new class () implements RequestHandlerInterface {
            public bool $llamado = false;

            public function handle(Request $request): Response
            {
                $this->llamado = true;
                return new Response(status: 200, body: 'ok');
            }
        };

        (new AspiranteGateMiddleware())->process($request, $siguiente);

        return $siguiente->llamado;
    }
}

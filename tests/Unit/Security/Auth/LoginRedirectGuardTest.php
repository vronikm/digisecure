<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Security\Auth;

use DigiSecure\Security\Auth\AuthenticatedUser;
use DigiSecure\Security\Auth\LoginRedirectGuard;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LoginRedirectGuardTest extends TestCase
{
    #[Test]
    public function devuelve_dashboard_cuando_la_ruta_es_vacia_o_invalida(): void
    {
        $guard = new LoginRedirectGuard();
        $user = $this->user();

        self::assertSame('/dashboard', $guard->resolve('', $user));
        self::assertSame('/dashboard', $guard->resolve('https://evil.test', $user));
        self::assertSame('/dashboard', $guard->resolve('//evil.test', $user));
        self::assertSame('/dashboard', $guard->resolve('/../secret', $user));
        self::assertSame('/dashboard', $guard->resolve("/dashboard\0", $user));
    }

    #[Test]
    public function conserva_rutas_internas_relativas_validas(): void
    {
        $guard = new LoginRedirectGuard();
        $user = $this->user();

        self::assertSame('/dashboard', $guard->resolve('/dashboard', $user));
        self::assertSame('/expedientes/123', $guard->resolve('/expedientes/123', $user));
    }

    #[Test]
    public function el_guardia_contratado_llega_a_su_portal(): void
    {
        $guard = new LoginRedirectGuard();
        $guardia = $this->user([['codigo' => 'guardia', 'nombre' => 'Guardia']], []);

        self::assertSame('/mi-portal', $guard->resolve('', $guardia));
        self::assertSame('/mi-portal', $guard->resolve('/dashboard', $guardia));
        self::assertSame('/mi-portal', $guard->resolve('/reclutamiento', $guardia));
        self::assertSame('/mi-portal', $guard->resolve('/guardias/crear', $guardia));
        self::assertSame('/mi-portal', $guard->resolve('/logout', $guardia));
        self::assertSame('/guardias/abc/expediente', $guard->resolve('/guardias/abc/expediente', $guardia));
        self::assertSame('/expedientes/documento/doc1', $guard->resolve('/expedientes/documento/doc1', $guardia));
    }

    /**
     * @param list<array{codigo: string, nombre: string}>|null $roles
     * @param list<string>|null $permisos
     */
    private function user(?array $roles = null, ?array $permisos = null): AuthenticatedUser
    {
        return new AuthenticatedUser(
            id: 'user-1',
            tenantId: 'tenant-1',
            email: 'ops@gemeseg.com',
            nombres: 'Ana',
            apellidos: 'Pérez',
            cargo: 'Operador',
            estado: 'activo',
            tenantNombre: 'GEMESEG',
            tenantEstado: 'activo',
            permisos: $permisos ?? ['usuarios.read'],
            roles: $roles ?? [['codigo' => 'operador', 'nombre' => 'Operador']],
        );
    }
}

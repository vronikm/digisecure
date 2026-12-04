<?php

declare(strict_types=1);

namespace DigiSecure\Tests\Unit\Security\Auth;

use DigiSecure\Security\Auth\AuthenticatedUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AuthenticatedUserTest extends TestCase
{
    #[Test]
    public function guardia_con_rol_unico_entra_al_portal(): void
    {
        $u = $this->user(['guardia']);

        self::assertTrue($u->esGuardiaPortal());
        self::assertTrue($u->esAutoservicio());
        self::assertFalse($u->esAspiranteGuardia());
    }

    #[Test]
    public function guardia_con_otro_rol_usa_la_interfaz_normal(): void
    {
        // Un guardia ascendido a supervisor no debe quedar confinado.
        $u = $this->user(['guardia', 'supervisor']);

        self::assertFalse($u->esGuardiaPortal());
        self::assertFalse($u->esAutoservicio());
    }

    #[Test]
    public function aspirante_es_autoservicio_pero_no_portal_de_guardia(): void
    {
        $u = $this->user(['aspirante']);

        self::assertTrue($u->esAspiranteGuardia());
        self::assertFalse($u->esGuardiaPortal());
        self::assertTrue($u->esAutoservicio());
    }

    #[Test]
    public function usuario_sin_roles_o_del_personal_no_es_autoservicio(): void
    {
        self::assertFalse($this->user([])->esAutoservicio());
        self::assertFalse($this->user(['admin_tenant'])->esAutoservicio());
    }

    /**
     * @param list<string> $roles
     */
    private function user(array $roles): AuthenticatedUser
    {
        return new AuthenticatedUser(
            id: 'u1',
            tenantId: 't1',
            email: 'persona@example.test',
            nombres: 'Ana',
            apellidos: 'Prueba',
            cargo: 'Empleado',
            estado: 'activo',
            tenantNombre: 'GEMESEG',
            tenantEstado: 'activo',
            permisos: [],
            roles: array_map(static fn(string $c): array => ['codigo' => $c, 'nombre' => $c], $roles),
        );
    }
}

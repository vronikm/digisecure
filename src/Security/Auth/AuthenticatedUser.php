<?php

declare(strict_types=1);

namespace DigiSecure\Security\Auth;

/**
 * DTO inmutable que representa al usuario autenticado en el request actual.
 *
 * Se almacena serializado en sesión y se rehidrata en cada request
 * por el AuthenticationMiddleware.
 */
final readonly class AuthenticatedUser
{
    /** Rol del guardia contratado: sin permisos, confinado a /mi-portal. */
    public const ROL_GUARDIA = 'guardia';

    /**
     * @param list<string> $permisos  Códigos de permiso ("recurso.accion")
     * @param list<array{codigo: string, nombre: string}> $roles
     */
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $email,
        public string $nombres,
        public string $apellidos,
        public string $cargo,
        public string $estado,
        public string $tenantNombre,
        public string $tenantEstado,
        public array $permisos,
        public array $roles,
    ) {
    }

    public function nombreCompleto(): string
    {
        return "{$this->nombres} {$this->apellidos}";
    }

    public function tienePermiso(string $permiso): bool
    {
        return in_array($permiso, $this->permisos, true);
    }

    public function tieneAlgunPermiso(string ...$permisos): bool
    {
        foreach ($permisos as $permiso) {
            if (in_array($permiso, $this->permisos, true)) {
                return true;
            }
        }
        return false;
    }

    public function esSuperAdmin(): bool
    {
        return $this->tieneRol('superadmin');
    }

    public function tieneRol(string $codigo): bool
    {
        foreach ($this->roles as $rol) {
            if (($rol['codigo'] ?? null) === $codigo) {
                return true;
            }
        }
        return false;
    }

    public function esAspiranteGuardia(): bool
    {
        if ($this->tieneRol('aspirante')) {
            return true;
        }

        $cargo = mb_strtolower(trim(preg_replace('/\s+/', ' ', $this->cargo) ?? ''), 'UTF-8');
        return $cargo === 'aspirante (guardia)';
    }

    /**
     * Guardia contratado que entra a su portal: su UNICO rol es 'guardia'.
     * Si un admin le asigna ademas otro rol (p.ej. supervisor), deja de estar
     * confinado y usa la interfaz normal segun sus permisos.
     */
    public function esGuardiaPortal(): bool
    {
        if ($this->esAspiranteGuardia() || $this->roles === []) {
            return false;
        }

        foreach ($this->roles as $rol) {
            if ($rol['codigo'] !== self::ROL_GUARDIA) {
                return false;
            }
        }

        return true;
    }

    /**
     * Usuario de autoservicio (aspirante o guardia en su portal): solo puede
     * ver y cargar lo suyo, nunca datos de otras personas.
     */
    public function esAutoservicio(): bool
    {
        return $this->esAspiranteGuardia() || $this->esGuardiaPortal();
    }

    public function rolPrincipal(): string
    {
        return $this->roles[0]['codigo'] ?? 'sin_rol';
    }

    /**
     * @return array<string, mixed>
     */
    public function toSessionArray(): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenantId,
            'email' => $this->email,
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'cargo' => $this->cargo,
            'estado' => $this->estado,
            'tenant_nombre' => $this->tenantNombre,
            'tenant_estado' => $this->tenantEstado,
            'permisos' => $this->permisos,
            'roles' => $this->roles,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromSessionArray(array $data): self
    {
        return new self(
            id: $data['id'],
            tenantId: $data['tenant_id'],
            email: $data['email'],
            nombres: $data['nombres'],
            apellidos: $data['apellidos'],
            cargo: (string) ($data['cargo'] ?? ''),
            estado: $data['estado'],
            tenantNombre: $data['tenant_nombre'],
            tenantEstado: $data['tenant_estado'],
            permisos: $data['permisos'],
            roles: $data['roles'],
        );
    }
}

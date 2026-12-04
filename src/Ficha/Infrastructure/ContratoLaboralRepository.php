<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Infrastructure;

use DigiSecure\Infrastructure\Persistence\BaseRepository;
use DigiSecure\Infrastructure\Persistence\PdoConnection;
use DigiSecure\Shared\Infrastructure\Clock;
use DigiSecure\Shared\Infrastructure\IdGenerator;
use DigiSecure\Tenant\Domain\TenantContext;

/**
 * Datos de la relacion laboral (contratos_laborales) y configuracion del
 * contrato de la empresa (contrato_configuracion).
 */
final class ContratoLaboralRepository extends BaseRepository
{
    public function __construct(PdoConnection $db, TenantContext $tenantContext)
    {
        parent::__construct($db, $tenantContext);
    }

    protected function tableName(): string
    {
        return 'contratos_laborales';
    }

    /** @return array<string, mixed>|null */
    public function findPorFicha(string $fichaId): ?array
    {
        return $this->tenantQueryOne(
            'SELECT * FROM contratos_laborales WHERE ficha_id = :fid LIMIT 1',
            ['fid' => $fichaId],
        );
    }

    /**
     * Crea o actualiza los datos laborales de la ficha. El tenant se recibe
     * explicito: al contratar, la ficha se traslada al tenant de la empresa
     * dentro de la misma transaccion.
     *
     * @param array<string, mixed> $fila columnas de DatosContratacion::aFila()
     */
    public function guardar(string $tenantId, string $fichaId, ?string $aspiranteId, array $fila, string $usuarioId): void
    {
        $ahora = Clock::nowString();
        $this->db->execute(
            'INSERT INTO contratos_laborales
                (id, tenant_id, ficha_id, aspirante_id, fecha_ingreso, cargo, sueldo, horas_semanales,
                 tipo_contrato, periodo_prueba_dias, lugar_trabajo, created_by, updated_by, created_at, updated_at)
             VALUES
                (:id, :tenant_id, :ficha_id, :aspirante_id, :fecha_ingreso, :cargo, :sueldo, :horas_semanales,
                 :tipo_contrato, :periodo_prueba_dias, :lugar_trabajo, :created_by, :updated_by, :created_at, :updated_at)
             AS nuevo
             ON DUPLICATE KEY UPDATE
                aspirante_id = COALESCE(nuevo.aspirante_id, contratos_laborales.aspirante_id),
                fecha_ingreso = nuevo.fecha_ingreso,
                cargo = nuevo.cargo,
                sueldo = nuevo.sueldo,
                horas_semanales = nuevo.horas_semanales,
                tipo_contrato = nuevo.tipo_contrato,
                periodo_prueba_dias = nuevo.periodo_prueba_dias,
                lugar_trabajo = nuevo.lugar_trabajo,
                updated_by = nuevo.updated_by,
                updated_at = nuevo.updated_at',
            [
                'id' => IdGenerator::ulid(),
                'tenant_id' => $tenantId,
                'ficha_id' => $fichaId,
                'aspirante_id' => $aspiranteId,
                'fecha_ingreso' => (string) $fila['fecha_ingreso'],
                'cargo' => (string) $fila['cargo'],
                'sueldo' => (string) $fila['sueldo'],
                'horas_semanales' => (int) $fila['horas_semanales'],
                'tipo_contrato' => (string) $fila['tipo_contrato'],
                'periodo_prueba_dias' => (int) $fila['periodo_prueba_dias'],
                'lugar_trabajo' => $fila['lugar_trabajo'] !== null ? (string) $fila['lugar_trabajo'] : null,
                'created_by' => $usuarioId,
                'updated_by' => $usuarioId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        );
    }

    /** @return array<string, mixed>|null */
    public function configuracion(): ?array
    {
        return $this->tenantQueryOne('SELECT * FROM contrato_configuracion LIMIT 1');
    }

    /**
     * @param array{representante_legal: ?string, representante_cedula: ?string, cargo_sugerido: string,
     *              sueldo_sugerido: ?string, horas_semanales: int, texto_plantilla: ?string} $campos
     */
    public function guardarConfiguracion(array $campos, string $usuarioId): void
    {
        $ahora = Clock::nowString();
        $this->db->execute(
            'INSERT INTO contrato_configuracion
                (tenant_id, representante_legal, representante_cedula, cargo_sugerido, sueldo_sugerido,
                 horas_semanales, texto_plantilla, updated_by, created_at, updated_at)
             VALUES
                (:tenant_id, :representante_legal, :representante_cedula, :cargo_sugerido, :sueldo_sugerido,
                 :horas_semanales, :texto_plantilla, :updated_by, :created_at, :updated_at)
             AS nuevo
             ON DUPLICATE KEY UPDATE
                representante_legal = nuevo.representante_legal,
                representante_cedula = nuevo.representante_cedula,
                cargo_sugerido = nuevo.cargo_sugerido,
                sueldo_sugerido = nuevo.sueldo_sugerido,
                horas_semanales = nuevo.horas_semanales,
                texto_plantilla = nuevo.texto_plantilla,
                updated_by = nuevo.updated_by,
                updated_at = nuevo.updated_at',
            $campos + [
                'tenant_id' => $this->tenantContext->requireTenantId(),
                'updated_by' => $usuarioId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ],
        );
    }

    /** @return array<string, mixed>|null */
    public function empresa(): ?array
    {
        return $this->db->fetchOne(
            'SELECT razon_social, ruc, nombre_comercial, direccion, ciudad, provincia, telefono, email_contacto
               FROM tenants WHERE id = :id',
            ['id' => $this->tenantContext->requireTenantId()],
        );
    }
}

-- =====================================================================
-- DigiSecure - Migracion 038: datos de contratacion laboral
-- =====================================================================
-- Hasta ahora contratar solo cambiaba el rol del aspirante: no se guardaba
-- fecha de ingreso, cargo, sueldo ni jornada, y sin esos datos no se puede
-- generar el contrato de trabajo ni preparar el aviso de entrada al IESS.
--
-- 1. contratos_laborales: un registro por ficha del empleado con los datos
--    de la relacion laboral. Se llena al contratar desde Reclutamiento y
--    se puede registrar/corregir desde la ficha (guardias importados).
-- 2. contrato_configuracion: por empresa, el representante legal que firma,
--    los valores sugeridos (cargo, sueldo, horas) y el texto del contrato.
--    texto_plantilla NULL = se usa el modelo base que trae el sistema.
-- 3. Permiso configuracion.contrato para admin_tenant y superadmin.
--
-- Solo agrega tablas y un permiso: no modifica datos existentes.
-- Idempotente.
-- =====================================================================

-- @up

CREATE TABLE IF NOT EXISTS contratos_laborales (
    id                  CHAR(26)      NOT NULL,
    tenant_id           CHAR(26)      NOT NULL,
    ficha_id            CHAR(26)      NOT NULL,
    aspirante_id        CHAR(26)      NULL,
    fecha_ingreso       DATE          NOT NULL,
    cargo               VARCHAR(120)  NOT NULL,
    sueldo              DECIMAL(10,2) NOT NULL,
    horas_semanales     TINYINT UNSIGNED NOT NULL DEFAULT 40,
    tipo_contrato       VARCHAR(40)   NOT NULL DEFAULT 'INDEFINIDO',
    periodo_prueba_dias SMALLINT UNSIGNED NOT NULL DEFAULT 90,
    lugar_trabajo       VARCHAR(160)  NULL,
    created_by          CHAR(26)      NULL,
    updated_by          CHAR(26)      NULL,
    created_at          DATETIME(6)   NOT NULL,
    updated_at          DATETIME(6)   NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contrato_tenant_ficha (tenant_id, ficha_id),
    KEY ix_contrato_tenant_ingreso (tenant_id, fecha_ingreso),
    KEY ix_contrato_ficha (ficha_id),
    CONSTRAINT fk_contrato_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id),
    CONSTRAINT fk_contrato_ficha FOREIGN KEY (ficha_id) REFERENCES fichas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS contrato_configuracion (
    tenant_id               CHAR(26)      NOT NULL,
    representante_legal     VARCHAR(160)  NULL,
    representante_cedula    VARCHAR(20)   NULL,
    cargo_sugerido          VARCHAR(120)  NOT NULL DEFAULT 'Guardia de seguridad',
    sueldo_sugerido         DECIMAL(10,2) NULL,
    horas_semanales         TINYINT UNSIGNED NOT NULL DEFAULT 40,
    texto_plantilla         MEDIUMTEXT    NULL,
    updated_by              CHAR(26)      NULL,
    created_at              DATETIME(6)   NOT NULL,
    updated_at              DATETIME(6)   NOT NULL,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_contrato_conf_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO permisos (id, codigo, recurso, accion, descripcion, es_sistema, created_at) VALUES
    ('01JBV8P0000CONFIG_CONTRATO', 'configuracion.contrato', 'configuracion', 'contrato', 'Configurar el contrato de trabajo y los datos de contratacion', 1, UTC_TIMESTAMP(6));

INSERT INTO roles_permisos (role_id, permiso_id, granted_at)
SELECT r.id, p.id, UTC_TIMESTAMP(6)
FROM roles r
INNER JOIN permisos p ON p.codigo = 'configuracion.contrato'
LEFT JOIN roles_permisos rp
       ON rp.role_id = r.id
      AND rp.permiso_id = p.id
WHERE r.codigo IN ('admin_tenant', 'superadmin')
  AND rp.role_id IS NULL;

-- @down

DELETE rp
FROM roles_permisos rp
INNER JOIN permisos p ON p.id = rp.permiso_id
WHERE p.codigo = 'configuracion.contrato';

DELETE FROM permisos WHERE codigo = 'configuracion.contrato';

DROP TABLE IF EXISTS contrato_configuracion;
DROP TABLE IF EXISTS contratos_laborales;

<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Application\Contrato;

use DigiSecure\Aspirante\Infrastructure\AspiranteRepository;
use DigiSecure\Ficha\Domain\Contrato\DatosContratacion;
use DigiSecure\Ficha\Infrastructure\ContratoLaboralRepository;
use DigiSecure\Ficha\Infrastructure\FichaRepository;
use DigiSecure\Security\Audit\AuditLogger;
use DigiSecure\Shared\Domain\DomainException;

/**
 * Datos de contratacion de un empleado (fecha de ingreso, cargo, sueldo,
 * jornada). Al contratar desde Reclutamiento se registran en
 * GestionarAspirantesService; aqui se registran o corrigen desde la ficha
 * (por ejemplo, guardias importados que nunca pasaron por Reclutamiento).
 */
final class ContratoLaboralService
{
    public function __construct(
        private readonly ContratoLaboralRepository $repo,
        private readonly FichaRepository $fichas,
        private readonly AspiranteRepository $aspirantes,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Valores iniciales del formulario: los registrados o, si no hay, los
     * sugeridos en Configuracion -> Contrato de trabajo.
     *
     * @return array{fecha_ingreso: string, cargo: string, sueldo: string, horas_semanales: string, lugar_trabajo: string}
     */
    public function valoresFormulario(?string $fichaId, string $hoy): array
    {
        $actual = $fichaId !== null ? $this->repo->findPorFicha($fichaId) : null;
        if ($actual !== null) {
            return [
                'fecha_ingreso' => (string) $actual['fecha_ingreso'],
                'cargo' => (string) $actual['cargo'],
                'sueldo' => (string) $actual['sueldo'],
                'horas_semanales' => (string) $actual['horas_semanales'],
                'lugar_trabajo' => (string) ($actual['lugar_trabajo'] ?? ''),
            ];
        }

        $conf = $this->repo->configuracion();
        $empresa = $this->repo->empresa();

        return [
            'fecha_ingreso' => $hoy,
            'cargo' => (string) ($conf['cargo_sugerido'] ?? 'Guardia de seguridad'),
            'sueldo' => isset($conf['sueldo_sugerido']) ? (string) $conf['sueldo_sugerido'] : '',
            'horas_semanales' => (string) ($conf['horas_semanales'] ?? DatosContratacion::HORAS_MAXIMAS),
            'lugar_trabajo' => (string) ($empresa['ciudad'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @throws DomainException
     */
    public function registrarDesdeFicha(string $fichaId, array $input, string $usuarioId, string $ip): void
    {
        $ficha = $this->fichas->findFichaById($fichaId);
        if ($ficha === null) {
            throw new DomainException('Ficha no encontrada.');
        }
        $postulacion = $this->aspirantes->findPostulacionDeUsuario((string) ($ficha['created_by'] ?? ''));
        if ($postulacion !== null && $postulacion['estado'] !== 'contratado') {
            throw new DomainException('Esta ficha es de un aspirante: los datos de contratación se registran al contratarlo desde Reclutamiento.');
        }

        $datos = DatosContratacion::desdeFormulario($input, date('Y-m-d'));
        $anterior = $this->repo->findPorFicha($fichaId);
        $this->repo->guardar((string) $ficha['tenant_id'], $fichaId, null, $datos->aFila(), $usuarioId);

        $this->audit->log(
            $anterior === null ? 'contrato.datos_registrados' : 'contrato.datos_actualizados',
            $usuarioId,
            'ficha',
            $fichaId,
            detalles: [
                'correlativo' => (string) ($ficha['correlativo'] ?? ''),
                'fecha_ingreso' => $datos->fechaIngreso,
                'cargo' => $datos->cargo,
                // El sueldo es dato personal: solo se registra si cambio.
                'sueldo_cambio' => $anterior !== null && (string) $anterior['sueldo'] !== $datos->sueldo,
            ],
            ip: $ip,
        );
    }
}

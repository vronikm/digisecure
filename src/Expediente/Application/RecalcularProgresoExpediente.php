<?php

declare(strict_types=1);

namespace DigiSecure\Expediente\Application;

use DigiSecure\Expediente\Domain\Enum\EstadoExpediente;
use DigiSecure\Expediente\Infrastructure\ExpedienteRepository;

/**
 * Unica fuente del avance de un expediente (contadores Bloque A/B y estado).
 *
 * Los contadores se guardan en `expedientes` para listar rapido, pero dependen
 * de dos cosas que cambian por separado: los documentos aceptados y la
 * configuracion de tipos de documento (obligatorio, activo, numero_documentos).
 * Por eso se recalcula al subir, revisar o vencer un documento, al cambiar la
 * configuracion de tipos y justo antes de contratar.
 */
final class RecalcularProgresoExpediente
{
    public function __construct(
        private readonly ExpedienteRepository $repo,
    ) {
    }

    /**
     * Recalcula y guarda el avance de un expediente del tenant actual.
     *
     * @return array{bloque_a_total: int, bloque_a_aceptados: int, bloque_b_total: int, bloque_b_aceptados: int, estado: string}|null
     *         null si el expediente no existe en el tenant.
     */
    public function recalcular(string $expedienteId): ?array
    {
        if ($this->repo->findExpedienteById($expedienteId) === null) {
            return null;
        }

        $progreso = self::calcular(
            $this->repo->resumenActivosByBloque($expedienteId, 'A'),
            $this->repo->resumenActivosByBloque($expedienteId, 'B'),
        );

        $this->repo->updateExpediente($expedienteId, $progreso + [
            'bloque_b_desbloqueado' => $progreso['estado'] !== EstadoExpediente::INCOMPLETO->value ? 1 : 0,
        ]);

        return $progreso;
    }

    /**
     * Recalcula todos los expedientes del tenant actual.
     *
     * @return int cantidad de expedientes cuyos contadores cambiaron.
     */
    public function recalcularTodos(): int
    {
        $cambiados = 0;
        foreach ($this->repo->listarProgresoGuardado() as $guardado) {
            $nuevo = $this->recalcular((string) $guardado['id']);
            if ($nuevo === null) {
                continue;
            }
            foreach ($nuevo as $campo => $valor) {
                if ((string) ($guardado[$campo] ?? '') !== (string) $valor) {
                    $cambiados++;
                    break;
                }
            }
        }

        return $cambiados;
    }

    /**
     * Regla pura: Bloque A completo exige al menos un obligatorio y todos
     * aceptados; Bloque B sin obligatorios se considera completo.
     *
     * @param array{total: int, aceptados: int} $a
     * @param array{total: int, aceptados: int} $b
     * @return array{bloque_a_total: int, bloque_a_aceptados: int, bloque_b_total: int, bloque_b_aceptados: int, estado: string}
     */
    public static function calcular(array $a, array $b): array
    {
        $bloqueACompleto = $a['total'] > 0 && $a['aceptados'] >= $a['total'];
        $bloqueBCompleto = $b['total'] === 0 || $b['aceptados'] >= $b['total'];

        $estado = match (true) {
            $bloqueACompleto && $bloqueBCompleto => EstadoExpediente::COMPLETO,
            $bloqueACompleto => EstadoExpediente::BLOQUE_A_COMPLETO,
            default => EstadoExpediente::INCOMPLETO,
        };

        return [
            'bloque_a_total' => $a['total'],
            'bloque_a_aceptados' => $a['aceptados'],
            'bloque_b_total' => $b['total'],
            'bloque_b_aceptados' => $b['aceptados'],
            'estado' => $estado->value,
        ];
    }
}

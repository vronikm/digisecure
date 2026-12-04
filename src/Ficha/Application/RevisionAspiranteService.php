<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Application;

use DigiSecure\Expediente\Infrastructure\ExpedienteRepository;
use DigiSecure\Ficha\Domain\Enum\EstadoFicha;
use DigiSecure\Ficha\Infrastructure\FichaRepository;
use DigiSecure\Shared\Domain\DomainException;

/**
 * El aspirante entrega su ficha a Talento Humano ("Enviar a revisión").
 *
 * Solo puede enviarla cuando:
 *  - la ficha esta en BORRADOR (nueva o devuelta con observaciones);
 *  - cargo todos los documentos obligatorios del Bloque A;
 *  - no tiene documentos RECHAZADOS ni VENCIDOS pendientes de reemplazo.
 *
 * Asi el personal recibe expedientes completos y el aspirante sabe en todo
 * momento que le falta (checklist del panel de su ficha).
 */
final class RevisionAspiranteService
{
    public function __construct(
        private readonly FichaRepository $fichas,
        private readonly ExpedienteRepository $expedientes,
        private readonly EnviarRevisionFichaService $enviarRevision,
    ) {
    }

    /**
     * Estado de la entrega para el panel del aspirante.
     *
     * @param array<string, mixed> $ficha
     * @return array{
     *     estado: string,
     *     documentos: array{total: int, aceptados: int, en_revision: int, sin_cargar: int,
     *                       por_corregir: list<array<string, mixed>>, por_vencer: list<array<string, mixed>>},
     *     pendientes: list<string>,
     *     puede_enviar: bool,
     *     devolucion: array{observaciones: string, fecha: string}|null
     * }
     */
    public function estado(array $ficha): array
    {
        $fichaId = (string) ($ficha['id'] ?? '');
        $estado = (string) ($ficha['estado'] ?? '');
        $documentos = $this->documentos($fichaId);
        $pendientes = self::pendientes($estado, $documentos);

        return [
            'estado' => $estado,
            'documentos' => $documentos,
            'pendientes' => $pendientes,
            'puede_enviar' => $estado === EstadoFicha::BORRADOR->value && $pendientes === [],
            'devolucion' => $estado === EstadoFicha::BORRADOR->value
                ? $this->fichas->ultimaDevolucionVigente($fichaId)
                : null,
        ];
    }

    /**
     * @throws DomainException si aun falta algo o la ficha no esta en borrador
     */
    public function enviar(string $fichaId, string $usuarioId, string $ip): void
    {
        $ficha = $this->fichas->findFichaById($fichaId);
        if ($ficha === null) {
            throw new DomainException('Ficha no encontrada.');
        }

        $estado = (string) ($ficha['estado'] ?? '');
        if ($estado !== EstadoFicha::BORRADOR->value) {
            throw new DomainException('Tu ficha ya fue enviada; Talento Humano la está revisando.');
        }

        $pendientes = self::pendientes($estado, $this->documentos($fichaId));
        if ($pendientes !== []) {
            throw new DomainException('Antes de enviarla: ' . implode(' ', $pendientes));
        }

        $this->enviarRevision->execute($fichaId, $usuarioId, $ip);
    }

    /**
     * Regla pura: que le falta al aspirante para poder enviar su ficha.
     *
     * @param array{total: int, sin_cargar: int, por_corregir: list<array<string, mixed>>} $documentos
     * @return list<string>
     */
    public static function pendientes(string $estadoFicha, array $documentos): array
    {
        if ($estadoFicha !== EstadoFicha::BORRADOR->value) {
            return [];
        }

        $pendientes = [];
        if ($documentos['total'] === 0) {
            $pendientes[] = 'Tu expediente de documentos aún no está disponible.';
        }
        if ($documentos['sin_cargar'] > 0) {
            $pendientes[] = $documentos['sin_cargar'] === 1
                ? 'Falta cargar 1 documento obligatorio.'
                : "Faltan cargar {$documentos['sin_cargar']} documentos obligatorios.";
        }
        $porCorregir = \count($documentos['por_corregir']);
        if ($porCorregir > 0) {
            $pendientes[] = $porCorregir === 1
                ? 'Tienes 1 documento rechazado o vencido por reemplazar.'
                : "Tienes {$porCorregir} documentos rechazados o vencidos por reemplazar.";
        }

        return $pendientes;
    }

    /**
     * @return array{total: int, aceptados: int, en_revision: int, sin_cargar: int,
     *               por_corregir: list<array<string, mixed>>, por_vencer: list<array<string, mixed>>}
     */
    private function documentos(string $fichaId): array
    {
        $hoy = date('Y-m-d');
        $expediente = $fichaId !== '' ? $this->expedientes->findExpedienteByFichaId($fichaId) : null;
        if ($expediente === null) {
            return ResumenPortalGuardiaService::clasificarDocumentos([], [], $hoy);
        }

        return ResumenPortalGuardiaService::clasificarDocumentos(
            $this->expedientes->getDocumentoTipos('A'),
            $this->expedientes->getDocumentos((string) $expediente['id'], 'A'),
            $hoy,
        );
    }
}

<?php

declare(strict_types=1);

namespace DigiSecure\Ficha\Application;

use DigiSecure\Asignacion\Infrastructure\AsignacionRepository;
use DigiSecure\Expediente\Infrastructure\ExpedienteRepository;
use DigiSecure\Ficha\Infrastructure\FichaRepository;

/**
 * Arma la portada del portal del guardia contratado: su ficha, el estado de
 * sus documentos (que debe hacer) y sus asignaciones vigentes.
 *
 * Solo lee datos del propio usuario (ficha creada por el) dentro del tenant
 * actual; nunca recibe IDs desde la peticion.
 */
final class ResumenPortalGuardiaService
{
    /** Dias de anticipacion para avisar "por vencer" (mismo criterio del cron). */
    public const DIAS_AVISO = 30;

    public function __construct(
        private readonly FichaRepository $fichas,
        private readonly ExpedienteRepository $expedientes,
        private readonly AsignacionRepository $asignaciones,
    ) {
    }

    /**
     * @return array{
     *     ficha: array<string, mixed>|null,
     *     expediente_id: string|null,
     *     documentos: array{total: int, aceptados: int, en_revision: int, sin_cargar: int,
     *                       por_corregir: list<array<string, mixed>>, por_vencer: list<array<string, mixed>>},
     *     asignaciones: list<array<string, mixed>>
     * }
     */
    public function resumen(string $usuarioId, ?string $hoy = null): array
    {
        $vacio = self::clasificarDocumentos([], [], $hoy ?? date('Y-m-d'));
        $ficha = $this->fichas->findFichaDelUsuario($usuarioId);
        if ($ficha === null) {
            return ['ficha' => null, 'expediente_id' => null, 'documentos' => $vacio, 'asignaciones' => []];
        }

        $fichaId = (string) $ficha['id'];
        $expediente = $this->expedientes->findExpedienteByFichaId($fichaId);
        $documentos = $vacio;
        $expedienteId = null;
        if ($expediente !== null) {
            $expedienteId = (string) $expediente['id'];
            $documentos = self::clasificarDocumentos(
                $this->expedientes->getDocumentoTipos('A'),
                $this->expedientes->getDocumentos($expedienteId, 'A'),
                $hoy ?? date('Y-m-d'),
            );
        }

        return [
            'ficha' => $ficha,
            'expediente_id' => $expedienteId,
            'documentos' => $documentos,
            'asignaciones' => $this->asignaciones->listarActivasDelGuardia($fichaId),
        ];
    }

    /**
     * Regla pura. Cuenta por espacio (tipo + indice) de los tipos obligatorios
     * vigentes, igual que el avance del expediente:
     *  - por corregir: RECHAZADO o VENCIDO (el guardia debe cargar uno nuevo);
     *  - por vencer: ACEPTADO que vence dentro de DIAS_AVISO dias;
     *  - sin cargar: espacios obligatorios sin archivo.
     *
     * @param list<array<string, mixed>> $tipos  tipos del Bloque A (getDocumentoTipos)
     * @param list<array<string, mixed>> $docs   documentos del Bloque A (getDocumentos)
     * @return array{total: int, aceptados: int, en_revision: int, sin_cargar: int,
     *               por_corregir: list<array<string, mixed>>, por_vencer: list<array<string, mixed>>}
     */
    public static function clasificarDocumentos(array $tipos, array $docs, string $hoy): array
    {
        $limite = (new \DateTimeImmutable($hoy))->modify('+' . self::DIAS_AVISO . ' days')->format('Y-m-d');

        $docsPorCodigo = [];
        foreach ($docs as $doc) {
            $codigo = (string) ($doc['tipo_codigo'] ?? '');
            $indice = max(1, (int) ($doc['documento_indice'] ?? 1));
            if ($codigo !== '') {
                $docsPorCodigo[$codigo][$indice] ??= $doc;
            }
        }

        $r = ['total' => 0, 'aceptados' => 0, 'en_revision' => 0, 'sin_cargar' => 0, 'por_corregir' => [], 'por_vencer' => []];
        foreach ($tipos as $tipo) {
            if ((int) ($tipo['obligatorio'] ?? 0) !== 1) {
                continue;
            }
            $codigo = (string) ($tipo['codigo'] ?? '');
            $espacios = max(1, (int) ($tipo['numero_documentos'] ?? 1));
            for ($i = 1; $i <= $espacios; $i++) {
                $r['total']++;
                $doc = $docsPorCodigo[$codigo][$i] ?? null;
                if ($doc === null || (string) ($doc['archivo_nombre_storage'] ?? '') === '') {
                    $r['sin_cargar']++;
                    continue;
                }

                $item = [
                    'doc_id' => (string) $doc['id'],
                    'tipo_id' => (string) $doc['documento_tipo_id'],
                    'nombre' => (string) ($tipo['nombre'] ?? $codigo) . ($espacios > 1 ? " ({$i}/{$espacios})" : ''),
                    'estado' => (string) ($doc['estado'] ?? ''),
                    'observacion' => (string) ($doc['observacion_revisor'] ?? ''),
                    'fecha_vencimiento' => $doc['fecha_vencimiento'] !== null ? (string) $doc['fecha_vencimiento'] : null,
                ];

                switch ($item['estado']) {
                    case 'ACEPTADO':
                        $r['aceptados']++;
                        $vence = $item['fecha_vencimiento'] !== null ? substr($item['fecha_vencimiento'], 0, 10) : null;
                        if ($vence !== null && $vence >= $hoy && $vence <= $limite) {
                            $r['por_vencer'][] = $item;
                        }
                        break;
                    case 'EN_REVISION':
                        $r['en_revision']++;
                        break;
                    case 'RECHAZADO':
                    case 'VENCIDO':
                        $r['por_corregir'][] = $item;
                        break;
                }
            }
        }

        usort(
            $r['por_vencer'],
            static fn(array $a, array $b): int => strcmp((string) $a['fecha_vencimiento'], (string) $b['fecha_vencimiento']),
        );

        return $r;
    }
}

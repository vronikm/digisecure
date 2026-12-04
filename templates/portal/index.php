<?php
/**
 * Portal del guardia contratado (rol 'guardia').
 *
 * Variables: $user, $csrfToken, $currentPath, $error, $diasAviso,
 *            $ficha (array|null), $expediente_id (string|null),
 *            $documentos (array|null), $asignaciones (list)
 */

use DigiSecure\Kernel\View\ViewRenderer;

/** @var \DigiSecure\Kernel\View\ViewRenderer $view */
/** @var \DigiSecure\Security\Auth\AuthenticatedUser $user */

$view->layout('layout/app');
$e = ViewRenderer::e(...);

$fecha = static function (?string $valor): string {
    if ($valor === null || $valor === '') {
        return '';
    }
    $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($valor, 0, 10));
    return $dt !== false ? $dt->format('d/m/Y') : '';
};
$diasHasta = static function (?string $valor): ?int {
    if ($valor === null || $valor === '') {
        return null;
    }
    $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($valor, 0, 10));
    if ($dt === false) {
        return null;
    }
    return (int) (new \DateTimeImmutable('today'))->diff($dt)->format('%r%a');
};

$docs = is_array($documentos ?? null) ? $documentos : null;
$expId = (string) ($expediente_id ?? '');
$porCorregir = $docs['por_corregir'] ?? [];
$porVencer = $docs['por_vencer'] ?? [];
$sinCargar = (int) ($docs['sin_cargar'] ?? 0);
$total = (int) ($docs['total'] ?? 0);
$aceptados = (int) ($docs['aceptados'] ?? 0);
$enRevision = (int) ($docs['en_revision'] ?? 0);
$pct = $total > 0 ? (int) round($aceptados * 100 / $total) : 0;
$pendientes = count($porCorregir) + count($porVencer) + ($sinCargar > 0 ? 1 : 0);
$asignaciones = $asignaciones ?? [];
$modalidad = ['fijo' => 'Puesto fijo', 'rotativo' => 'Rotativo', 'eventual' => 'Eventual'];
?>

<?php $view->section('title') ?>Mi portal - DigiSecure<?php $view->endSection() ?>

<?php $view->section('content') ?>
<div class="ds-page-header">
    <div class="ds-page-title">
        <span class="ds-page-mark"><i class="bi bi-person-badge-fill"></i></span>
        <div>
            <h1>Hola, <?= $e($user->nombres) ?></h1>
            <small>Portal del empleado · <?= $e($user->tenantNombre) ?></small>
        </div>
    </div>
</div>

<?php if (!empty($error)): ?>
<div class="ds-callout tone-danger" role="alert">
    <i class="bi bi-exclamation-octagon"></i>
    <div><strong>No pudimos cargar tu información</strong> Intenta de nuevo en unos minutos. Si el problema continúa, avisa a Talento Humano.</div>
</div>
<?php elseif ($ficha === null): ?>
<div class="ds-card">
    <div class="ds-card-body">
        <div class="ds-empty-state">
            <div class="ds-empty-icon"><i class="bi bi-person-vcard"></i></div>
            <h3>Tu ficha aún no está vinculada a tu cuenta</h3>
            <p>Comunícate con Talento Humano para que la revisen. Mientras tanto puedes cambiar tu contraseña.</p>
            <a href="<?= $view->url('/perfil/password') ?>" class="ds-btn ds-btn-ghost"><i class="bi bi-key"></i>Cambiar contraseña</a>
        </div>
    </div>
</div>
<?php else: ?>

<section class="pg-bloque" aria-labelledby="pg-pendientes">
    <h2 id="pg-pendientes" class="pg-titulo">
        <i class="bi bi-list-check"></i>Qué debes hacer
        <?php if ($pendientes > 0): ?><span class="ds-badge tone-warning no-dot"><?= $pendientes ?></span><?php endif ?>
    </h2>

    <?php if ($pendientes === 0): ?>
    <div class="ds-callout tone-success" role="status">
        <i class="bi bi-check-circle-fill"></i>
        <div>
            <strong>Tus documentos están al día</strong>
            <?= $enRevision > 0
                ? 'Talento Humano está revisando ' . $enRevision . ' documento' . ($enRevision !== 1 ? 's' : '') . '. Te avisaremos si hace falta corregir algo.'
                : 'No tienes documentos rechazados, vencidos ni por vencer en los próximos ' . (int) $diasAviso . ' días.' ?>
        </div>
    </div>
    <?php else: ?>
    <ul class="pg-tareas">
        <?php foreach ($porCorregir as $d):
            $vencido = $d['estado'] === 'VENCIDO'; ?>
        <li class="pg-tarea <?= $vencido ? 'is-vencido' : 'is-rechazado' ?>">
            <span class="pg-tarea-icono"><i class="bi <?= $vencido ? 'bi-calendar-x' : 'bi-x-octagon' ?>"></i></span>
            <div class="pg-tarea-texto">
                <strong><?= $e($d['nombre']) ?></strong>
                <span class="ds-badge tone-danger no-dot"><?= $vencido ? 'Vencido' : 'Rechazado' ?></span>
                <?php if ($vencido): ?>
                <p>Venció el <?= $e($fecha($d['fecha_vencimiento'])) ?>. Carga el documento renovado.</p>
                <?php elseif ($d['observacion'] !== ''): ?>
                <p><span class="pg-motivo">Motivo:</span> <?= $e($d['observacion']) ?></p>
                <?php else: ?>
                <p>Carga una versión corregida.</p>
                <?php endif ?>
            </div>
            <div class="pg-tarea-acciones">
                <a href="<?= $view->url('/expedientes/' . $expId . '/documento/' . $d['tipo_id']) ?>" class="ds-btn ds-btn-primary ds-btn-sm">
                    <i class="bi bi-upload"></i>Cargar nuevo
                </a>
                <a href="<?= $view->url('/expedientes/documento/' . $d['doc_id']) ?>" class="ds-btn ds-btn-ghost ds-btn-sm" aria-label="Ver <?= $e($d['nombre']) ?>">
                    <i class="bi bi-eye"></i>Ver
                </a>
            </div>
        </li>
        <?php endforeach ?>

        <?php foreach ($porVencer as $d):
            $dias = $diasHasta($d['fecha_vencimiento']); ?>
        <li class="pg-tarea is-por-vencer">
            <span class="pg-tarea-icono"><i class="bi bi-hourglass-split"></i></span>
            <div class="pg-tarea-texto">
                <strong><?= $e($d['nombre']) ?></strong>
                <span class="ds-badge tone-warning no-dot">
                    <?= $dias === 0 ? 'Vence hoy' : ($dias === 1 ? 'Vence mañana' : 'Vence en ' . (int) $dias . ' días') ?>
                </span>
                <p>Vence el <?= $e($fecha($d['fecha_vencimiento'])) ?>. Ve tramitando la renovación: cuando venza podrás cargarla aquí.</p>
            </div>
            <div class="pg-tarea-acciones">
                <a href="<?= $view->url('/expedientes/documento/' . $d['doc_id']) ?>" class="ds-btn ds-btn-ghost ds-btn-sm" aria-label="Ver <?= $e($d['nombre']) ?>">
                    <i class="bi bi-eye"></i>Ver
                </a>
            </div>
        </li>
        <?php endforeach ?>

        <?php if ($sinCargar > 0): ?>
        <li class="pg-tarea is-sin-cargar">
            <span class="pg-tarea-icono"><i class="bi bi-file-earmark-plus"></i></span>
            <div class="pg-tarea-texto">
                <strong><?= $sinCargar ?> documento<?= $sinCargar !== 1 ? 's' : '' ?> sin cargar</strong>
                <p>Revisa tu expediente y sube los que faltan.</p>
            </div>
            <div class="pg-tarea-acciones">
                <a href="<?= $view->url('/mi-portal/documentos') ?>" class="ds-btn ds-btn-outline ds-btn-sm">
                    <i class="bi bi-folder2-open"></i>Mis documentos
                </a>
            </div>
        </li>
        <?php endif ?>
    </ul>
    <?php endif ?>
</section>

<?php if ($total > 0): ?>
<section class="pg-bloque" aria-labelledby="pg-documentos">
    <h2 id="pg-documentos" class="pg-titulo"><i class="bi bi-folder2-open"></i>Mis documentos</h2>
    <a href="<?= $view->url('/mi-portal/documentos') ?>" class="ds-card pg-resumen-docs">
        <div class="ds-card-body">
            <div class="pg-resumen-fila">
                <span>Documentos aceptados</span>
                <strong><?= $aceptados ?> de <?= $total ?></strong>
            </div>
            <div class="ds-progress" role="progressbar" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Documentos aceptados">
                <div class="ds-progress-bar <?= $pct >= 100 ? 'tone-success' : 'tone-info' ?>" style="width: <?= $pct ?>%"></div>
            </div>
            <div class="pg-resumen-chips">
                <?php if ($enRevision > 0): ?><span class="ds-badge tone-info no-dot"><i class="bi bi-clock"></i> <?= $enRevision ?> en revisión</span><?php endif ?>
                <?php if ($porCorregir !== []): ?><span class="ds-badge tone-danger no-dot"><?= count($porCorregir) ?> por corregir</span><?php endif ?>
                <?php if ($porVencer !== []): ?><span class="ds-badge tone-warning no-dot"><?= count($porVencer) ?> por vencer</span><?php endif ?>
                <?php if ($sinCargar > 0): ?><span class="ds-badge tone-muted no-dot"><?= $sinCargar ?> sin cargar</span><?php endif ?>
                <span class="pg-ver-mas">Ver expediente <i class="bi bi-chevron-right"></i></span>
            </div>
        </div>
    </a>
</section>
<?php endif ?>

<section class="pg-bloque" aria-labelledby="pg-puestos">
    <h2 id="pg-puestos" class="pg-titulo"><i class="bi bi-geo-alt"></i>Mis puestos asignados</h2>
    <?php if ($asignaciones === []): ?>
    <div class="ds-card">
        <div class="ds-card-body">
            <div class="ds-empty-state">
                <div class="ds-empty-icon"><i class="bi bi-building"></i></div>
                <h3>Aún no tienes un puesto asignado</h3>
                <p>Cuando Operaciones te asigne a un puesto, aquí verás la dirección, el horario y el contacto en sitio.</p>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="pg-puestos">
        <?php foreach ($asignaciones as $a):
            $direccion = trim(implode(', ', array_filter([(string) ($a['puesto_direccion'] ?? ''), (string) ($a['puesto_ciudad'] ?? '')])));
            $tieneMapa = ($a['puesto_latitud'] ?? null) !== null && ($a['puesto_longitud'] ?? null) !== null;
            $telefono = preg_replace('/[^0-9+]/', '', (string) ($a['puesto_telefono'] ?? '')) ?? ''; ?>
        <article class="ds-card pg-puesto">
            <div class="ds-card-header">
                <span class="ds-card-mark"><i class="bi bi-shield-check"></i></span>
                <div>
                    <div class="ds-card-title"><?= $e((string) $a['puesto_nombre']) ?></div>
                    <div class="ds-card-subtitle"><?= $e((string) $a['cliente_nombre']) ?></div>
                </div>
            </div>
            <div class="ds-card-body">
                <dl class="pg-datos">
                    <?php if ($direccion !== ''): ?>
                    <div><dt><i class="bi bi-geo-alt"></i>Dirección</dt><dd><?= $e($direccion) ?></dd></div>
                    <?php endif ?>
                    <?php if (!empty($a['puesto_horario'])): ?>
                    <div><dt><i class="bi bi-clock"></i>Horario</dt><dd><?= $e((string) $a['puesto_horario']) ?></dd></div>
                    <?php endif ?>
                    <div><dt><i class="bi bi-calendar-check"></i>Desde</dt><dd><?= $e($fecha((string) $a['fecha_inicio'])) ?><?= !empty($a['fecha_fin']) ? ' hasta ' . $e($fecha((string) $a['fecha_fin'])) : '' ?></dd></div>
                    <?php if (!empty($a['rol_en_puesto']) || !empty($a['puesto_modalidad'])): ?>
                    <div><dt><i class="bi bi-person-gear"></i>Función</dt><dd><?= $e(trim(implode(' · ', array_filter([(string) ($a['rol_en_puesto'] ?? ''), $modalidad[(string) ($a['puesto_modalidad'] ?? '')] ?? ''])))) ?></dd></div>
                    <?php endif ?>
                    <?php if (!empty($a['puesto_contacto'])): ?>
                    <div><dt><i class="bi bi-person-lines-fill"></i>Contacto</dt><dd><?= $e((string) $a['puesto_contacto']) ?></dd></div>
                    <?php endif ?>
                </dl>
                <?php if ($telefono !== '' || $tieneMapa): ?>
                <div class="pg-puesto-acciones">
                    <?php if ($telefono !== ''): ?>
                    <a href="tel:<?= $e($telefono) ?>" class="ds-btn ds-btn-outline ds-btn-sm"><i class="bi bi-telephone"></i>Llamar al sitio</a>
                    <?php endif ?>
                    <?php if ($tieneMapa): ?>
                    <a href="https://www.google.com/maps?q=<?= $e((string) $a['puesto_latitud']) ?>,<?= $e((string) $a['puesto_longitud']) ?>" target="_blank" rel="noopener" class="ds-btn ds-btn-outline ds-btn-sm"><i class="bi bi-map"></i>Cómo llegar</a>
                    <?php endif ?>
                </div>
                <?php endif ?>
            </div>
        </article>
        <?php endforeach ?>
    </div>
    <?php endif ?>
</section>

<nav class="pg-accesos" aria-label="Accesos rápidos">
    <a href="<?= $view->url('/mi-portal/ficha') ?>" class="ds-btn ds-btn-ghost"><i class="bi bi-person-vcard"></i>Mi ficha</a>
    <a href="<?= $view->url('/mi-portal/documentos') ?>" class="ds-btn ds-btn-ghost"><i class="bi bi-folder2-open"></i>Mis documentos</a>
    <a href="<?= $view->url('/perfil/password') ?>" class="ds-btn ds-btn-ghost"><i class="bi bi-key"></i>Cambiar contraseña</a>
</nav>
<?php endif ?>
<?php $view->endSection() ?>

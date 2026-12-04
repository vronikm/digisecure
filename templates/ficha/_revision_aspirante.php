<?php
/**
 * Panel del aspirante en su ficha: estado de la entrega a Talento Humano.
 *
 * Variables: $revisionAspirante (RevisionAspiranteService::estado), $fichaId,
 * $expedienteUrl, $csrfToken, $view, $e.
 */

/** @var array<string, mixed> $revisionAspirante */
$ra = $revisionAspirante;
$raDocs = $ra['documentos'];
$raTotal = (int) $raDocs['total'];
$raCargados = $raTotal - (int) $raDocs['sin_cargar'];
$raPorCorregir = count($raDocs['por_corregir']);
$raDevolucion = $ra['devolucion'];
?>
<?php if ($ra['estado'] === 'EN_REVISION'): ?>
<div class="ds-callout tone-info mb-4" role="status">
    <i class="bi bi-hourglass-split"></i>
    <div>
        <strong>Tu ficha está en revisión</strong>
        Talento Humano está revisando tus datos y documentos. Si algo debe corregirse te avisaremos por correo
        y lo verás aquí. Mientras tanto puedes reemplazar cualquier documento que te rechacen.
    </div>
</div>
<?php elseif ($ra['estado'] === 'COMPLETA'): ?>
<div class="ds-callout tone-success mb-4" role="status">
    <i class="bi bi-patch-check"></i>
    <div>
        <strong>Tu ficha fue aprobada</strong>
        Talento Humano se comunicará contigo para los siguientes pasos del proceso.
    </div>
</div>
<?php elseif ($ra['estado'] === 'BORRADOR'): ?>
    <?php if ($raDevolucion !== null): ?>
    <div class="ds-callout tone-warning mb-3" role="alert">
        <i class="bi bi-arrow-return-left"></i>
        <div>
            <strong>Talento Humano te devolvió la ficha para corregirla</strong>
            <p class="ra-observaciones"><?= nl2br($e($raDevolucion['observaciones'])) ?></p>
            <p class="ra-fecha">Devuelta el <?= $e(date('d/m/Y H:i', strtotime($raDevolucion['fecha']) ?: time())) ?>.
                Corrige lo indicado, guarda los cambios y vuelve a enviarla.</p>
        </div>
    </div>
    <?php endif ?>

    <div class="card shadow-sm mb-4 ra-card">
        <div class="card-body">
            <div class="ra-head">
                <div>
                    <h2 class="ra-title"><i class="bi bi-send-check"></i>Entrega de tu ficha</h2>
                    <p class="ra-sub">Cuando tengas todo listo, envía tu ficha para que Talento Humano la revise.</p>
                </div>
                <?php if ($ra['puede_enviar']): ?>
                <form method="POST" action="<?= $view->url('/guardias/' . $fichaId . '/revision') ?>"
                      data-confirm
                      data-confirm-title="Enviar a revisión"
                      data-confirm-text="Talento Humano revisará tu ficha y tus documentos. Asegúrate de haber guardado los últimos cambios de tu ficha."
                      data-confirm-type="success"
                      data-confirm-button="Sí, enviar">
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                    <button type="submit" class="ds-btn ds-btn-success"><i class="bi bi-send"></i>Enviar a revisión</button>
                </form>
                <?php else: ?>
                <button type="button" class="ds-btn ds-btn-success" disabled aria-describedby="raPendientes">
                    <i class="bi bi-send"></i>Enviar a revisión
                </button>
                <?php endif ?>
            </div>

            <ul class="ra-checklist">
                <li class="<?= $raTotal > 0 && $raCargados === $raTotal ? 'ok' : 'pend' ?>">
                    <i class="bi <?= $raTotal > 0 && $raCargados === $raTotal ? 'bi-check-circle-fill' : 'bi-circle' ?>"></i>
                    <span>Documentos obligatorios cargados: <strong><?= $raCargados ?> de <?= $raTotal ?></strong></span>
                </li>
                <li class="<?= $raPorCorregir === 0 ? 'ok' : 'bad' ?>">
                    <i class="bi <?= $raPorCorregir === 0 ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i>
                    <span><?= $raPorCorregir === 0
                        ? 'Ningún documento rechazado ni vencido'
                        : 'Documentos rechazados o vencidos por reemplazar: <strong>' . $raPorCorregir . '</strong>' ?></span>
                </li>
                <li class="info">
                    <i class="bi bi-info-circle"></i>
                    <span>Guarda tu ficha con el botón <strong>Guardar Cambios</strong> antes de enviarla.</span>
                </li>
            </ul>

            <?php if (!$ra['puede_enviar']): ?>
            <div class="ra-pendientes" id="raPendientes">
                <span><?= $e(implode(' ', $ra['pendientes'])) ?></span>
                <a href="<?= $view->url($expedienteUrl) ?>" class="ds-btn ds-btn-outline ds-btn-sm">
                    <i class="bi bi-folder2-open"></i>Ir a mis documentos
                </a>
            </div>
            <?php endif ?>
        </div>
    </div>
<?php endif ?>

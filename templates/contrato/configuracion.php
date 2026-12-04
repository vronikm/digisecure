<?php
/**
 * Configuracion -> Contrato de trabajo.
 *
 * Variables: $user, $csrfToken, $currentPath, $config, $variables, $error?
 */

use DigiSecure\Kernel\View\ViewRenderer;

/** @var ViewRenderer $view */
$view->layout('layout/app');
$e = ViewRenderer::e(...);
$c = $config;
?>

<?php $view->section('title') ?>Contrato de trabajo - DigiSecure<?php $view->endSection() ?>

<?php $view->section('breadcrumb') ?>
<li class="breadcrumb-item active" aria-current="page">Contrato de trabajo</li>
<?php $view->endSection() ?>

<?php $view->section('content') ?>
<div class="ds-page-header">
    <div class="ds-page-title">
        <span class="ds-page-mark"><i class="bi bi-file-earmark-text"></i></span>
        <div>
            <h1>Contrato de trabajo</h1>
            <small>Quién firma por la empresa, los datos que se sugieren al contratar y el texto del contrato.</small>
        </div>
    </div>
</div>

<?php if (!empty($error)): ?>
<div class="ds-callout tone-danger mb-3" role="alert">
    <i class="bi bi-exclamation-octagon"></i>
    <div><strong>No se pudo guardar</strong><?= $e($error) ?></div>
</div>
<?php endif ?>

<div class="ds-callout tone-warning mb-3">
    <i class="bi bi-shield-exclamation"></i>
    <div>
        <strong>El modelo base es un punto de partida</strong>
        Está redactado sobre el Código del Trabajo, pero no reemplaza la revisión de un abogado. Antes de usarlo,
        pide al asesor legal de la empresa que lo revise y ajusta aquí el texto.
    </div>
</div>

<form method="post" action="<?= $view->url('/configuracion/contrato') ?>" class="ds-form-main" id="contratoConfigForm">
    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="ds-card mb-4">
                <div class="ds-card-header">
                    <span class="ds-card-mark"><i class="bi bi-person-badge"></i></span>
                    <div>
                        <div class="ds-card-title">Firma por la empresa</div>
                        <div class="ds-card-subtitle">Aparece en el encabezado y en la firma del contrato</div>
                    </div>
                </div>
                <div class="ds-card-body">
                    <label class="form-label" for="cfRepresentante">Representante legal</label>
                    <input type="text" id="cfRepresentante" name="representante_legal" class="form-control mb-3" maxlength="160"
                           value="<?= $e((string) $c['representante_legal']) ?>" placeholder="Nombres y apellidos">
                    <label class="form-label" for="cfRepCedula">Cédula del representante <span class="ds-cell-sub">(opcional)</span></label>
                    <input type="text" id="cfRepCedula" name="representante_cedula" class="form-control" maxlength="10" inputmode="numeric"
                           value="<?= $e((string) $c['representante_cedula']) ?>">
                </div>
            </div>

            <div class="ds-card mb-4">
                <div class="ds-card-header">
                    <span class="ds-card-mark"><i class="bi bi-magic"></i></span>
                    <div>
                        <div class="ds-card-title">Valores sugeridos al contratar</div>
                        <div class="ds-card-subtitle">Se precargan en Reclutamiento; se pueden cambiar en cada contratación</div>
                    </div>
                </div>
                <div class="ds-card-body">
                    <label class="form-label" for="cfCargo">Cargo</label>
                    <input type="text" id="cfCargo" name="cargo_sugerido" class="form-control mb-3" required minlength="3" maxlength="120"
                           value="<?= $e((string) $c['cargo_sugerido']) ?>">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label" for="cfSueldo">Sueldo mensual (USD)</label>
                            <input type="text" id="cfSueldo" name="sueldo_sugerido" class="form-control" inputmode="decimal" placeholder="0.00"
                                   value="<?= $e((string) $c['sueldo_sugerido']) ?>">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="cfHoras">Horas semanales</label>
                            <input type="number" id="cfHoras" name="horas_semanales" class="form-control" required min="1" max="40"
                                   value="<?= $e((string) $c['horas_semanales']) ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="ds-card mb-4">
                <div class="ds-card-header">
                    <span class="ds-card-mark"><i class="bi bi-braces"></i></span>
                    <div>
                        <div class="ds-card-title">Variables disponibles</div>
                        <div class="ds-card-subtitle">Escríbelas en el texto tal cual; se reemplazan al generar el PDF</div>
                    </div>
                </div>
                <div class="ds-card-body">
                    <ul class="ct-variables">
                        <?php foreach ($variables as $var => $desc): ?>
                        <li><code>{{<?= $e($var) ?>}}</code><span><?= $e($desc) ?></span></li>
                        <?php endforeach ?>
                    </ul>
                    <p class="ds-cell-sub mb-0">Si un dato no está registrado, el PDF deja una línea para completarlo a mano.</p>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="ds-card">
                <div class="ds-card-header">
                    <span class="ds-card-mark"><i class="bi bi-journal-text"></i></span>
                    <div>
                        <div class="ds-card-title">Texto del contrato
                            <?php if (!empty($c['usa_modelo_base'])): ?><span class="ds-badge tone-info no-dot">Modelo base</span><?php else: ?><span class="ds-badge tone-success no-dot">Texto propio</span><?php endif ?>
                        </div>
                        <div class="ds-card-subtitle"><code># Título</code> centrado · <code>## Cláusula</code> en negrita · párrafos separados por una línea en blanco</div>
                    </div>
                </div>
                <div class="ds-card-body">
                    <textarea name="texto_plantilla" class="form-control ct-texto" rows="28" spellcheck="true"
                              aria-label="Texto del contrato"><?= $e((string) $c['texto']) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="ct-acciones">
        <?php if (empty($c['usa_modelo_base'])): ?>
        <button type="submit" name="accion" value="restaurar" class="ds-btn ds-btn-ghost" formnovalidate
                data-confirm
                data-confirm-title="Restaurar modelo base"
                data-confirm-text="Se descartará el texto propio de la empresa y se usará el modelo base del sistema."
                data-confirm-type="warning"
                data-confirm-button="Sí, restaurar">
            <i class="bi bi-arrow-counterclockwise"></i>Restaurar modelo base
        </button>
        <?php endif ?>
        <button type="submit" name="accion" value="guardar" class="ds-btn ds-btn-primary">
            <i class="bi bi-check2-circle"></i>Guardar configuración
        </button>
    </div>
</form>
<?php $view->endSection() ?>

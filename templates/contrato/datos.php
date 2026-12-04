<?php
/**
 * Datos de contratacion de un empleado (fecha de ingreso, cargo, sueldo...).
 *
 * Variables: $user, $csrfToken, $currentPath, $ficha, $valores, $error?
 */

use DigiSecure\Kernel\View\ViewRenderer;

/** @var ViewRenderer $view */
$view->layout('layout/app');
$e = ViewRenderer::e(...);
$fichaId = (string) $ficha['id'];
$nombre = trim((string) $ficha['apellidos'] . ' ' . (string) $ficha['nombres']);
$v = $valores;
?>

<?php $view->section('title') ?>Datos de contratación - DigiSecure<?php $view->endSection() ?>

<?php $view->section('breadcrumb') ?>
<li class="breadcrumb-item"><a href="<?= $view->url('/guardias') ?>">Empleados</a></li>
<li class="breadcrumb-item"><a href="<?= $view->url('/guardias/' . $fichaId) ?>"><?= $e($nombre) ?></a></li>
<li class="breadcrumb-item active" aria-current="page">Datos de contratación</li>
<?php $view->endSection() ?>

<?php $view->section('content') ?>
<div class="ds-page-header">
    <div class="ds-page-title">
        <span class="ds-page-mark"><i class="bi bi-briefcase"></i></span>
        <div>
            <h1>Datos de contratación</h1>
            <small><?= $e($nombre) ?> · Ficha <?= $e((string) $ficha['correlativo']) ?></small>
        </div>
    </div>
    <a href="<?= $view->url('/guardias/' . $fichaId) ?>" class="ds-btn ds-btn-ghost ds-btn-sm"><i class="bi bi-arrow-left"></i>Volver a la ficha</a>
</div>

<?php if (!empty($error)): ?>
<div class="ds-callout tone-danger mb-3" role="alert">
    <i class="bi bi-exclamation-octagon"></i>
    <div><strong>Revisa los datos</strong><?= $e($error) ?></div>
</div>
<?php endif ?>

<form method="post" action="<?= $view->url('/guardias/' . $fichaId . '/contratacion') ?>" class="ds-form-main">
    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
    <div class="ds-card">
        <div class="ds-card-header tone-success">
            <span class="ds-card-mark"><i class="bi bi-file-earmark-text"></i></span>
            <div>
                <div class="ds-card-title">Relación laboral</div>
                <div class="ds-card-subtitle">Se usa en el contrato de trabajo y en la hoja para el aviso de entrada al IESS</div>
            </div>
        </div>
        <div class="ds-card-body">
            <div class="ct-grid">
                <div>
                    <label class="form-label" for="dcFecha">Fecha de ingreso</label>
                    <input type="date" id="dcFecha" name="fecha_ingreso" class="form-control" required value="<?= $e((string) $v['fecha_ingreso']) ?>">
                </div>
                <div>
                    <label class="form-label" for="dcCargo">Cargo</label>
                    <input type="text" id="dcCargo" name="cargo" class="form-control" required minlength="3" maxlength="120" value="<?= $e((string) $v['cargo']) ?>">
                </div>
                <div>
                    <label class="form-label" for="dcSueldo">Sueldo mensual (USD)</label>
                    <input type="text" id="dcSueldo" name="sueldo" class="form-control" required inputmode="decimal" placeholder="0.00" value="<?= $e((string) $v['sueldo']) ?>">
                </div>
                <div>
                    <label class="form-label" for="dcHoras">Horas semanales</label>
                    <input type="number" id="dcHoras" name="horas_semanales" class="form-control" required min="1" max="40" value="<?= $e((string) $v['horas_semanales']) ?>">
                </div>
                <div>
                    <label class="form-label" for="dcLugar">Lugar de trabajo</label>
                    <input type="text" id="dcLugar" name="lugar_trabajo" class="form-control" maxlength="160" value="<?= $e((string) $v['lugar_trabajo']) ?>">
                </div>
            </div>
            <p class="ds-cell-sub mt-3 mb-0"><i class="bi bi-info-circle"></i> Contrato a plazo indefinido con periodo de prueba de 90 días. Verifica que el sueldo no sea menor al salario básico unificado ni al mínimo sectorial vigente.</p>
        </div>
    </div>
    <div class="ct-acciones">
        <a href="<?= $view->url('/guardias/' . $fichaId) ?>" class="ds-btn ds-btn-ghost">Cancelar</a>
        <button type="submit" class="ds-btn ds-btn-primary"><i class="bi bi-check2-circle"></i>Guardar datos</button>
    </div>
</form>
<?php $view->endSection() ?>

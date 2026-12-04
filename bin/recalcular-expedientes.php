<?php
/**
 * =====================================================================
 * DigiSecure - CLI: Recalcular el avance de los expedientes
 * =====================================================================
 *
 * Los contadores Bloque A/B de `expedientes` se guardan para listar rapido.
 * Si la configuracion de tipos de documento cambio despues de las ultimas
 * subidas/revisiones, quedan desfasados (p.ej. "0/25" cuando hoy se exigen 30).
 * Desde 2026-12 se recalculan solos al configurar tipos; este script corrige
 * los datos que ya estaban guardados. Es idempotente.
 *
 * Uso (desde la raiz del proyecto):
 *
 *     php bin/recalcular-expedientes.php --dry-run   # solo informa
 *     php bin/recalcular-expedientes.php             # aplica
 *     php bin/recalcular-expedientes.php --tenant=ID # solo un tenant
 *
 * NUNCA exponer este script via HTTP - bin/ esta bloqueado por .htaccess.
 * =====================================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden: este script solo se ejecuta desde CLI.\n";
    exit(1);
}

define('DIGISECURE_ROOT', dirname(__DIR__));

$autoload = DIGISECURE_ROOT . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "ERROR: vendor/autoload.php no encontrado. Ejecuta `composer install`.\n");
    exit(1);
}
require $autoload;

use DigiSecure\Expediente\Application\RecalcularProgresoExpediente;
use DigiSecure\Expediente\Infrastructure\ExpedienteRepository;
use DigiSecure\Infrastructure\Persistence\PdoConnection;
use DigiSecure\Kernel\Config\Config;
use DigiSecure\Kernel\Config\EnvLoader;
use DigiSecure\Tenant\Domain\TenantContext;

$dryRun = false;
$tenantFiltro = null;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif (str_starts_with($arg, '--tenant=')) {
        $tenantFiltro = substr($arg, 9);
    } elseif (in_array($arg, ['-h', '--help', 'help'], true)) {
        echo "Uso: php bin/recalcular-expedientes.php [--dry-run] [--tenant=ID]\n";
        exit(0);
    } else {
        fwrite(STDERR, "Opcion desconocida: {$arg}\n");
        exit(1);
    }
}

if (!is_file(DIGISECURE_ROOT . '/.env')) {
    fwrite(STDERR, "ERROR: .env no encontrado.\n");
    exit(1);
}

$envVars = EnvLoader::load(DIGISECURE_ROOT . '/.env');
$config = new Config([
    'db' => [
        'host' => $envVars['DB_HOST'] ?? '127.0.0.1',
        'port' => $envVars['DB_PORT'] ?? '3306',
        'database' => $envVars['DB_DATABASE'] ?? 'digisecure',
        'username' => $envVars['DB_USERNAME'] ?? '',
        'password' => $envVars['DB_PASSWORD'] ?? '',
        'charset' => $envVars['DB_CHARSET'] ?? 'utf8mb4',
        'collation' => $envVars['DB_COLLATION'] ?? 'utf8mb4_unicode_ci',
    ],
]);
date_default_timezone_set($envVars['APP_TIMEZONE'] ?? 'America/Guayaquil');

try {
    $db = PdoConnection::fromConfig($config);

    $sql = 'SELECT id, razon_social, estado FROM tenants';
    $bindings = [];
    if ($tenantFiltro !== null) {
        $sql .= ' WHERE id = :id';
        $bindings['id'] = $tenantFiltro;
    }
    $tenants = $db->fetchAll($sql . ' ORDER BY razon_social', $bindings);

    echo 'DigiSecure :: Recalcular avance de expedientes' . ($dryRun ? ' (DRY-RUN, no guarda)' : '') . "\n";
    echo str_repeat('-', 78) . "\n";

    $totalCambiados = 0;
    foreach ($tenants as $t) {
        $ctx = new TenantContext();
        $ctx->set((string) $t['id'], (string) $t['razon_social'], (string) $t['estado']);
        $repo = new ExpedienteRepository($db, $ctx);
        $guardados = $repo->listarProgresoGuardado();
        if ($guardados === []) {
            continue;
        }

        $cambiados = 0;
        if ($dryRun) {
            foreach ($guardados as $g) {
                $id = (string) $g['id'];
                $nuevo = RecalcularProgresoExpediente::calcular(
                    $repo->resumenActivosByBloque($id, 'A'),
                    $repo->resumenActivosByBloque($id, 'B'),
                );
                if ((int) $g['bloque_a_total'] !== $nuevo['bloque_a_total']
                    || (int) $g['bloque_a_aceptados'] !== $nuevo['bloque_a_aceptados']
                    || (int) $g['bloque_b_total'] !== $nuevo['bloque_b_total']
                    || (int) $g['bloque_b_aceptados'] !== $nuevo['bloque_b_aceptados']
                    || (string) $g['estado'] !== $nuevo['estado']) {
                    $cambiados++;
                    printf(
                        "  %s  A %d/%d -> %d/%d  B %d/%d -> %d/%d  %s -> %s\n",
                        $id,
                        (int) $g['bloque_a_aceptados'], (int) $g['bloque_a_total'],
                        $nuevo['bloque_a_aceptados'], $nuevo['bloque_a_total'],
                        (int) $g['bloque_b_aceptados'], (int) $g['bloque_b_total'],
                        $nuevo['bloque_b_aceptados'], $nuevo['bloque_b_total'],
                        (string) $g['estado'], $nuevo['estado'],
                    );
                }
            }
        } else {
            $cambiados = (new RecalcularProgresoExpediente($repo))->recalcularTodos();
        }

        $totalCambiados += $cambiados;
        printf("%-40s %4d expedientes, %4d %s\n", (string) $t['razon_social'], count($guardados), $cambiados, $dryRun ? 'por corregir' : 'corregidos');
    }

    echo str_repeat('-', 78) . "\n";
    echo "Total: {$totalCambiados} " . ($dryRun ? 'por corregir' : 'corregidos') . "\n";
    exit(0);
} catch (\Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}

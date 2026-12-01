<?php
/**
 * Comprueba que el Informe general funciona contra la base de ESTE municipio (2026-11-30).
 *
 * Cada municipio tiene su propia base y no todas tienen exactamente las mismas columnas. Este script pide
 * cada columna, cada agrupación y cada informe frecuente del catálogo y dice cuál falla, para saberlo antes
 * de que lo encuentre un funcionario.
 *
 * SOLO LEE: no escribe nada en la base. Solo por línea de comandos:
 *     php scripts/comprobar_informe_general.php
 * En Plesk: Tareas programadas > Ejecutar un script PHP > "Ejecutar ahora" (sin guardar la tarea).
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
@ini_set('display_errors', '1');
error_reporting(E_ALL);

$raiz = dirname(__DIR__);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Informes\Catalogo;
use App\Support\Informes\Constructor;

$fallas = 0;
$bien = 0;
$probar = function ($nombre, array $config) use (&$fallas, &$bien) {
    try {
        $i = new Constructor($config);
        $i->pagina(1, 25);
        $i->totales();
        $bien++;
    } catch (\Throwable $e) {
        $fallas++;
        echo 'FALLA ', $nombre, ': ', mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 220), "\n";
    }
};

try {
    $cat = Catalogo::paraPantalla();
} catch (\Throwable $e) {
    echo 'FALLA al leer el catalogo: ', mb_substr($e->getMessage(), 0, 300), "\n";
    exit(1);
}

echo 'PHP ', PHP_VERSION, "\n";
foreach ($cat['fuentes'] as $f) {
    echo $f['c'], ': ', count($f['columnas']), ' columnas, ', count($f['filtros']), " filtros\n";
    // Cada columna sola: si una falla, se sabe cuál. El filtro de código acota la consulta.
    foreach ($f['columnas'] as $c) {
        $probar("columna {$f['c']}.{$c['c']}", ['fuente' => $f['c'], 'columnas' => [$c['c']], 'filtros' => [['c' => 'codigo_predio', 'v' => '01']]]);
        if ($c['agrupa']) {
            $probar("agrupar {$f['c']} por {$c['c']}", ['fuente' => $f['c'], 'agrupar' => $c['c'], 'columnas' => [], 'filtros' => [['c' => 'codigo_predio', 'v' => '01']]]);
        }
    }
    // Cada filtro, con un valor de su tipo.
    foreach ($f['filtros'] as $fil) {
        $v = null;
        switch ($fil['tipo']) {
            case 'texto':  $v = '01'; break;
            case 'lista':  $v = $fil['opciones'] ? [$fil['opciones'][0][0]] : null; break;
            case 'sino':   $v = true; break;
            case 'fecha':  $v = [date('Y') . '-01-01', date('Y') . '-01-31']; break;
            default:       $v = [1, 2000000000];
        }
        if ($v === null) { echo "aviso: el filtro {$f['c']}.{$fil['c']} no tiene opciones en esta base\n"; continue; }
        $primera = $f['columnas'][0]['c'];
        $probar("filtro {$f['c']}.{$fil['c']}", ['fuente' => $f['c'], 'columnas' => [$primera], 'filtros' => [['c' => $fil['c'], 'v' => $v]]]);
    }
    foreach ($f['plantillas'] as $p) {
        $t = microtime(true);
        try {
            $i = new Constructor($p['config']);
            $n = $i->contar();
            $i->pagina(1, 25);
            $i->totales();
            $bien++;
            echo '  ', $p['t'], ': ', $n, ' filas, ', round(microtime(true) - $t, 1), " s\n";
        } catch (\Throwable $e) {
            $fallas++;
            echo 'FALLA frecuente ', $p['t'], ': ', mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 220), "\n";
        }
    }
}
echo $fallas === 0 ? "TODO BIEN: $bien comprobaciones.\n" : "$fallas FALLAS de " . ($bien + $fallas) . ".\n";
// Siempre termina con 0: Plesk no muestra la salida de una tarea que termina con error.
exit(0);

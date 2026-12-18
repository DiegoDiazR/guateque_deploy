<?php
/**
 * Corre en la base de ESTE municipio los scripts de database/sql_manual/ de Roles y del archivo del IGAC (2026-12-07).
 *
 * Sin argumentos SOLO LEE: dice en qué esquema están las tablas y qué falta. Con --aplicar corre los dos scripts
 * (se pueden correr varias veces: no repiten nada) dentro de una transacción y vuelve a revisar.
 *     php scripts/aplicar_sql_manual.php            (revisar)
 *     php scripts/aplicar_sql_manual.php --aplicar  (aplicar)
 * En Plesk: Tareas programadas > Ejecutar un script PHP > "Ejecutar ahora" (sin guardar la tarea).
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
@ini_set('display_errors', '1');
error_reporting(E_ALL);

$raiz = dirname(__DIR__);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

// --solo-igac: solo las tablas del archivo del IGAC (para un municipio que aún no tiene la pantalla de Roles: sin
// esto le aparecería en el menú una opción Roles que no abre). El .sql se busca en database/sql_manual/ y, si no
// está, junto a este script.
$soloIgac = in_array('--solo-igac', $argv, true);
$archivos = $soloIgac ? ['2026_12_07_igac_resoluciones.sql'] : ['2026_12_07_roles_permisos.sql', '2026_12_07_igac_resoluciones.sql'];
$aplicar = in_array('--aplicar', $argv, true);

$revisar = function () use ($soloIgac) {
    $f = DB::selectOne("SELECT DB_NAME() AS base, SCHEMA_NAME() AS esquema,
        OBJECT_SCHEMA_NAME(OBJECT_ID('predios')) AS predios, OBJECT_SCHEMA_NAME(OBJECT_ID('opciones')) AS opciones,
        OBJECT_SCHEMA_NAME(OBJECT_ID('tipos_usuarios')) AS tipos_usuarios");
    echo 'Base ', $f->base, ', esquema del usuario ', $f->esquema, '; predios en ', $f->predios ?: '(no hay)',
        ', opciones en ', $f->opciones ?: '(no hay)', ', tipos_usuarios en ', $f->tipos_usuarios ?: '(no hay)', "\n";
    $faltan = 0;
    if ($soloIgac) {
        foreach (['igac_cargues', 'igac_registro1', 'igac_registro2', 'igac_registro3', 'igac_resoluciones', 'igac_bitacora'] as $t) {
            $e = DB::selectOne("SELECT OBJECT_SCHEMA_NAME(OBJECT_ID(?)) AS e", [$t])->e;
            echo '  ', $t, ': ', $e ? 'existe (' . $e . ')' : 'FALTA', "\n";
            $faltan += $e ? 0 : 1;
        }
        return $faltan;
    }
    foreach (['permisos_tipos_usuarios', 'igac_cargues', 'igac_registro1', 'igac_registro2', 'igac_registro3', 'igac_resoluciones', 'igac_bitacora'] as $t) {
        $e = DB::selectOne("SELECT OBJECT_SCHEMA_NAME(OBJECT_ID(?)) AS e", [$t])->e;
        echo '  ', $t, ': ', $e ? 'existe (' . $e . ')' : 'FALTA', "\n";
        $faltan += $e ? 0 : 1;
    }
    $op = DB::table('opciones')->where('url', 'registro_roles')->first();
    echo '  opcion Roles: ', $op ? 'existe (id ' . $op->id . ')' : 'FALTA', "\n";
    if ($op) {
        $tiene = DB::table('opciones_tipos_usuarios')->where('id_opcion', $op->id)->where('id_tipo_usuario', 1)->exists();
        echo '  Roles en el menu del Administrador: ', $tiene ? 'si' : 'NO', "\n";
        $faltan += $tiene ? 0 : 1;
    } else {
        $faltan++;
    }
    if (DB::selectOne("SELECT OBJECT_ID('permisos_tipos_usuarios') AS i")->i) {
        foreach (DB::table('permisos_tipos_usuarios')->selectRaw('id_tipo_usuario, COUNT(*) AS n')->groupBy('id_tipo_usuario')->get() as $r) {
            echo '  permisos del tipo ', $r->id_tipo_usuario, ': ', $r->n, "\n";
        }
    }
    return $faltan;
};

try {
    $faltan = $revisar();
    if (!$aplicar) {
        echo $faltan ? "Faltan cosas: correr con --aplicar\n" : "Todo listo\n";
        exit(0);
    }
    DB::transaction(function () use ($archivos, $raiz) {
        foreach ($archivos as $a) {
            $ruta = $raiz . '/database/sql_manual/' . $a;
            if (!is_file($ruta)) {
                $ruta = __DIR__ . '/' . $a;
            }
            if (!is_file($ruta)) {
                throw new RuntimeException('No se encuentra ' . $a);
            }
            $sql = file_get_contents($ruta);
            DB::unprepared($sql);
            echo 'Aplicado ', $a, "\n";
        }
    });
    echo "Despues de aplicar:\n";
    $faltan = $revisar();
    echo $faltan ? "QUEDAN COSAS SIN APLICAR\n" : "Todo listo\n";
    exit($faltan ? 1 : 0);
} catch (\Throwable $e) {
    echo 'FALLA: ', mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 400), "\n";
    exit(1);
}

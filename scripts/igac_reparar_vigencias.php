<?php
/**
 * Reparación del 2026-12-17: predios nuevos de resoluciones del IGAC aplicadas antes de este arreglo (desenglobes) cuyo
 * predio de origen pagó el año en curso pero que quedaron debiéndolo. La deuda la decide la vigencia en predios_pagos,
 * no el campo "Último año pagado": al consultar el predio nuevo el sistema calculaba el año y lo dejaba pendiente.
 *
 * Deja ese año pagado en $0, sin banco ni factura: crea la vigencia o, si existe la pendiente que dejó el cálculo (sin
 * factura impresa ni ningún movimiento), la reemplaza. Anota en la resolución qué hizo, para que Deshacer lo tenga en
 * cuenta. No toca un año pagado con plata, una vigencia con factura generada, abonos, pagos, exención, acuerdo, notas,
 * ni un origen que lo saldó por exención o acuerdo: lo lista para revisarlo a mano. No imprime nombres ni documentos.
 *
 * Solo por línea de comandos.
 *     (sin argumentos)          SOLO MUESTRA lo que haría.
 *     --desde=400               la página siguiente (Plesk corta la salida larga). Solo sin --aplicar.
 *     --simular                 hace todo dentro de una transacción y la deshace: prueba la escritura sin dejar nada.
 *     --aplicar --esperado=N    escribe (todo o nada); si los predios por reparar no son N, no escribe nada.
 *     --solo=ID,ID              limita --simular/--aplicar a esos predios (id de predio, como salen en la revisión).
 * En Plesk: Tareas programadas > Ejecutar un script PHP (7.4) > "Ejecutar ahora", sin guardar la tarea.
 * Va DESPUÉS de publicar el código del 2026-12-17 (usa ResolucionesIgac::repararVigencias).
 */

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
@ini_set('display_errors', '1');
error_reporting(E_ALL);

$raiz = dirname(__DIR__);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Igac\ResolucionesIgac;
use Illuminate\Support\Facades\DB;

$opc = getopt('', ['aplicar', 'simular', 'desde::', 'esperado::', 'solo::']);
$anio = (int) date('Y');
$escribe = isset($opc['aplicar']) || isset($opc['simular']);
$solo = isset($opc['solo']) ? array_values(array_filter(array_map('intval', explode(',', (string) $opc['solo'])))) : null;
$esperado = isset($opc['esperado']) && $opc['esperado'] !== '' ? (int) $opc['esperado'] : null;
$PAGINA = 400;

// Sin la consulta SQL (puede traer datos de los predios) y sin tildes (Plesk corta por bytes).
$limpio = function ($t) {
    $t = preg_replace('/\s*\(SQL: .*$/s', '', (string) $t);
    return strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'ñ' => 'n', 'Ñ' => 'N', 'ü' => 'u', '²' => '2']);
};
$linea = function ($c) {
    return $c['id_predio'] . ' ' . $c['codigo'] . ' R' . substr((string) $c['resolucion'], 7, 6) . ' ' . strtoupper($c['accion']) . ': ' . $c['texto']
        . ($c['cubierta'] ? ' | origen ' . ResolucionesIgac::textoPagoOrigen($c['cubierta']) : '') . "\n";
};
$lista = function () use ($anio, $linea) {
    $l = ResolucionesIgac::reparacionPendiente($anio);
    foreach ($l as $c) {
        echo $linea($c);
    }
    $n = count(array_filter($l, function ($c) { return in_array($c['accion'], ['crear', 'reemplazar'], true); }));
    echo $l ? '' : "Ningun predio nuevo de resoluciones anteriores.\n";
    echo 'POR HACER ', $n, "\n";
};

ob_start();
$escrito = false;
try {
    if ($escribe && isset($opc['desde'])) {
        throw new RuntimeException('--desde va solo sin --aplicar ni --simular.');
    }
    if (isset($opc['aplicar']) && $esperado === null) {
        throw new RuntimeException('Con --aplicar diga cuantos predios espera reparar (--esperado=N), los que mostro la revision.');
    }
    $indice = DB::selectOne("select top 1 ic.index_id from sys.index_columns ic join sys.columns c on c.object_id = ic.object_id and c.column_id = ic.column_id
        where ic.object_id = object_id('predios_pagos') and ic.key_ordinal <= 2 and c.name in ('id_predio', 'ultimo_anio')
        group by ic.index_id having count(*) = 2");
    echo 'Indice predios_pagos (predio, anio): ', $indice ? 'si' : 'NO (correrlo en horas de poco uso)', "\n";
    if (isset($opc['simular'])) {
        DB::beginTransaction();
        try {
            $hechas = ResolucionesIgac::repararVigencias($anio, null, $solo, $esperado);
            echo 'SIMULACION ', $anio, ': ', count($hechas), " predio(s); asi quedarian:\n";
            foreach ($hechas as $c) {
                $f = DB::table('predios_pagos')->where('id', $c['hecho']['id_pago'])->first();
                echo $c['id_predio'], ' ', $c['codigo'], ' ', $c['hecho']['accion'], ' pagado=', $f->pagado, ' valor=', (float) $f->valor_pago, "\n";
            }
        } finally {
            DB::rollBack();
        }
        echo "DESHECHO: no quedo nada escrito.\n";
    } elseif (isset($opc['aplicar'])) {
        $hechas = ResolucionesIgac::repararVigencias($anio, null, $solo, $esperado);
        $escrito = true;
        echo 'APLICADO ', $anio, ': ', count($hechas), " predio(s)\n";
        foreach ($hechas as $c) {
            echo $c['id_predio'], ' ', $c['codigo'], ' ', $c['hecho']['accion'], ' id_pago=', $c['hecho']['id_pago'], "\n";
        }
        echo "QUEDAN\n";
        $lista();
    } else {
        echo 'SOLO REVISION ', $anio, " (escribe con --aplicar --esperado=N)\n";
        $lista();
    }
    echo "FIN\n";
} catch (Throwable $e) {
    echo $escrito ? 'ERROR despues de escribir (lo escrito queda): ' : 'ERROR (no se escribio nada): ', $e->getMessage(), "\n";
}

$salida = $limpio(ob_get_clean());
$desde = (int) ($opc['desde'] ?? 0);
echo '[', $desde, '-', min(strlen($salida), $desde + $PAGINA), ' de ', strlen($salida), "]\n", substr($salida, $desde, $PAGINA);

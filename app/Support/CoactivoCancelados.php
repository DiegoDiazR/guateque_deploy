<?php

namespace App\Support;

use App\Support\Igac\ResolucionesIgac;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Años en cobro coactivo que se quedaron debiendo en un predio cancelado (Juan, 2026-12-23: "se facturan en el sistema,
 * pero solo por el administrador").
 *
 * Aquí solo se lee y se decide qué se puede facturar. La factura la hace PrediosController::facturaPredioCancelado, la
 * misma de siempre. El pago entra como cualquier otro: por el número de la factura.
 */
class CoactivoCancelados
{
    const TOPE = 100;

    public static function hayEtapa()
    {
        return Schema::hasColumn('predios_pagos', 'estado_moroso');
    }

    /**
     * Predios cancelados que deben años en cobro coactivo, para buscarlos por código, matrícula, dirección o propietario.
     * Devuelve ['predios' => [...hasta TOPE], 'mas' => si hay más].
     */
    public static function lista($texto = '')
    {
        if (!self::hayEtapa()) {
            return ['predios' => collect(), 'mas' => false];
        }
        $texto = trim((string) $texto);
        $como = '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $texto) . '%';
        $codigo = preg_match('/^[\d\s\-]+$/', $texto) ? '%' . preg_replace('/\D/', '', $texto) . '%' : $como;
        $predios = DB::table('predios as p')->join('predios_pagos as g', 'g.id_predio', '=', 'p.id')
            ->where('p.estado', 0)->where('g.pagado', 0)->where('g.estado_moroso', ResolucionesIgac::ETAPA_COACTIVO)
            ->whereRaw('ISNULL(g.anulada, 0) = 0 AND ISNULL(g.prescrito, 0) = 0')
            ->when($texto !== '', function ($q) use ($como, $codigo) {
                $q->where(function ($w) use ($como, $codigo) {
                    $w->where('p.codigo_predio', 'like', $codigo)->orWhere('p.codigo_predio_anterior', 'like', $codigo)->orWhere('p.direccion', 'like', $como)
                        ->orWhereExists(function ($e) use ($como) {
                            $e->select(DB::raw(1))->from('predios_datos as d')->whereColumn('d.id_predio', 'p.id')->where('d.matricula_inmobiliaria', 'like', $como);
                        })
                        ->orWhereExists(function ($e) use ($como) {
                            $e->select(DB::raw(1))->from('predios_propietarios as pp')->join('propietarios as t', 't.id', '=', 'pp.id_propietario')
                                ->whereColumn('pp.id_predio', 'p.id')->where(function ($o) use ($como) {
                                    $o->where('t.nombre', 'like', $como)->orWhere('t.identificacion', 'like', $como);
                                });
                        });
                });
            })
            ->groupBy('p.id', 'p.codigo_predio', 'p.direccion')->orderBy('p.codigo_predio')->limit(self::TOPE + 1)
            ->get([DB::raw('p.id, p.codigo_predio, p.direccion, COUNT(*) AS cuantos, MIN(g.ultimo_anio) AS desde, MAX(g.ultimo_anio) AS hasta, SUM(ISNULL(g.total_calculo, 0)) AS valor')]);
        $mas = $predios->count() > self::TOPE;
        $predios = $predios->take(self::TOPE);
        $duenos = $predios->isEmpty() ? collect() : DB::table('predios_propietarios as pp')->join('propietarios as t', 't.id', '=', 'pp.id_propietario')
            ->whereIn('pp.id_predio', $predios->pluck('id')->all())->where('pp.jerarquia', '001')->pluck('t.nombre', 'pp.id_predio');
        foreach ($predios as $p) {
            $p->codigo_predio = trim((string) $p->codigo_predio);
            $p->direccion = trim((string) $p->direccion);
            $p->propietario = trim((string) ($duenos[$p->id] ?? ''));
        }
        return ['predios' => $predios, 'mas' => $mas];
    }

    /**
     * Un predio cancelado y lo que debe, en bloques: los años de una factura que ya existe van juntos (con su número) y los
     * que no tienen factura, uno por uno. Cada bloque dice si se puede facturar y, si no, por qué. Null si no está cancelado.
     */
    public static function detalle($idPredio)
    {
        $p = DB::table('predios')->where('id', $idPredio)->where('estado', 0)->first(['id', 'codigo_predio', 'codigo_predio_anterior', 'direccion', 'avaluo', 'tarifa_actual', 'ultimo_anio_pago']);
        if (!$p) {
            return null;
        }
        $grupos = [];
        foreach (ResolucionesIgac::vigenciasPendientes($p->id)['filas'] as $f) {
            $grupos[$f['factura'] !== '' ? 'f' . $f['factura'] : 'a' . $f['anio']][] = $f;
        }
        $bloques = [];
        foreach ($grupos as $filas) {
            $coactivo = in_array(true, array_column($filas, 'coactivo'), true);
            $motivo = !$coactivo ? 'No está en cobro coactivo'
                : (in_array(true, array_column($filas, 'acuerdo'), true) ? 'Está en un acuerdo de pago' : null);
            $bloques[] = ['factura' => $filas[0]['factura'], 'anios' => array_column($filas, 'anio'), 'filas' => $filas, 'motivo' => $motivo];
        }
        return [
            'predio' => $p,
            'matricula' => trim((string) DB::table('predios_datos')->where('id_predio', $p->id)->orderByDesc('id')->value('matricula_inmobiliaria')),
            'propietarios' => DB::table('predios_propietarios as pp')->join('propietarios as t', 't.id', '=', 'pp.id_propietario')->where('pp.id_predio', $p->id)
                ->orderBy('pp.jerarquia')->get(['pp.id', 'pp.jerarquia', 't.nombre', 't.identificacion']),
            'bloques' => $bloques,
        ];
    }

    /**
     * Revisa los años escogidos y devuelve lo que necesita la factura: ['ids', 'ini', 'fin', 'numero_nuevo']. Se llama dentro
     * de la transacción que hace la factura; deja el predio bloqueado para que nadie lo reactive ni lo facture a la vez.
     */
    public static function validar($idPredio, array $anios)
    {
        DB::table('predios')->where('id', $idPredio)->lockForUpdate()->first(['id']);
        $d = self::detalle($idPredio);
        if (!$d) {
            throw new RuntimeException('Ese predio no está cancelado. Factúrelo desde la pantalla Predios.');
        }
        $anios = array_values(array_unique(array_map('intval', $anios)));
        sort($anios);
        if (!$anios) {
            throw new RuntimeException('Marque los años que va a facturar.');
        }
        $facturas = [];
        foreach ($anios as $a) {
            $suyos = array_values(array_filter($d['bloques'], function ($b) use ($a) { return in_array($a, $b['anios'], true); }));
            if (!$suyos) {
                throw new RuntimeException('El año ' . $a . ' ya no está pendiente en este predio. Vuelva a abrir la página.');
            }
            if (count($suyos) > 1 || count(array_keys($suyos[0]['anios'], $a, true)) > 1) {
                throw new RuntimeException('El año ' . $a . ' está repetido en este predio. Revíselo antes de facturar.');
            }
            if ($suyos[0]['motivo']) {
                throw new RuntimeException('El año ' . $a . ' no se puede facturar aquí: ' . mb_strtolower($suyos[0]['motivo']) . '.');
            }
            $facturas[$suyos[0]['factura']] = $suyos[0]['anios'];
        }
        if (count($facturas) > 1) {
            throw new RuntimeException('Los años escogidos son de facturas distintas. Genere una factura a la vez.');
        }
        $factura = (string) array_keys($facturas)[0];
        if ($factura !== '' && array_diff($facturas[$factura], $anios)) {
            throw new RuntimeException('La factura ' . $factura . ' cubre ' . self::texto($facturas[$factura]) . ': van todos juntos.');
        }
        if ($factura !== '' && DB::table('pagos')->where('numero_recibo', $factura)->exists()) {
            throw new RuntimeException('La factura ' . $factura . ' ya tiene un pago registrado. Revise ese pago antes de facturar estos años.');
        }
        $filas = DB::table('predios_pagos')->where('id_predio', $idPredio)->whereIn('ultimo_anio', $anios)->where('pagado', 0)
            ->whereRaw('ISNULL(anulada, 0) = 0 AND ISNULL(prescrito, 0) = 0')->get(['id', 'ultimo_anio', 'valor_pago', 'fecha_pago', 'id_banco']);
        if (count($filas) !== count($anios)) {
            throw new RuntimeException('Los años de este predio cambiaron. Vuelva a abrir la página.');
        }
        foreach ($filas as $f) { // con esos restos el cálculo no corre y la factura saldría con el valor viejo
            if ((float) $f->valor_pago != 0 || $f->fecha_pago !== null || $f->id_banco !== null) {
                throw new RuntimeException('El año ' . (int) $f->ultimo_anio . ' tiene datos de un pago que no quedó completo. Revíselo antes de facturar.');
            }
        }
        $ids = $filas->pluck('id')->map(function ($x) { return (int) $x; })->all();
        // El pago entra por el número y marca todo lo que lo tenga. Si esa factura también cubría años que ya no van
        // (prescritos o que pasaron al predio nuevo) o es de otro predio, estos salen con un número nuevo.
        $nuevo = $factura !== '' && DB::table('predios_pagos')->where('factura_pago', $factura)->whereNotIn('id', $ids)->exists();
        return ['ids' => $ids, 'ini' => $anios[0], 'fin' => end($anios), 'numero_nuevo' => $nuevo];
    }

    /**
     * El cálculo recorre todo el rango de años y también vuelve a liquidar los que están en medio y no van en la factura
     * (anulados, en acuerdo de pago o de otra factura). Los deja como estaban, quita los años que el cálculo haya creado y
     * devuelve lo que devolvió $hacer.
     */
    public static function sinTocarLosDemas($idPredio, array $ids, callable $hacer)
    {
        $leer = function () use ($idPredio, $ids) {
            return DB::table('predios_pagos')->where('id_predio', $idPredio)->whereNotIn('id', $ids)->get()->keyBy('id');
        };
        $antes = $leer();
        $resultado = $hacer();
        foreach ($leer() as $id => $fila) {
            if (!isset($antes[$id])) {
                DB::table('predios_pagos')->where('id', $id)->delete();
                continue;
            }
            // El cálculo no toca los datos del pago: si cambiaron, es un pago que entró en ese momento y se respeta.
            $cambios = array_filter((array) $antes[$id], function ($v, $c) use ($fila) {
                return $v !== $fila->$c && !in_array($c, ['pagado', 'valor_pago', 'fecha_pago', 'id_banco'], true);
            }, ARRAY_FILTER_USE_BOTH);
            if ($cambios) {
                DB::table('predios_pagos')->where('id', $id)->update($cambios);
            }
        }
        return $resultado;
    }

    /** Años en palabras: 2019 a 2021, 2023 y 2025. */
    public static function texto(array $anios)
    {
        $anios = array_map('intval', $anios);
        sort($anios);
        $tramos = [];
        foreach ($anios as $a) {
            $n = count($tramos) - 1;
            if ($n >= 0 && $tramos[$n][1] === $a - 1) {
                $tramos[$n][1] = $a;
            } else {
                $tramos[] = [$a, $a];
            }
        }
        $partes = [];
        foreach ($tramos as $t) {
            if ($t[1] - $t[0] > 1) {
                $partes[] = $t[0] . ' a ' . $t[1];
            } else {
                foreach (range($t[0], $t[1]) as $a) {
                    $partes[] = (string) $a;
                }
            }
        }
        $ultimo = array_pop($partes);
        return $partes ? implode(', ', $partes) . ' y ' . $ultimo : $ultimo;
    }
}

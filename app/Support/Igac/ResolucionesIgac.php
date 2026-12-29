<?php

namespace App\Support\Igac;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Cargue y aplicación de las resoluciones del IGAC sobre la tabla predios (2026-12-07).
 *
 * Por cada resolución y cada predio el archivo trae registros C (cancela: cómo estaba) e I (inscribe: cómo queda):
 *  - C e I  -> cambio: se actualizan propietarios, dirección, destino, áreas y código anterior del predio.
 *  - solo I -> predio nuevo: se crea (la tarifa la pone quien aplica; las vigencias que debe el predio que se cancela
 *    se escogen una por una y se liquidan en el nuevo con SU avalúo de cada año).
 *  - solo C -> el predio se cancela (estado 0, como Anular predio).
 *
 * Avalúos: los registros 3 traen el de cada vigencia fiscal y el registro I el de la siguiente. El predio queda con el
 * de la vigencia en curso (Secretaría de Hacienda, 2026-12-22). Ojo: SP_CALCULO_PREDIAL vuelve a liquidar el año en
 * curso, si no está pagado, con el avalúo que tenga el predio (aunque ya tenga factura); los años anteriores no cambian.
 *
 * Cada aplicación guarda lo que había antes (columna cambios) para poder deshacerla.
 */
class ResolucionesIgac
{
    const TAMANO_LOTE = 40;

    /** predios_pagos.estado_moroso, la etapa en Gestión Predial: 1 investigación ... 5 mandamiento de pago, 6 auto de archivo. */
    const ETAPA_COACTIVO = 5;

    /** Columnas de predios que una resolución puede cambiar en un predio que ya existe. */
    const CAMPOS_CAMBIO = ['codigo_predio', 'codigo_predio_anterior', 'zona', 'sector', 'comuna', 'barrio', 'manzana',
                           'terreno', 'condicion', 'edificio_torre', 'piso', 'propiedad', 'direccion', 'destino_economico',
                           'area_metros', 'area_hectareas', 'area_construida', 'tipo_documentoigac', 'estado'];

    const NOMBRES_CAMPOS = [
        'codigo_predio' => 'Código predial', 'codigo_predio_anterior' => 'Código anterior', 'direccion' => 'Dirección',
        'destino_economico' => 'Destino económico', 'area_metros' => 'Área terreno (m²)', 'area_hectareas' => 'Área terreno (ha)',
        'area_construida' => 'Área construida', 'tipo_documentoigac' => 'Tipo de documento IGAC', 'estado' => 'Estado',
        'zona' => 'Zona', 'sector' => 'Sector', 'comuna' => 'Comuna', 'barrio' => 'Barrio', 'manzana' => 'Manzana',
        'terreno' => 'Terreno', 'condicion' => 'Condición', 'edificio_torre' => 'Edificio', 'piso' => 'Piso', 'propiedad' => 'Unidad',
        'avaluo' => 'Avalúo', 'tarifa_actual' => 'Tarifa', 'ultimo_anio_pago' => 'Último año pagado', 'id_zona' => 'Zona (rural/urbano)',
    ];

    public static function instalado()
    {
        return Schema::hasTable('igac_cargues') && Schema::hasTable('igac_resoluciones');
    }

    /* ======================================================================== cargue */

    public static function iniciar($archivo, $idUsuario)
    {
        return DB::table('igac_cargues')->insertGetId([
            'archivo' => mb_substr((string) $archivo, 0, 255), 'estado' => 'cargando', 'id_usuario' => $idUsuario,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Guarda un bloque de líneas (ya en UTF-8). $desde = número de la primera línea del bloque en el archivo. */
    public static function agregarLineas($idCargue, array $lineas, $desde)
    {
        $cargue = DB::table('igac_cargues')->where('id', $idCargue)->first();
        if (!$cargue || $cargue->estado !== 'cargando') {
            throw new RuntimeException('El cargue no existe o ya se cerró.');
        }
        $filas = [1 => [], 2 => [], 3 => []];
        $malas = 0;
        $municipio = null;
        foreach (array_values($lineas) as $i => $linea) {
            $r = LectorTxt::leer(LectorTxt::aUtf8((string) $linea), (int) $desde + $i);
            if ($r === null) {
                if (trim((string) $linea) !== '') {
                    $malas++;
                }
                continue;
            }
            $municipio = $municipio ?: $r['departamento'] . $r['municipio'];
            $comun = ['id_cargue' => $idCargue, 'linea' => $r['linea']];
            foreach (['resolucion', 'radicacion', 'tipo_tramite', 'clase_mutacion', 'numero_predial', 'cancela_inscribe', 'orden', 'total'] as $c) {
                $comun[$c] = $r[$c];
            }
            if ($r['tipo'] === 1) {
                $filas[1][] = $comun + array_intersect_key($r, array_flip(['nombre', 'estado_civil', 'tipo_documento', 'documento',
                    'direccion', 'comuna', 'destino', 'area_terreno', 'area_construida', 'avaluo', 'vigencia', 'predial_anterior', 'nupre']));
            } elseif ($r['tipo'] === 2) {
                $f = $comun + array_intersect_key($r, array_flip(['matricula', 'zona_fisica1', 'zona_economica1', 'area1',
                    'zona_fisica2', 'zona_economica2', 'area2', 'predial_anterior']));
                $f['construcciones'] = json_encode($r['construcciones'], JSON_UNESCAPED_UNICODE);
                $filas[2][] = $f;
            } else {
                $filas[3][] = $comun + array_intersect_key($r, array_flip(['decretos', 'motivacion', 'avaluo', 'vigencia']));
            }
        }
        DB::transaction(function () use ($filas, $idCargue, $lineas, $malas, $municipio) {
            foreach ($filas as $tipo => $lista) {
                foreach (array_chunk($lista, self::TAMANO_LOTE) as $lote) {
                    DB::table('igac_registro' . $tipo)->insert($lote);
                }
            }
            DB::table('igac_cargues')->where('id', $idCargue)->update([
                'lineas' => DB::raw('lineas + ' . count($lineas)),
                'lineas_malas' => DB::raw('lineas_malas + ' . (int) $malas),
                'municipio' => DB::raw("coalesce(municipio, " . DB::getPdo()->quote((string) $municipio) . ")"),
                'updated_at' => now(),
            ]);
        });
        return ['leidas' => count($filas[1]) + count($filas[2]) + count($filas[3]), 'malas' => $malas];
    }

    /** Arma una fila por resolución. Si una resolución ya estaba cargada (y no revertida) se marca como repetida. */
    public static function cerrar($idCargue)
    {
        DB::transaction(function () use ($idCargue) {
            // Bloquea el cargue: si se cierra dos veces a la vez (doble clic, dos pestañas), la segunda espera y no repite filas.
            $cargue = DB::table('igac_cargues')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idCargue)->first();
            if (!$cargue) {
                throw new RuntimeException('El cargue no existe.');
            }
            if ($cargue->estado !== 'cargando') {
                return;
            }
            $grupos = self::ordenar(DB::select("
                select resolucion, max(radicacion) radicacion, max(tipo_tramite) tipo_tramite, max(clase_mutacion) clase_mutacion,
                       count(distinct numero_predial) predios
                from (select resolucion, radicacion, tipo_tramite, clase_mutacion, numero_predial from igac_registro1 where id_cargue = ?
                      union all select resolucion, radicacion, tipo_tramite, clase_mutacion, numero_predial from igac_registro2 where id_cargue = ?
                      union all select resolucion, radicacion, tipo_tramite, clase_mutacion, numero_predial from igac_registro3 where id_cargue = ?) t
                group by resolucion", [$idCargue, $idCargue, $idCargue]));
            $prediosTotal = 0;
            foreach ($grupos as $g) {
                // Ya aplicada en otro cargue: esta copia queda como repetida (no se aplica dos veces).
                // Solo pendiente en otro cargue: el archivo nuevo la reemplaza (sirve para volver a cargar un archivo
                // que se leyó mal); la vieja queda como reemplazada y ya no se puede aplicar.
                // Bloquea primero las pendientes: si alguien está aplicando una en este momento, espera a que termine.
                $viejas = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('resolucion', $g->resolucion)
                    ->where('id_cargue', '<>', $idCargue)->where('estado', 'pendiente')->orderByDesc('id')->get();
                $yaEsta = DB::table('igac_resoluciones')->where('resolucion', $g->resolucion)
                    ->where('id_cargue', '<>', $idCargue)->where('estado', 'aplicada')->exists();
                $heredado = [];
                if (!$yaEsta) {
                    // El PDF ya subido (con su fecha y asunto) pasa al archivo nuevo: no hay que volver a subirlo.
                    foreach ($viejas as $v) {
                        $origen = $v->pdf ? self::carpetaPdf($v->id_cargue) . '/' . basename($v->pdf) : null;
                        if ($origen && is_file($origen)) {
                            $carpeta = self::carpetaPdf($idCargue);
                            if (!is_dir($carpeta)) {
                                mkdir($carpeta, 0775, true);
                            }
                            if (copy($origen, $carpeta . '/' . basename($v->pdf))) {
                                $heredado = ['pdf' => basename($v->pdf), 'fecha' => $v->fecha, 'asunto' => $v->asunto];
                                break;
                            }
                        }
                    }
                    // Sin PDF también pasan la fecha y el asunto que alguien haya escrito.
                    if (!$heredado && $viejas->isNotEmpty()) {
                        $heredado = ['fecha' => $viejas[0]->fecha, 'asunto' => $viejas[0]->asunto];
                    }
                    if ($viejas->isNotEmpty()) {
                        DB::table('igac_resoluciones')->whereIn('id', $viejas->pluck('id')->all())->where('estado', 'pendiente')
                            ->update(['estado' => 'reemplazada', 'updated_at' => now()]);
                    }
                }
                DB::table('igac_resoluciones')->insert([
                    'id_cargue' => $idCargue, 'resolucion' => $g->resolucion, 'radicacion' => $g->radicacion,
                    'tipo_tramite' => $g->tipo_tramite, 'clase_mutacion' => $g->clase_mutacion, 'predios' => $g->predios,
                    'estado' => $yaEsta ? 'repetida' : 'pendiente', 'created_at' => now(), 'updated_at' => now(),
                ] + $heredado);
                $prediosTotal += $g->predios;
            }
            DB::table('igac_cargues')->where('id', $idCargue)->update([
                'resoluciones' => count($grupos), 'predios' => $prediosTotal, 'estado' => 'listo', 'updated_at' => now(),
            ]);
        });
        return DB::table('igac_cargues')->where('id', $idCargue)->first();
    }

    /**
     * Clave para ordenar resoluciones en el orden en que se expidieron: 15-516-000642-2026 -> "2026-000642".
     * El texto tal cual ordena mal cuando el archivo trae dos años (000010-2027 quedaría antes que 000700-2026).
     */
    public static function claveOrden($resolucion)
    {
        if (preg_match('/^(\d{2})-(\d{3})-(\d+)-(\d{4})$/', trim((string) $resolucion), $m)) {
            return $m[4] . '-' . str_pad($m[3], 10, '0', STR_PAD_LEFT);
        }
        return '9999-' . trim((string) $resolucion);
    }

    /** Ordena filas (objetos o arreglos con 'resolucion') por claveOrden. */
    public static function ordenar($filas)
    {
        $lista = $filas instanceof \Illuminate\Support\Collection ? $filas->all() : (array) $filas;
        usort($lista, function ($a, $b) {
            $ra = is_array($a) ? $a['resolucion'] : $a->resolucion;
            $rb = is_array($b) ? $b['resolucion'] : $b->resolucion;
            return strcmp(self::claveOrden($ra), self::claveOrden($rb));
        });
        return $lista;
    }

    public static function carpetaPdf($idCargue)
    {
        return storage_path('app/igac/' . (int) $idCargue);
    }

    /**
     * Guarda el PDF de una resolución (el nombre trae el número: 15-516-000642-2026.pdf) y toma la fecha. Sin cargue lo
     * pone en la que está por revisar y, si no hay, en la aplicada.
     */
    public static function guardarPdf($idCargue, $nombre, $contenido)
    {
        if (!preg_match('/(\d{2}-\d{3}-\d{6}-\d{4})\.pdf$/i', (string) $nombre, $m)) {
            return ['ok' => false, 'mensaje' => 'El nombre no trae el número de la resolución: ' . $nombre];
        }
        if (substr((string) $contenido, 0, 5) !== '%PDF-') {
            return ['ok' => false, 'mensaje' => 'No es un PDF: ' . $nombre];
        }
        $numero = $m[1];
        $res = DB::table('igac_resoluciones')->where('resolucion', $numero)->when($idCargue, function ($q) use ($idCargue) {
            $q->where('id_cargue', $idCargue);
        }, function ($q) {
            $q->whereIn('estado', ['pendiente', 'aplicada'])->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 ELSE 1 END")->orderByDesc('id');
        })->first();
        if (!$res) {
            return ['ok' => false, 'mensaje' => 'La resolución ' . $numero . ' no está ' . ($idCargue ? 'en el archivo cargado.' : 'cargada.')];
        }
        // La copia de una ya aplicada no se lista: si a la aplicada le falta el PDF, es para ella.
        if ($res->estado === 'repetida') {
            $res = DB::table('igac_resoluciones')->where('resolucion', $numero)->where('estado', 'aplicada')->whereNull('pdf')->orderByDesc('id')->first() ?: $res;
        }
        $idCargue = $res->id_cargue;
        if ($res->estado !== 'aplicada' && DB::table('igac_cargues')->where('id', $idCargue)->value('estado') === 'eliminado') {
            return ['ok' => false, 'mensaje' => 'El archivo de la resolución ' . $numero . ' se eliminó.'];
        }
        $carpeta = self::carpetaPdf($idCargue);
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0775, true);
        }
        file_put_contents($carpeta . '/' . $numero . '.pdf', $contenido);
        $datos = LectorTxt::fechaDelPdf($contenido);
        $cambios = ['pdf' => $numero . '.pdf', 'updated_at' => now()];
        // Lo que alguien ya escribió a mano (asunto y fecha) no lo pisa el PDF.
        $copias = DB::table('igac_resoluciones')->where('resolucion', $numero)->where('estado', 'reemplazada')->pluck('id')->push($res->id)->all();
        $aMano = Schema::hasTable('igac_bitacora') && DB::table('igac_bitacora')->whereIn('id_resolucion_igac', $copias)->whereIn('accion', ['datos', 'asunto'])->exists();
        if ($datos['fecha'] && $res->estado !== 'aplicada' && (!$aMano || !$res->fecha)) {
            $cambios['fecha'] = $datos['fecha'];
        }
        if ($datos['asunto'] && (!$aMano || trim((string) $res->asunto) === '')) {
            $cambios['asunto'] = $datos['asunto'];
        }
        DB::table('igac_resoluciones')->where('id', $res->id)->update($cambios);
        return ['ok' => true, 'resolucion' => $numero, 'fecha' => $datos['fecha']];
    }

    /* ======================================================================== plan */

    /** Parte el número predial de 25 dígitos en las columnas de predios. */
    public static function partesCodigo($numero)
    {
        $n = str_pad(preg_replace('/\D/', '', (string) $numero), 25, '0', STR_PAD_LEFT);
        return [
            'zona' => substr($n, 0, 2), 'sector' => substr($n, 2, 2), 'comuna' => substr($n, 4, 2), 'barrio' => substr($n, 6, 2),
            'manzana' => substr($n, 8, 4), 'terreno' => substr($n, 12, 4), 'condicion' => substr($n, 16, 1),
            'edificio_torre' => substr($n, 17, 2), 'piso' => substr($n, 19, 2), 'propiedad' => substr($n, 21, 4),
        ];
    }

    /** Área de terreno en m² del IGAC -> [m², ha] como las guarda predios (2 ha 3.429 m² = 23.429 m²). */
    public static function partirArea($m2)
    {
        $m2 = (float) $m2;
        $ha = floor($m2 / 10000);
        return [round($m2 - $ha * 10000, 2), $ha];
    }

    private static function buscarPredio($numero, $anterior)
    {
        $p = DB::table('predios')->where('codigo_predio', $numero)->orderByDesc('estado')->orderByDesc('id')->first();
        if ($p) {
            return [$p, 'código predial'];
        }
        if ($anterior !== null && trim($anterior) !== '' && trim($anterior, '0') !== '') {
            $p = DB::table('predios')->where(function ($q) use ($anterior) {
                $q->where('codigo_predio', $anterior)->orWhere('codigo_predio_anterior', $anterior);
            })->orderByDesc('estado')->orderByDesc('id')->first();
            if ($p) {
                return [$p, 'código anterior'];
            }
        }
        return [null, null];
    }

    private static function propietariosDe($idPredio)
    {
        return DB::table('predios_propietarios')
            ->join('propietarios', 'predios_propietarios.id_propietario', '=', 'propietarios.id')
            ->where('predios_propietarios.id_predio', $idPredio)
            ->orderBy('predios_propietarios.jerarquia')
            ->select('propietarios.id', 'propietarios.identificacion', 'propietarios.nombre', 'predios_propietarios.jerarquia')
            ->get()->map(function ($p) { $p->jerarquia = trim($p->jerarquia); return (array) $p; })->all();
    }

    /** Columnas de predios que son números; las demás (códigos, dirección) se comparan como texto: '0123' no es igual a '123'. */
    const NUMERICOS = ['area_metros', 'area_hectareas', 'area_construida', 'avaluo', 'tarifa_actual', 'ultimo_anio_pago', 'estado', 'id_zona'];

    public static function distinto($campo, $a, $b)
    {
        $a = is_string($a) ? trim($a) : $a;
        $b = is_string($b) ? trim($b) : $b;
        if (in_array($campo, self::NUMERICOS, true) && is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) > 0.0001;
        }
        return (string) $a !== (string) $b;
    }

    private static $columnas = null;

    /** Columnas que de verdad tiene la tabla predios en esta base (cambian de un municipio a otro). */
    public static function columnasPredios()
    {
        if (self::$columnas === null) {
            self::$columnas = array_map('strtolower', Schema::getColumnListing('predios'));
        }
        return self::$columnas;
    }

    public static function soloColumnasExistentes(array $fila)
    {
        $hay = self::columnasPredios();
        return array_filter($fila, function ($c) use ($hay) {
            return in_array(strtolower($c), $hay, true);
        }, ARRAY_FILTER_USE_KEY);
    }

    /** Vínculos predio-propietario tal como están, para comparar antes de deshacer. */
    private static function vinculos($idPredio)
    {
        return DB::table('predios_propietarios')->where('id_predio', $idPredio)
            ->orderBy('jerarquia')->orderBy('id_propietario')
            ->select('id_propietario', 'jerarquia')->get()
            ->map(function ($x) { return ['id_propietario' => (int) $x->id_propietario, 'jerarquia' => trim($x->jerarquia)]; })->all();
    }

    /** Nombre para comparar: mayúsculas, sin tildes, sin espacios dobles (el IGAC escribe MUNOZ y la base MUÑOZ o al revés). */
    public static function nombreComparable($nombre)
    {
        $n = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $nombre)));
        return strtr($n, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
    }

    /**
     * Qué haría la resolución, predio por predio, sin escribir nada.
     * Devuelve ['resolucion' => fila, 'predios' => [...], 'problemas' => [...], 'puede_aplicar' => bool, 'pide_datos' => bool].
     */
    public static function plan($idRes)
    {
        $res = DB::table('igac_resoluciones')->where('id', $idRes)->first();
        if (!$res) {
            throw new RuntimeException('La resolución no existe.');
        }
        $donde = function ($tabla) use ($res) {
            return DB::table($tabla)->where('id_cargue', $res->id_cargue)->where('resolucion', $res->resolucion)
                ->orderBy('numero_predial')->orderBy('cancela_inscribe')->orderBy('orden')->get();
        };
        $r1 = $donde('igac_registro1')->groupBy('numero_predial');
        $r2 = $donde('igac_registro2')->groupBy('numero_predial');
        $r3 = $donde('igac_registro3')->groupBy('numero_predial');
        $numeros = collect(array_keys($r1->all()))->merge(array_keys($r2->all()))->merge(array_keys($r3->all()))->unique()->sort()->values();

        $anioActual = self::anioEnCurso();
        $predios = [];
        $problemas = [];
        $pideDatos = false;
        foreach ($numeros as $numero) {
            $uno = collect($r1->get($numero, []));
            $c1 = $uno->where('cancela_inscribe', 'C')->values();
            $i1 = $uno->where('cancela_inscribe', 'I')->values();
            $tres = collect($r3->get($numero, []));
            $dos = collect($r2->get($numero, []));
            // La acción la dice el registro 1 (propietarios y datos del predio). Si el predio solo aparece en los
            // registros 2 o 3 (matrícula, avalúos), la resolución no le cambia nada en predios: es informativo.
            $hayC = $c1->count() > 0;
            $hayI = $i1->count() > 0;
            $accion = $hayC && $hayI ? 'cambio' : ($hayI ? 'nuevo' : ($hayC ? 'cancela' : 'informativo'));
            $base = $i1->first() ?: $c1->first();
            $anterior = $base ? $base->predial_anterior : null;
            list($actual, $comoSeHallo) = self::buscarPredio($numero, $anterior);

            // Avalúos que trae el archivo: los de los registros 3 (por vigencia) y el del registro I.
            $avaluos = [];
            foreach ($tres as $t) {
                if ($t->vigencia) {
                    $avaluos[substr($t->vigencia, 0, 4)] = ['avaluo' => (float) $t->avaluo, 'texto' => $t->decretos];
                }
            }
            if ($i1->first() && $i1->first()->vigencia) {
                $avaluos[substr($i1->first()->vigencia, 0, 4)] = ['avaluo' => (float) $i1->first()->avaluo, 'texto' => 'Registro de inscripción'];
            }
            ksort($avaluos);

            $p = [
                'numero_predial' => $numero, 'accion' => $accion, 'predial_anterior' => $anterior,
                'id_predio' => $actual ? (int) $actual->id : null, 'hallado_por' => $comoSeHallo,
                'antes' => [], 'despues' => [], 'propietarios_antes' => [], 'propietarios_despues' => [],
                'avaluo_actual' => $actual ? (float) $actual->avaluo : null, 'avaluos_igac' => $avaluos,
                'matricula' => optional($dos->where('cancela_inscribe', 'I')->first() ?: $dos->first())->matricula,
                'avisos' => [], 'nota_avaluo' => null,
            ];

            if ($actual) {
                $p['propietarios_antes'] = self::propietariosDe($actual->id);
                foreach (array_merge(self::CAMPOS_CAMBIO, ['avaluo', 'tarifa_actual', 'ultimo_anio_pago']) as $c) {
                    $p['antes'][$c] = is_string($actual->$c) ? trim($actual->$c) : $actual->$c;
                }
            }
            foreach ($i1 as $r) {
                $p['propietarios_despues'][] = ['identificacion' => $r->documento, 'nombre' => $r->nombre,
                    'tipo_documento' => $r->tipo_documento, 'jerarquia' => sprintf('%03d', (int) $r->orden)];
            }

            if ($accion === 'informativo') {
                // Nada que escribir en predios.
            } elseif ($accion === 'cancela') {
                // Para ver qué predio se cancela, con lo que debe (2026-12-21): al aplicar se escoge qué vigencias pasan a los nuevos.
                $p['ficha'] = $actual ? self::fichaCancelado($actual->id, $p['antes'], $p['propietarios_antes']) : null;
                if (!$actual) {
                    $p['avisos'][] = 'El predio a cancelar no está en la base: no hay nada que cambiar.';
                } elseif ((int) $actual->estado === 0) {
                    $p['avisos'][] = 'El predio ya estaba anulado.';
                } else {
                    $p['despues'] = ['estado' => 0];
                }
            } else {
                $i = $i1->first();
                list($m2, $ha) = self::partirArea($i->area_terreno);
                $nuevos = [
                    'direccion' => $i->direccion, 'destino_economico' => $i->destino ?: null,
                    'area_metros' => $m2, 'area_hectareas' => $ha, 'area_construida' => (float) $i->area_construida,
                    'tipo_documentoigac' => $i->tipo_documento ?: null,
                ];
                if ($i->predial_anterior !== null && trim($i->predial_anterior, '0 ') !== '') {
                    $nuevos['codigo_predio_anterior'] = $i->predial_anterior;
                }
                if (!$actual && $accion === 'cambio') {
                    // El archivo lo cambia, pero aquí no existe: no se inventa; se avisa y la resolución no se aplica.
                    $problemas[] = 'El predio ' . $numero . ' no está en la base (se buscó por código predial y código anterior). Créelo o revíselo antes de aplicar.';
                    $p['no_hallado'] = true;
                    $p['despues'] = ['codigo_predio' => $numero] + $nuevos;
                } elseif (!$actual) {
                    $avaluoNuevo = isset($avaluos[(string) $anioActual]) ? $avaluos[(string) $anioActual]['avaluo'] : (float) $i->avaluo;
                    $p['despues'] = ['codigo_predio' => $numero] + self::partesCodigo($numero) + $nuevos + [
                        'avaluo' => $avaluoNuevo, 'id_zona' => substr($numero, 0, 2) === '00' ? 1 : 2, 'estado' => 1,
                    ];
                    $pideDatos = true;
                } else {
                    if ($accion === 'nuevo') {
                        $p['accion'] = 'cambio';
                        $p['avisos'][] = 'El archivo lo inscribe como nuevo, pero ya existe en la base: se actualiza.';
                    }
                    if (trim($actual->codigo_predio) !== $numero) {
                        $nuevos = ['codigo_predio' => $numero] + self::partesCodigo($numero) + $nuevos;
                        if (strlen(trim($actual->codigo_predio)) === 15) {
                            $nuevos['codigo_predio_anterior'] = trim($actual->codigo_predio);
                        }
                        if (strlen(trim($actual->codigo_predio)) === 25) {
                            $p['avisos'][] = 'El código predial cambia de ' . trim($actual->codigo_predio) . ' a ' . $numero . '.';
                        }
                    }
                    if ((int) $actual->estado === 0) {
                        $nuevos['estado'] = 1;
                        $p['avisos'][] = 'El predio estaba anulado y la resolución lo inscribe: queda activo.';
                    }
                    foreach (self::soloColumnasExistentes($nuevos) as $c => $v) {
                        if (self::distinto($c, $p['antes'][$c] ?? null, $v)) {
                            $p['despues'][$c] = $v;
                        }
                    }
                    // El predio queda con el avalúo de la vigencia en curso, el de la "VIGENCIA FISCAL: 01/01/AAAA" de la
                    // resolución (Secretaría, 2026-12-22).
                    $anio = (string) $anioActual;
                    if (isset($avaluos[$anio]) && $avaluos[$anio]['avaluo'] > 0 && abs($avaluos[$anio]['avaluo'] - (float) $actual->avaluo) >= 1) {
                        $p['despues']['avaluo'] = $avaluos[$anio]['avaluo'];
                        // El año en curso sin pagar se vuelve a liquidar con este avalúo cuando alguien consulte el predio.
                        $v = self::noAnulada(DB::table('predios_pagos')->where('id_predio', $actual->id)->where('ultimo_anio', $anioActual))->orderBy('id')->first(['pagado', 'factura_pago']);
                        $factura = $v ? trim((string) $v->factura_pago) : '';
                        $p['nota_avaluo'] = 'El avalúo nuevo es el de la vigencia ' . $anio . ' según la resolución. ' . ($v && (int) $v->pagado !== 0
                            ? $anio . ' ya está pagado y ese pago no cambia.'
                            : $anio . ' no está pagado: se liquida con el avalúo nuevo la próxima vez que se consulte el predio.') . ' Los años anteriores no cambian.';
                        if ($v && (int) $v->pagado === 0 && $factura !== '') {
                            $p['avisos'][] = 'Tiene la factura ' . $factura . ' de ' . $anio . ' sin pagar, con el avalúo anterior. Después de aplicar hay que entregarle una factura nueva.';
                        }
                    }
                    // La tarifa no viene en el archivo. Si el predio pasa de lote a construido (o al revés) hay que revisarla:
                    // es un aviso, para que no se aplique en bloque sin que alguien la mire.
                    $p['pide_tarifa'] = true;
                    $antesCons = (float) $actual->area_construida;
                    $luegoCons = (float) $i->area_construida;
                    if (($antesCons > 0) !== ($luegoCons > 0)) {
                        $p['avisos'][] = ($luegoCons > 0 ? 'Pasa de lote a construido' : 'Queda sin área construida') . ': revise la tarifa (hoy '
                            . rtrim(rtrim(number_format((float) $actual->tarifa_actual, 2, ',', ''), '0'), ',') . ' por mil).';
                    }
                }
            }
            $p['cambia_propietarios'] = in_array($p['accion'], ['cambio', 'nuevo'], true)
                && self::firmaPropietarios($p['propietarios_antes']) !== self::firmaPropietarios($p['propietarios_despues']);
            $predios[] = $p;
        }

        // Predios nuevos: el último año pagado sale del predio de donde vienen (2026-12-17). Antes la casilla venía con
        // el año pasado y, si nadie la cambiaba, el predio nuevo nacía debiendo un año que el predio de origen ya pagó.
        foreach ($predios as $k => $p) {
            if ($p['accion'] !== 'nuevo') {
                continue;
            }
            $origen = self::origenDelNuevo($p, $predios);
            $predios[$k]['origen'] = $origen;
            // La deuda del año en curso no la decide "Último año pagado" sino la vigencia en predios_pagos: si el de origen
            // la pagó, el nuevo nace con ese año pagado en $0 (vigenciaCubierta); si no, se propone a lo sumo el año anterior,
            // porque el año en curso se le cobrará al nuevo en cuanto alguien lo consulte.
            $motivo = null;
            $cubierta = $origen ? self::vigenciaCubierta(array_column($origen, 'id_predio'), $anioActual, null, $motivo) : null;
            $predios[$k]['vigencia_cubierta'] = $cubierta;
            $predios[$k]['vigencia_motivo'] = $motivo;
            $predios[$k]['ultimo_anio_sugerido'] = $cubierta ? $cubierta['anio']
                : ($origen ? min(min(array_column($origen, 'al_dia')), $anioActual - 1) : null);
            // Lo que debe el predio que se cancela: quien aplica escoge qué vigencias se crean en el nuevo (2026-12-22).
            $predios[$k]['vigencias'] = self::vigenciasPorCrear($origen, $predios, $p['avaluos_igac'], $cubierta);
        }
        // Una factura sin pagar del predio que se cancela deja de servir si sus años pasan a los nuevos (allá se anulan).
        foreach (collect($predios)->contains(function ($p) { return !empty($p['vigencias']); }) ? $predios : [] as $k => $p) {
            $facturas = $p['accion'] === 'cancela' && !empty($p['ficha'])
                ? collect($p['ficha']['deuda']['filas'])->where('factura', '<>', '')->groupBy('factura')->map(function ($g, $f) { return $f . ' (' . $g->pluck('anio')->implode(', ') . ')'; })->values()->all() : [];
            if ($facturas) {
                $predios[$k]['avisos'][] = (count($facturas) === 1 ? 'Tiene sin pagar la factura ' : 'Tiene sin pagar las facturas ') . implode(', ', $facturas)
                    . '. Si esos años pasan a los predios nuevos se anulan aquí: hay que entregar las facturas de los nuevos.';
            }
        }

        // Un predio que se cancela debiendo, y del que no sale ningún predio nuevo: su deuda queda en un predio anulado.
        $conNuevo = collect($predios)->where('accion', 'nuevo')->pluck('origen')->flatten(1)->pluck('id_predio')->all();
        foreach ($predios as $k => $p) {
            if ($p['accion'] !== 'cancela' || empty($p['despues']) || in_array($p['id_predio'], $conNuevo, true)) {
                continue;
            }
            $d = $p['ficha']['deuda'];
            if ($d['anios'] || $d['sin_liquidar']) {
                $predios[$k]['avisos'][] = ($d['anios'] ? 'Debe ' . implode(', ', $d['anios']) : '') . ($d['anios'] && $d['sin_liquidar'] ? ' y tiene' : ($d['sin_liquidar'] ? 'Tiene' : ''))
                    . ($d['sin_liquidar'] ? ' sin liquidar ' . implode(', ', $d['sin_liquidar']) : '') . '. En esta resolución no hay un predio nuevo que venga de él: al aplicarla, eso se queda en un predio anulado, que ya no se puede facturar.';
            }
        }

        // Dos números del archivo que caen en el mismo predio de la base (uno por código nuevo y otro por el anterior).
        $vistos = [];
        foreach ($predios as $p) {
            if ($p['id_predio'] && $p['accion'] !== 'informativo') {
                if (isset($vistos[$p['id_predio']])) {
                    $problemas[] = 'Los números ' . $vistos[$p['id_predio']] . ' y ' . $p['numero_predial'] . ' apuntan al mismo predio de la base. Revíselo antes de aplicar.';
                }
                $vistos[$p['id_predio']] = $p['numero_predial'];
            }
        }

        // Orden: si una resolución anterior por revisar (de cualquier archivo, 2026-12-29) toca uno de estos predios, va primero.
        if ($res->estado === 'pendiente') {
            $miClave = self::claveOrden($res->resolucion);
            $otras = DB::table('igac_resoluciones as r')->join('igac_cargues as c', 'c.id', '=', 'r.id_cargue')
                ->where('r.estado', 'pendiente')->where('c.estado', 'listo')->where('r.id', '<>', $res->id)
                ->get(['r.id_cargue', 'r.resolucion'])->filter(function ($o) use ($miClave) {
                    return strcmp(self::claveOrden($o->resolucion), $miClave) < 0;
                });
            $tocan = array_values(array_unique(array_merge([], ...array_values(self::queTocan($otras, $numeros)))));
            foreach (self::ordenar(array_map(function ($n) { return ['resolucion' => $n]; }, $tocan)) as $x) {
                $problemas[] = 'Primero hay que aplicar la resolución ' . $x['resolucion'] . ', que toca uno de estos predios (o eliminarla, si no se va a aplicar).';
            }
            // Al revés: si una más nueva ya se aplicó a este predio, aplicar esta le devolvería datos viejos. Lo decide una
            // persona: con el aviso, "Aplicar las que no necesitan revisión" no la toma.
            $nuevas = DB::table('igac_resoluciones')->where('estado', 'aplicada')->get(['id_cargue', 'resolucion'])->filter(function ($o) use ($miClave) {
                return strcmp(self::claveOrden($o->resolucion), $miClave) > 0;
            });
            $yaCambiados = self::queTocan($nuevas, $numeros);
            foreach ($predios as $k => $p) {
                foreach ($p['accion'] === 'informativo' ? [] : ($yaCambiados[$p['numero_predial']] ?? []) as $n) {
                    $predios[$k]['avisos'][] = 'La resolución ' . $n . ', más reciente, ya se aplicó a este predio. Si aplica esta, puede quedar con datos viejos.';
                }
            }
            $aplicada = DB::table('igac_resoluciones')->where('resolucion', $res->resolucion)->where('estado', 'aplicada')->exists();
            if ($aplicada) {
                $problemas[] = 'Esta resolución ya se aplicó en otro cargue.';
            }
        }
        // Una aplicada no se vuelve a aplicar; la pantalla ya lo dice con su propio mensaje, no hace falta un aviso más.
        if ($res->estado === 'repetida') {
            $problemas[] = 'Esta resolución ya estaba cargada en otro archivo.';
        } elseif ($res->estado === 'reemplazada') {
            $problemas[] = 'Esta resolución se volvió a cargar en un archivo más reciente: revísela y aplíquela desde ese archivo.';
        } elseif (!in_array($res->estado, ['pendiente', 'aplicada'], true)) {
            $problemas[] = 'La resolución está ' . $res->estado . '.';
        }
        return [
            'resolucion' => $res,
            'predios' => $predios,
            'problemas' => array_values(array_unique($problemas)),
            'puede_aplicar' => count($problemas) === 0 && $res->estado === 'pendiente',
            'pide_datos' => $pideDatos,
            'anio' => $anioActual,
            'tiene_avisos' => collect($predios)->contains(function ($p) { return count($p['avisos']) > 0; }),
        ];
    }

    /** De esas resoluciones (id_cargue, resolucion), cuáles tocan cada número predial: ['0001...' => ['15-516-...', ...]]. */
    private static function queTocan($resoluciones, $numeros)
    {
        $out = [];
        foreach ($resoluciones->groupBy('id_cargue') as $idCargue => $suyas) {
            $suyas = $suyas->pluck('resolucion')->flip();
            // Por bloques: SQL Server no acepta más de 2.100 parámetros en una consulta.
            foreach ($numeros->chunk(500) as $bloque) {
                foreach (DB::table('igac_registro1')->where('id_cargue', $idCargue)->whereIn('numero_predial', $bloque->values()->all())
                    ->distinct()->get(['resolucion', 'numero_predial']) as $f) {
                    if ($suyas->has($f->resolucion)) {
                        $out[(string) $f->numero_predial][] = $f->resolucion;
                    }
                }
            }
        }
        return $out;
    }

    /** El año que se cobra hoy: el de la fecha o, si la Alcaldía todavía no lo ha creado (enero), el último creado. */
    public static function anioEnCurso()
    {
        $hoy = (int) date('Y');
        $creado = (int) DB::table('anios')->where('anio', '<=', $hoy)->max('anio');
        return $creado > 1900 ? $creado : $hoy;
    }

    /**
     * Último año pagado "al día" de un predio: el mayor entre el que tiene el predio y el último año con pago
     * registrado en predios_pagos (por si uno de los dos quedó atrás).
     */
    public static function ultimoAnioAlDia($idPredio)
    {
        $p = DB::table('predios')->where('id', $idPredio)->first(['id', 'codigo_predio', 'ultimo_anio_pago', 'estado']);
        if (!$p) {
            return null;
        }
        $pagado = DB::table('predios_pagos')->where('id_predio', $idPredio)->where('pagado', '<>', 0)
            ->where(function ($q) { $q->whereNull('anulada')->orWhere('anulada', 0); })->max('ultimo_anio');
        return [
            'id_predio' => (int) $p->id, 'codigo_predio' => trim($p->codigo_predio), 'estado' => (int) $p->estado,
            'ultimo_anio_pago' => $p->ultimo_anio_pago !== null ? (int) $p->ultimo_anio_pago : null,
            'pago_registrado' => $pagado !== null ? (int) $pagado : null,
            'al_dia' => max((int) $p->ultimo_anio_pago, (int) $pagado),
        ];
    }

    /** Columnas de predios que se muestran del predio que se cancela. */
    const CAMPOS_FICHA = ['codigo_predio', 'codigo_predio_anterior', 'matricula', 'direccion', 'destino_economico', 'area_metros',
                          'area_hectareas', 'area_construida', 'avaluo', 'tarifa_actual', 'ultimo_anio_pago'];

    /** Cómo está el predio que se cancela: sus datos, sus propietarios y lo que debe. */
    private static function fichaCancelado($idPredio, $antes, $propietarios)
    {
        $matricula = DB::table('predios_datos')->where('id_predio', $idPredio)->orderByDesc('id')->value('matricula_inmobiliaria');
        return [
            'campos' => array_intersect_key(['matricula' => trim((string) $matricula)] + $antes, array_flip(self::CAMPOS_FICHA)),
            'propietarios' => $propietarios, 'deuda' => self::vigenciasPendientes($idPredio),
        ];
    }

    /**
     * Lo que debe un predio: 'anios' (sin pagar, sin anular y sin prescribir), 'en_acuerdo' (cuáles de esos están en un
     * acuerdo de pago activo), 'en_coactivo' (cuáles tienen mandamiento de pago en Gestión Predial), 'filas' (el estado de
     * cuenta: avalúo, valor de la última liquidación, factura y en qué va cada año) y 'sin_liquidar' (años sin vigencia
     * desde el último pagado hasta hoy: "no debe" no quiere decir que las pagó).
     */
    public static function vigenciasPendientes($idPredio)
    {
        $anio = self::anioEnCurso();
        $conEtapa = Schema::hasColumn('predios_pagos', 'estado_moroso');
        $filas = DB::table('predios_pagos')->where('id_predio', $idPredio)->orderBy('ultimo_anio')->orderBy('id')
            ->get(array_merge(['id', 'ultimo_anio', 'pagado', 'anulada', 'prescrito', 'acuerdo', 'exencion', 'avaluo', 'total_calculo', 'factura_pago'], $conEtapa ? ['estado_moroso'] : []));
        // El acuerdo activo está en su tabla; la marca de predios_pagos no siempre se pone.
        $acuerdos = DB::table('predios_acuerdos_pago')->where('id_predio', $idPredio)->where('estado_acuerdo', 1)->get(['anio_inicial_acuerdo', 'anio_final_acuerdo']);
        $ultimo = (int) DB::table('predios')->where('id', $idPredio)->value('ultimo_anio_pago');
        $sinPagar = $filas->where('pagado', 0)->pluck('id')->all();
        $conNota = $sinPagar && Schema::hasTable('notas') ? DB::table('notas')->whereIn('id_predio_pago', $sinPagar)->pluck('id_predio_pago')->flip() : collect();
        $conAbono = $sinPagar && Schema::hasTable('predios_abonos') ? DB::table('predios_abonos')->where('id_predio', $idPredio)->pluck('anio_abono')->flip() : collect();
        $debe = $enAcuerdo = $enCoactivo = $hay = $cuenta = [];
        foreach ($filas as $f) {
            $a = (int) $f->ultimo_anio;
            $hay[$a] = true;
            if ((int) $f->anulada !== 0) {
                continue;
            }
            if ((int) $f->pagado !== 0) {
                $ultimo = max($ultimo, $a);
            } elseif ((int) $f->prescrito === 0) {
                $debe[$a] = $a;
                $etapa = $conEtapa ? (int) $f->estado_moroso : 0;
                $acuerdo = (int) $f->acuerdo !== 0 || $acuerdos->contains(function ($x) use ($a) { return $a >= (int) $x->anio_inicial_acuerdo && $a <= (int) $x->anio_final_acuerdo; });
                if ($acuerdo) {
                    $enAcuerdo[$a] = $a;
                }
                if ($etapa === self::ETAPA_COACTIVO) {
                    $enCoactivo[$a] = $a;
                }
                $cuenta[] = ['anio' => $a, 'avaluo' => (float) $f->avaluo, 'valor' => (float) $f->total_calculo, 'factura' => trim((string) $f->factura_pago),
                    'coactivo' => $etapa === self::ETAPA_COACTIVO, 'determinacion' => $etapa > 0 && $etapa < self::ETAPA_COACTIVO, 'acuerdo' => $acuerdo,
                    // Son de este predio y de su dueño: en el nuevo ese año se liquida completo.
                    'nota' => implode(' y ', array_keys(array_filter(['Con exención' => (int) $f->exencion !== 0, 'con nota' => $conNota->has($f->id), 'con abono' => $conAbono->has($a)])))];
            }
        }
        $sinLiquidar = [];
        for ($a = $ultimo > 1900 ? $ultimo + 1 : $anio; $a <= $anio; $a++) {
            if (!isset($hay[$a])) {
                $sinLiquidar[] = $a;
            }
        }
        return ['anios' => array_values($debe), 'en_acuerdo' => array_values($enAcuerdo), 'en_coactivo' => array_values($enCoactivo),
            'sin_liquidar' => $sinLiquidar, 'filas' => $cuenta];
    }

    /**
     * Vigencias que se le pueden crear a un predio nuevo: las que debe el predio que se cancela en la misma resolución.
     * Si la madre no se cancela (solo cambia), sigue activa con su deuda y aquí no sale nada.
     *  - marcada: lo que se propone. Lo que está en cobro coactivo o en acuerdo de pago se queda en el predio cancelado,
     *    y con varios predios de origen también lo que alguno de ellos no debe ('no_deben'). Tampoco se propone un año con
     *    exención, nota o abono ('nota'): en el nuevo se liquidaría completo.
     *  - sin_liquidar: el cancelado no tiene esa vigencia creada, así que nadie sabe si la debía.
     *  - fija: el año en curso cuando el cancelado no lo tiene liquidado. Si no se crea en el nuevo, nadie lo debería.
     *  - avaluo: el de ese año según la resolución; null = no lo trae y lo escribe quien aplica.
     */
    private static function vigenciasPorCrear(array $origen, array $predios, array $avaluos, $cubierta)
    {
        $cancelados = [];
        foreach ($predios as $o) {
            if ($o['accion'] === 'cancela' && $o['id_predio']) {
                $cancelados[(int) $o['id_predio']] = $o;
            }
        }
        $anioActual = self::anioEnCurso();
        $anios = [];
        $madres = 0;
        foreach ($origen as $o) {
            if (!isset($cancelados[$o['id_predio']])) {
                continue;
            }
            $madres++;
            $deuda = $cancelados[$o['id_predio']]['ficha']['deuda'];
            foreach ($deuda['filas'] as $f) {
                $anios[$f['anio']][$o['codigo_predio']] = $f;
            }
            foreach ($deuda['sin_liquidar'] as $a) {
                $anios[$a][$o['codigo_predio']] = null;
            }
        }
        ksort($anios);
        $lista = [];
        foreach ($anios as $a => $deben) {
            if ($a > $anioActual || ($cubierta && $a === (int) $cubierta['anio'])) {
                continue;
            }
            $hay = array_filter($deben);
            $coactivo = (bool) array_filter(array_column($hay, 'coactivo'));
            $acuerdo = (bool) array_filter(array_column($hay, 'acuerdo'));
            $sinLiquidar = count($hay) < count($deben);
            $fija = $sinLiquidar && $a === $anioActual;
            $noDeben = $madres - count($deben);
            $nota = implode(', ', array_unique(array_filter(array_column($hay, 'nota'))));
            $lista[] = ['anio' => $a, 'avaluo' => isset($avaluos[(string) $a]) && $avaluos[(string) $a]['avaluo'] > 0 ? $avaluos[(string) $a]['avaluo'] : null,
                'coactivo' => $coactivo, 'acuerdo' => $acuerdo, 'determinacion' => (bool) array_filter(array_column($hay, 'determinacion')),
                'nota' => $nota,
                'no_deben' => $noDeben, 'sin_liquidar' => $sinLiquidar, 'fija' => $fija, 'marcada' => $fija || (!$coactivo && !$acuerdo && $nota === '' && $noDeben === 0)];
        }
        return $lista;
    }

    /**
     * Lee lo que escogió quien aplica para un predio nuevo. Devuelve null si no hay nada que escoger (el año en curso se
     * liquida al consultar el predio, como siempre) o ['crear' => [año => avalúo], 'en_cero' => [año => motivo], 'ultimo' => año].
     */
    private static function vigenciasElegidas(array $p, array $extra, $cubierta)
    {
        $oferta = array_column($p['vigencias'] ?? [], null, 'anio');
        if (!$oferta) {
            return null;
        }
        if (!isset($extra['vigencias'])) {
            foreach ($oferta as $v) {
                if (!$v['fija']) {
                    throw new RuntimeException('Falta escoger qué vigencias pasan al predio nuevo ' . $p['numero_predial'] . '. Cierre la resolución y vuelva a abrirla.');
                }
            }
            return null;
        }
        $pedidas = [];
        foreach ((array) $extra['vigencias'] as $a) {
            if (!is_scalar($a) || !isset($oferta[(int) $a])) {
                throw new RuntimeException('Lo que debe el predio que se cancela cambió mientras se revisaba. Cierre la resolución y vuelva a abrirla (predio nuevo ' . $p['numero_predial'] . ').');
            }
            $pedidas[(int) $a] = true;
        }
        $anioActual = self::anioEnCurso();
        $crear = $enCero = [];
        foreach ($oferta as $a => $v) {
            if (!isset($pedidas[$a])) {
                if ($v['fija']) {
                    throw new RuntimeException('La vigencia ' . $a . ' no está liquidada en el predio que se cancela: tiene que crearse en el predio nuevo ' . $p['numero_predial'] . '.');
                }
                continue;
            }
            // Pasarla y seguir cobrando las cuotas del acuerdo sería cobrarla dos veces.
            if ($v['acuerdo'] && !$v['fija']) {
                throw new RuntimeException('La vigencia ' . $a . ' está en un acuerdo de pago del predio que se cancela: no puede pasar al predio nuevo ' . $p['numero_predial'] . ' mientras el acuerdo siga activo.');
            }
            $avaluo = $v['avaluo'];
            if ($avaluo === null) {
                $escrito = $extra['avaluos'][$a] ?? null;
                $escrito = is_scalar($escrito) ? preg_replace('/[\s$.]/', '', (string) $escrito) : '';
                if (!preg_match('/^\d{4,13}$/', $escrito)) {
                    throw new RuntimeException('La resolución no trae el avalúo de ' . $a . ' del predio nuevo ' . $p['numero_predial'] . ': escríbalo (en pesos, sin decimales) o desmarque ese año.');
                }
                $avaluo = (float) $escrito;
            }
            $crear[$a] = $avaluo;
        }
        // El año en curso que pagó el de origen y se desmarcó: lo debe el nuevo.
        if (!isset($oferta[$anioActual]) && !$cubierta && !isset($crear[$anioActual])) {
            $crear[$anioActual] = (float) $p['despues']['avaluo'];
        }
        ksort($crear);
        $desde = $crear ? min(array_keys($crear)) : $anioActual;
        // Entre el primer año que debe y hoy no puede quedar un año sin vigencia: el que no pasa queda en $0, con su motivo.
        for ($a = $desde; $a <= $anioActual; $a++) {
            if (!isset($crear[$a]) && !($cubierta && $a === (int) $cubierta['anio'])) {
                $enCero[$a] = !isset($oferta[$a]) ? 'el predio cancelado no lo debía'
                    : ($oferta[$a]['sin_liquidar'] ? 'sin liquidar en el predio cancelado, y se escogió no crearlo' : 'se queda en el predio cancelado');
            }
        }
        return ['crear' => $crear, 'en_cero' => $enCero, 'ultimo' => $crear ? $desde - 1 : $anioActual];
    }

    /**
     * Crea en el predio nuevo las vigencias escogidas, cada una con su avalúo, con el MISMO procedimiento de la factura:
     * se llama año por año, de la más antigua a la más reciente, poniendo antes en el predio el avalúo de ese año.
     * Al final el predio queda con su avalúo. Si algo no cuadra se lanza y no se aplica nada.
     */
    private static function crearVigencias($idPredio, array $elegidas, $idUsuario)
    {
        $avaluoFinal = DB::table('predios')->where('id', $idPredio)->value('avaluo');
        $hoy = now()->format('Y-m-d') . ' 00:00:00';
        foreach ($elegidas['crear'] as $a => $avaluo) {
            DB::table('predios')->where('id', $idPredio)->update(['avaluo' => $avaluo]);
            DB::select('SET NOCOUNT ON; EXEC SP_CALCULO_PREDIAL ?,?,?,?,?', [(int) $idUsuario, $a, 0, $idPredio, $hoy]);
        }
        DB::table('predios')->where('id', $idPredio)->update(['avaluo' => $avaluoFinal]);
        $hecho = ['creadas' => [], 'en_cero' => []];
        foreach ($elegidas['en_cero'] as $a => $motivo) {
            $hecho['en_cero'][] = ['anio' => $a, 'id_pago' => self::filaEnCero($idPredio, $a, $idUsuario), 'motivo' => $motivo];
        }
        $filas = DB::table('predios_pagos')->where('id_predio', $idPredio)->get()->groupBy('ultimo_anio');
        // El procedimiento no debe haber creado ni un año repetido ni una deuda que nadie escogió.
        foreach ($filas as $a => $f) {
            if ($f->count() !== 1 || ((int) $f[0]->pagado === 0 && !isset($elegidas['crear'][$a]))) {
                throw new RuntimeException('Al liquidar el predio nuevo quedó una vigencia ' . $a . ' que no se pidió. No se aplicó nada: avise a soporte.');
            }
        }
        foreach ($elegidas['crear'] as $a => $avaluo) {
            $f = $filas->get($a);
            if (!$f || $f->count() !== 1 || (int) $f[0]->pagado !== 0 || abs((float) $f[0]->avaluo - $avaluo) >= 1 || (float) $f[0]->total_calculo <= 0) {
                throw new RuntimeException('El sistema no pudo liquidar la vigencia ' . $a . ' del predio nuevo con su avalúo (' . self::pesos($avaluo) . '). No se aplicó nada: revise que ' . $a . ' tenga sus parámetros.');
            }
            $hecho['creadas'][] = ['anio' => $a, 'id_pago' => (int) $f[0]->id, 'avaluo' => $avaluo, 'valor' => (float) $f[0]->total_calculo];
        }
        return $hecho;
    }

    /** Anula en el predio que se cancela las vigencias que pasaron a los nuevos. Devuelve los id, para poder deshacerlo. */
    private static function anularVigencias($idPredio, array $anios)
    {
        if (!$anios) {
            return [];
        }
        $ids = self::noAnulada(DB::table('predios_pagos')->where('id_predio', $idPredio)->whereIn('ultimo_anio', $anios))
            ->where('pagado', 0)->where(function ($w) { $w->whereNull('prescrito')->orWhere('prescrito', 0); })->pluck('id')->map(function ($x) { return (int) $x; })->all();
        $n = DB::table('predios_pagos')->whereIn('id', $ids)->where('pagado', 0)->update(['anulada' => -1, 'updated_at' => now()]);
        if ($n !== count($ids) || $n < count($anios)) {
            throw new RuntimeException('Lo que debe el predio que se cancela cambió mientras se revisaba. Cierre la resolución y vuelva a abrirla.');
        }
        return $ids;
    }

    /**
     * De qué predio(s) sale un predio nuevo: el del código anterior que trae el archivo y, si no lo trae o no está en
     * la base, los que la misma resolución cancela o modifica (desenglobe, englobe). Con varios se sugiere el año
     * más antiguo de ellos, para no dar por pagado un año que alguno debe; quien aplica lo puede cambiar.
     */
    private static function origenDelNuevo(array $nuevo, array $predios)
    {
        $ids = [];
        $ant = $nuevo['predial_anterior'] ?? null;
        if ($ant !== null && trim($ant, '0 ') !== '') {
            $id = DB::table('predios')->where(function ($q) use ($ant) {
                $q->where('codigo_predio', trim($ant))->orWhere('codigo_predio_anterior', trim($ant));
            })->where('codigo_predio', '<>', $nuevo['numero_predial'])->orderByDesc('estado')->orderByDesc('id')->value('id');
            if ($id) {
                $ids[(int) $id] = 'código anterior del archivo';
            }
        }
        if (!$ids) {
            foreach ($predios as $o) {
                if ($o['id_predio'] && in_array($o['accion'], ['cancela', 'cambio'], true)) {
                    $ids[(int) $o['id_predio']] = $o['accion'] === 'cancela' ? 'se cancela en esta resolución' : 'cambia en esta resolución';
                }
            }
        }
        $origen = [];
        foreach ($ids as $id => $como) {
            $d = self::ultimoAnioAlDia($id);
            if ($d) {
                $origen[] = $d + ['como' => $como];
            }
        }
        return $origen;
    }

    private static function firmaPropietarios($lista)
    {
        return implode('|', array_map(function ($p) {
            return ltrim(trim((string) $p['identificacion']), '0') . '~' . self::nombreComparable($p['nombre']);
        }, $lista));
    }

    /* ======================================================================== aplicar / deshacer */

    /**
     * Aplica la resolución. $datos: ['fecha' => 'AAAA-MM-DD', 'asunto' =>,
     *   'nuevos' => [numero_predial => ['tarifa_actual' =>, 'id_zona' =>, 'cubrir_anio' =>, y 'ultimo_anio_pago' => o, si el
     *                predio que se cancela debe algo, 'vigencias' => [años que pasan] y 'avaluos' => [año => pesos]]],
     *   'cambios' => [numero_predial => ['tarifa_actual' =>]]].
     */
    public static function aplicar($idRes, $idUsuario, array $datos = [])
    {
        return DB::transaction(function () use ($idRes, $idUsuario, $datos) {
            // Bloquea la fila para que dos personas no la apliquen a la vez.
            $res = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idRes)->first();
            if (!$res) {
                throw new RuntimeException('La resolución no existe.');
            }
            if ($res->estado === 'aplicada') {
                throw new RuntimeException('La resolución ya está aplicada.');
            }
            // Bloquea también los predios que toca y vuelve a armar el plan con lo que hay en este momento,
            // para que nadie los cambie entre la revisión y la escritura.
            self::bloquearPredios(array_column(self::plan($idRes)['predios'], 'id_predio'));
            $plan = self::plan($idRes);
            if (!$plan['puede_aplicar']) {
                throw new RuntimeException(implode(' ', $plan['problemas']));
            }
            $fecha = $datos['fecha'] ?? ($res->fecha ? substr((string) $res->fecha, 0, 10) : null);
            if (!$fecha) {
                throw new RuntimeException('Falta la fecha de la resolución (se toma del PDF o se escribe).');
            }
            $fecha = self::validarFecha($fecha);
            // El asunto es obligatorio (2026-12-17): se toma del PDF y, si no se pudo leer, lo escribe quien aplica.
            $asunto = array_key_exists('asunto', $datos) && $datos['asunto'] !== null
                ? self::limpiarAsunto($datos['asunto']) : trim((string) $res->asunto);
            if ($asunto === '') {
                throw new RuntimeException('Falta el asunto de la resolución. Si el PDF no lo deja leer, escríbalo antes de aplicar.');
            }
            $anioActual = self::anioEnCurso();
            $traslado = []; // [predio de origen][año] => ['si' => a cuántos predios nuevos pasó, 'no' => a cuántos no]

            $idResolucion = DB::table('resoluciones')->insertGetId([
                'numero_resolucion' => $res->resolucion, 'fecha_resolucion' => $fecha, 'firma_resolucion' => 'IGAC',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $registro = [];
            // Los que se cancelan van de últimos: así se sabe qué vigencias pasaron a los nuevos.
            foreach (collect($plan['predios'])->sortBy(function ($p) { return $p['accion'] === 'cancela' ? 1 : 0; })->values() as $p) {
                $hecho = ['numero_predial' => $p['numero_predial'], 'accion' => $p['accion'], 'id_predio' => $p['id_predio'],
                          'creado' => false, 'campos_antes' => [], 'campos_despues' => [], 'propietarios_antes' => null];
                if ($p['accion'] === 'informativo') {
                    // Solo matrícula o avalúos: no toca predios ni queda en resoluciones_predios.
                    $registro[] = $hecho;
                    continue;
                }
                if ($p['accion'] === 'nuevo') {
                    $extra = $datos['nuevos'][$p['numero_predial']] ?? [];
                    $tarifa = isset($extra['tarifa_actual']) ? str_replace(',', '.', (string) $extra['tarifa_actual']) : null;
                    // El año en curso que ya pagó el predio de origen (2026-12-17). Se da por pagado salvo que quien aplica
                    // lo desmarque; sin pago en el origen no se puede forzar.
                    $cubierta = $p['vigencia_cubierta'] ?? null;
                    if ($cubierta && array_key_exists('cubrir_anio', $extra) && !filter_var($extra['cubrir_anio'], FILTER_VALIDATE_BOOLEAN)) {
                        $cubierta = null;
                    }
                    // Con vigencias por escoger, el último año pagado sale de ellas: el anterior a la primera que debe.
                    $elegidas = self::vigenciasElegidas($p, $extra, $cubierta);
                    if (isset($elegidas['crear'][$anioActual])) {
                        // El predio y su vigencia en curso con el mismo avalúo: si no, la primera consulta la cambiaría.
                        $p['despues']['avaluo'] = $elegidas['crear'][$anioActual];
                    }
                    $ultimo = $elegidas ? $elegidas['ultimo'] : ($extra['ultimo_anio_pago'] ?? null);
                    if (!is_numeric($tarifa) || (float) $tarifa <= 0 || !preg_match('/^\d{4}$/', (string) $ultimo)) {
                        throw new RuntimeException('Para el predio nuevo ' . $p['numero_predial'] . ' falta la tarifa (por mil) o el último año pagado.');
                    }
                    if ((int) $ultimo < 1900 || (int) $ultimo > $anioActual) {
                        throw new RuntimeException('El último año pagado del predio nuevo ' . $p['numero_predial'] . ' debe estar entre 1900 y ' . $anioActual . '.');
                    }
                    if (!$elegidas && $cubierta && (int) $ultimo < $cubierta['anio']) {
                        throw new RuntimeException(array_key_exists('cubrir_anio', $extra)
                            ? 'El predio de origen ya pagó ' . $cubierta['anio'] . ': el último año pagado del predio nuevo ' . $p['numero_predial'] . ' es '
                                . $cubierta['anio'] . '. Si el nuevo sí debe ese año, desmarque "Dar ' . $cubierta['anio'] . ' por pagado".'
                            : 'El predio de origen del ' . $p['numero_predial'] . ' pagó ' . $cubierta['anio'] . ' mientras se revisaba la resolución. Ciérrela y vuelva a abrirla.');
                    }
                    // Sin el año en curso pagado, el predio nuevo lo debe: "último año pagado" no puede decir lo contrario.
                    if (!$elegidas && !$cubierta && (int) $ultimo >= $anioActual) {
                        throw new RuntimeException('El predio nuevo ' . $p['numero_predial'] . ' no queda con ' . $anioActual . ' pagado: su último año pagado puede ser hasta ' . ($anioActual - 1) . '.');
                    }
                    $fila = $p['despues'] + ['codigo_predio_anterior' => ''];
                    $fila['id_zona'] = in_array((int) ($extra['id_zona'] ?? 0), [1, 2, 3, 4], true) ? (int) $extra['id_zona'] : $fila['id_zona'];
                    $fila += ['tarifa_actual' => (float) $tarifa, 'ultimo_anio_pago' => (int) $ultimo,
                        'ind_excento_impuesto' => 0, 'ind_excento_car' => 0, 'ind_excento' => 0, 'ind_eliminado' => 0,
                        'ind_ley1995' => 0, 'ind_plusvalia' => 0, 'ind_invalidez' => 0, 'ind_ley44' => 0,
                        'created_at' => now(), 'updated_at' => now()];
                    // Solo las columnas que existen en la base de este municipio.
                    $fila = self::soloColumnasExistentes($fila);
                    $idPredio = DB::table('predios')->insertGetId($fila);
                    $hecho['id_predio'] = $idPredio;
                    $hecho['creado'] = true;
                    $hecho['origen'] = $p['origen'] ?? [];
                    $hecho['campos_despues'] = $fila;
                    self::ponerPropietarios($idPredio, $p['propietarios_despues'], $fila['direccion'] ?? '');
                    $hecho['vinculos_despues'] = self::vinculos($idPredio);
                    $descripcion = 'Predio nuevo ' . $p['numero_predial'];
                    if ($cubierta) {
                        $hecho['vigencia_cubierta'] = self::cubrirVigencia($idPredio, $cubierta, $idUsuario, false);
                        $descripcion .= '; ' . $cubierta['anio'] . ' pagado en el predio de origen ' . self::textoPagoOrigen($cubierta);
                    }
                    if ($elegidas) {
                        $hecho['vigencias'] = self::crearVigencias($idPredio, $elegidas, $idUsuario);
                        if ($elegidas['crear']) {
                            $descripcion .= '; vigencias creadas: ' . implode(', ', array_keys($elegidas['crear']));
                        }
                        foreach ($p['origen'] ?? [] as $o) {
                            foreach (array_column($p['vigencias'], 'anio') as $a) {
                                $traslado[(int) $o['id_predio']][$a][isset($elegidas['crear'][$a]) ? 'si' : 'no'] = true;
                            }
                        }
                    }
                } else {
                    $idPredio = $p['id_predio'];
                    if (!$idPredio) {
                        $registro[] = $hecho;
                        continue;
                    }
                    if ($p['accion'] === 'cancela') {
                        // Cómo estaba el predio ese día: solo para mostrarlo después; Deshacer no lo usa.
                        $hecho['ficha'] = $p['ficha'];
                        // Lo que pasa a los nuevos se anula aquí; lo demás sigue debiéndolo este predio (Secretaría, 2026-12-22).
                        $deEste = $traslado[(int) $idPredio] ?? [];
                        $hecho['traslado'] = ['pasan' => [], 'quedan' => []];
                        foreach ($p['ficha']['deuda']['anios'] as $a) {
                            if (isset($deEste[$a]['si'], $deEste[$a]['no'])) {
                                throw new RuntimeException('La vigencia ' . $a . ' está marcada en unos predios nuevos y en otros no. Márquela en todos o en ninguno: si pasa, se anula en el predio que se cancela (' . $p['numero_predial'] . ').');
                            }
                            $hecho['traslado'][isset($deEste[$a]['si']) ? 'pasan' : 'quedan'][] = $a;
                        }
                        $enAcuerdo = array_intersect($hecho['traslado']['pasan'], $p['ficha']['deuda']['en_acuerdo']);
                        if ($enAcuerdo) {
                            throw new RuntimeException('La vigencia ' . implode(', ', $enAcuerdo) . ' está en un acuerdo de pago del predio que se cancela (' . $p['numero_predial'] . '): no puede pasar a los nuevos mientras el acuerdo siga activo.');
                        }
                        // Una factura sin pagar no puede quedar con años que pasan y años que se quedan: si la pagan, entraría por todos.
                        foreach (collect($p['ficha']['deuda']['filas'])->where('factura', '<>', '')->groupBy('factura') as $factura => $filas) {
                            $pasan = array_intersect($filas->pluck('anio')->all(), $hecho['traslado']['pasan']);
                            $quedan = array_diff($filas->pluck('anio')->all(), $pasan);
                            if ($pasan && $quedan) {
                                throw new RuntimeException('La factura ' . $factura . ' del predio que se cancela está sin pagar y cubre años que pasan a los nuevos (' . implode(', ', $pasan) . ') y años que se quedan ('
                                    . implode(', ', $quedan) . '). Quite primero de esa factura los años que pasan, desde la consulta del predio, o pase todos sus años o ninguno.');
                            }
                        }
                        $hecho['anuladas'] = self::anularVigencias($idPredio, $hecho['traslado']['pasan']);
                    }
                    if ($p['accion'] === 'cambio' && isset($datos['cambios'][$p['numero_predial']]['tarifa_actual'])) {
                        $tarifa = str_replace(',', '.', trim((string) $datos['cambios'][$p['numero_predial']]['tarifa_actual']));
                        if (!preg_match('/^\d+(\.\d+)?$/', $tarifa) || (float) $tarifa <= 0 || (float) $tarifa > 100) {
                            throw new RuntimeException('La tarifa del predio ' . $p['numero_predial'] . ' debe ser un número por mil, por ejemplo 5,5.');
                        }
                        if (self::distinto('tarifa_actual', $p['antes']['tarifa_actual'], $tarifa)) {
                            $p['despues']['tarifa_actual'] = (float) $tarifa;
                        }
                    }
                    if ($p['despues']) {
                        $hecho['campos_antes'] = array_intersect_key($p['antes'], $p['despues']);
                        $hecho['campos_despues'] = $p['despues'];
                        DB::table('predios')->where('id', $idPredio)->update($p['despues'] + ['updated_at' => now()]);
                    }
                    if ($p['cambia_propietarios']) {
                        $hecho['propietarios_antes'] = DB::table('predios_propietarios')->where('id_predio', $idPredio)
                            ->select('id_propietario', 'jerarquia')->get()->map(function ($x) { return (array) $x; })->all();
                        self::ponerPropietarios($idPredio, $p['propietarios_despues'], $p['despues']['direccion'] ?? $p['antes']['direccion'] ?? '');
                        $hecho['vinculos_despues'] = self::vinculos($idPredio);
                    }
                    $partes = [];
                    if ($p['accion'] === 'cancela') {
                        $partes[] = 'cancelación del predio';
                        if ($hecho['traslado']['pasan'] ?? []) {
                            $partes[] = 'pasan a los predios nuevos y se anulan en este ' . implode(', ', $hecho['traslado']['pasan']);
                        }
                        if (($hecho['traslado']['pasan'] ?? []) && $hecho['traslado']['quedan']) {
                            $partes[] = 'quedan en este predio ' . implode(', ', $hecho['traslado']['quedan']);
                        }
                    } else {
                        if ($p['cambia_propietarios']) {
                            $partes[] = 'propietarios';
                        }
                        foreach (array_keys($p['despues']) as $c) {
                            if (!in_array($c, ['zona', 'sector', 'comuna', 'barrio', 'manzana', 'terreno', 'condicion', 'edificio_torre', 'piso', 'propiedad', 'area_hectareas'], true)) {
                                $partes[] = mb_strtolower(self::NOMBRES_CAMPOS[$c] ?? $c);
                            }
                        }
                    }
                    $descripcion = ($p['accion'] === 'cancela' ? 'Anulación' : 'Actualización') . ' predio ' . $p['numero_predial']
                        . ($partes ? ': ' . implode(', ', array_unique($partes)) : ' (sin cambios en el sistema)');
                }
                DB::table('resoluciones_predios')->insert([
                    'id_resolucion' => $idResolucion, 'id_predio' => $hecho['id_predio'], 'id_usuario' => $idUsuario,
                    'fecha' => now(), 'descripcion' => mb_substr('Resolución IGAC ' . $res->resolucion . '. ' . $descripcion, 0, 1024),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $registro[] = $hecho;
            }
            if ($asunto !== trim((string) $res->asunto)) {
                self::bitacora('asunto', ['antes' => $res->asunto, 'despues' => $asunto, 'al_aplicar' => true], $idUsuario, $res->id_cargue, $res->id);
            }
            $json = json_encode($registro, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new RuntimeException('No se pudo guardar el registro de los cambios (' . json_last_error_msg() . '): sin él no se podría deshacer.');
            }
            DB::table('igac_resoluciones')->where('id', $idRes)->update([
                'estado' => 'aplicada', 'fecha' => $fecha, 'asunto' => $asunto, 'id_resolucion' => $idResolucion,
                'cambios' => $json, 'id_usuario' => $idUsuario,
                'aplicada_en' => now(), 'updated_at' => now(),
            ]);
            return ['predios' => count($registro), 'id_resolucion' => $idResolucion];
        });
    }

    /** Deja los propietarios del predio como dice la resolución (busca cada persona por documento y nombre). */
    private static function ponerPropietarios($idPredio, array $lista, $direccion)
    {
        DB::table('predios_propietarios')->where('id_predio', $idPredio)->delete();
        $usados = [];
        foreach ($lista as $p) {
            $doc = trim((string) $p['identificacion']);
            $nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $p['nombre'])), 0, 256);
            $idProp = null;
            if (ltrim($doc, '0') !== '') {
                // Misma persona aunque una de las dos bases escriba el documento con ceros a la izquierda
                // o el nombre con o sin tilde; si hay varias con ese documento, la del nombre igual.
                $sinCeros = ltrim($doc, '0');
                $candidatos = DB::table('propietarios')->whereIn('identificacion', array_values(array_unique([$doc, $sinCeros])))
                    ->orderByDesc('id')->get(['id', 'nombre']);
                if ($candidatos->isEmpty()) {
                    // La base lo tiene con ceros a la izquierda y el archivo sin ellos (consulta más lenta, solo si hace falta).
                    $candidatos = DB::table('propietarios')
                        ->whereRaw("SUBSTRING(LTRIM(RTRIM(identificacion)), PATINDEX('%[^0]%', LTRIM(RTRIM(identificacion)) + '.'), 50) = ?", [$sinCeros])
                        ->orderByDesc('id')->get(['id', 'nombre']);
                }
                $igual = $candidatos->first(function ($c) use ($nombre) {
                    return self::nombreComparable($c->nombre) === self::nombreComparable($nombre);
                });
                $idProp = $igual ? $igual->id : optional($candidatos->first())->id;
            } elseif ($nombre !== '') {
                // Sin documento: solo se reutiliza alguien que tampoco tiene documento y se llama igual.
                $idProp = DB::table('propietarios')->whereIn('identificacion', ['', '0'])->where('nombre', $nombre)->orderByDesc('id')->value('id');
            }
            if (!$idProp) {
                $idProp = DB::table('propietarios')->insertGetId([
                    'identificacion' => $doc === '' ? '0' : $doc, 'nombre' => $nombre === '' ? 'SIN NOMBRE' : $nombre,
                    'direccion' => mb_substr((string) $direccion, 0, 256), 'correo_electronico' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if (isset($usados[(string) $idProp])) {
                continue; // la misma persona dos veces en el archivo: un solo vínculo
            }
            $usados[(string) $idProp] = true;
            DB::table('predios_propietarios')->insert([
                'id_predio' => $idPredio, 'id_propietario' => $idProp, 'jerarquia' => $p['jerarquia'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Bloquea las filas de predios (hasta que termine la transacción) para que nadie las cambie a la vez. */
    private static function bloquearPredios(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        foreach (array_chunk($ids, 500) as $bloque) {
            DB::table('predios')->lock('WITH(UPDLOCK, ROWLOCK)')->whereIn('id', $bloque)->pluck('id');
        }
    }

    /**
     * Tablas (fuera de las del propio IGAC y de sus propietarios) que ya usan el predio: facturas, pagos, acuerdos, notas...
     * Se buscan en la base todas las tablas con columna id_predio, así no se escapa una que agregue otro municipio.
     */
    public static function usosDelPredio($idPredio, $idResolucion = null, $ignorarPagos = [])
    {
        // Solo tablas reales (no vistas) del esquema de la conexión y del esquema donde está la tabla predios
        // (en el servidor el usuario puede tener un esquema propio y las tablas estar en dbo, o al revés).
        $tablas = DB::table('INFORMATION_SCHEMA.COLUMNS as c')
            ->join('INFORMATION_SCHEMA.TABLES as t', function ($j) {
                $j->on('t.TABLE_SCHEMA', '=', 'c.TABLE_SCHEMA')->on('t.TABLE_NAME', '=', 'c.TABLE_NAME');
            })
            ->where('t.TABLE_TYPE', 'BASE TABLE')->where('c.COLUMN_NAME', 'id_predio')
            ->whereRaw("c.TABLE_SCHEMA IN (SCHEMA_NAME(), OBJECT_SCHEMA_NAME(OBJECT_ID('predios')))")
            ->whereNotIn('c.TABLE_NAME', ['predios_propietarios', 'resoluciones_predios'])
            ->where('c.TABLE_NAME', 'not like', 'igac%')->pluck('c.TABLE_NAME')->unique()->all();
        $usos = [];
        foreach ($tablas as $t) {
            try {
                $q = DB::table($t)->where('id_predio', $idPredio);
                if ($ignorarPagos && strcasecmp($t, 'predios_pagos') === 0) {
                    $q->whereNotIn('id', (array) $ignorarPagos);
                }
                if ($q->exists()) {
                    $usos[] = $t;
                }
            } catch (\Illuminate\Database\QueryException $e) {
                // Tabla que aparece en el catálogo pero no se deja leer (en Guateque, predios_pagos_2): la plataforma
                // tampoco la usa, así que no cuenta como movimiento.
                \Illuminate\Support\Facades\Log::warning('IGAC: no se pudo revisar la tabla ' . $t, ['error' => $e->getMessage()]);
            }
        }
        $q = DB::table('resoluciones_predios')->where('id_predio', $idPredio);
        if ($idResolucion) {
            $q->where('id_resolucion', '<>', $idResolucion);
        }
        if ($q->exists()) {
            $usos[] = 'otras resoluciones';
        }
        return $usos;
    }

    /** Deshace una resolución aplicada, si nadie tocó esos predios después. */
    public static function deshacer($idRes, $idUsuario)
    {
        return DB::transaction(function () use ($idRes, $idUsuario) {
            $res = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idRes)->first();
            if (!$res || $res->estado !== 'aplicada') {
                throw new RuntimeException('Solo se puede deshacer una resolución aplicada.');
            }
            $hechos = json_decode((string) $res->cambios, true) ?: [];
            $ids = array_values(array_filter(array_column($hechos, 'id_predio')));

            // Si una resolución posterior ya tocó estos predios, hay que deshacer esa primero.
            $posteriores = DB::table('igac_resoluciones')->where('estado', 'aplicada')->where('id', '<>', $res->id)
                ->where('aplicada_en', '>', $res->aplicada_en)->get()->filter(function ($o) use ($ids) {
                    $otros = array_column(json_decode((string) $o->cambios, true) ?: [], 'id_predio');
                    return count(array_intersect($ids, $otros)) > 0;
                })->pluck('resolucion')->all();
            if ($posteriores) {
                throw new RuntimeException('Primero deshaga ' . implode(', ', $posteriores) . ', que se aplicó después sobre los mismos predios.');
            }
            self::bloquearPredios($ids);

            // 1) Revisar TODO antes de escribir nada: si un predio no se puede deshacer, no se toca ninguno.
            $aDeshacer = [];
            foreach ($hechos as $h) {
                if (empty($h['id_predio']) || ($h['accion'] ?? '') === 'informativo') {
                    continue;
                }
                $predio = DB::table('predios')->where('id', $h['id_predio'])->first();
                if (!$predio) {
                    continue;
                }
                // Nadie debe haber cambiado esos campos después de aplicar.
                foreach (($h['creado'] ? [] : $h['campos_despues']) as $c => $v) {
                    if (property_exists($predio, $c) && self::distinto($c, $predio->$c, $v)) {
                        throw new RuntimeException('El predio ' . $h['numero_predial'] . ' cambió después de aplicar la resolución (' . (self::NOMBRES_CAMPOS[$c] ?? $c) . '). Revíselo a mano.');
                    }
                }
                // Ni sus propietarios (si la resolución los cambió).
                if (isset($h['vinculos_despues']) && self::vinculos($h['id_predio']) != $h['vinculos_despues']) {
                    throw new RuntimeException('Los propietarios del predio ' . $h['numero_predial'] . ' cambiaron después de aplicar la resolución. Revíselo a mano.');
                }
                // Las vigencias que se anularon en el predio cancelado tienen que seguir anuladas y sin pago.
                if (!empty($h['anuladas']) && DB::table('predios_pagos')->whereIn('id', $h['anuladas'])->where('id_predio', $h['id_predio'])
                        ->where('anulada', '<>', 0)->where('pagado', 0)->count() !== count($h['anuladas'])) {
                    throw new RuntimeException('Las vigencias anuladas del predio ' . $h['numero_predial'] . ' cambiaron después de aplicar la resolución. Revíselo a mano.');
                }
                // Con el avalúo o la tarifa de la resolución ya se hizo o se pagó una factura: volver atrás la dejaría mal.
                if (!$h['creado'] && array_intersect(['avaluo', 'tarifa_actual'], array_keys($h['campos_despues']))) {
                    $desde = substr((string) $res->aplicada_en, 0, 23);
                    $f = self::noAnulada(DB::table('predios_pagos')->where('id_predio', $h['id_predio'])->where('ultimo_anio', '>=', (int) substr($desde, 0, 4) - 1))
                        ->whereRaw('updated_at > CONVERT(datetime, ?, 121)', [$desde])->where(function ($w) use ($desde) {
                            $w->where('pagado', '<>', 0)->orWhere(function ($x) use ($desde) { $x->where('factura_pago', '<>', '')->whereRaw('fecha_emision > CONVERT(datetime, ?, 121)', [$desde]); });
                        })->orderByDesc('ultimo_anio')->first(['ultimo_anio', 'factura_pago', 'pagado']);
                    if ($f) {
                        throw new RuntimeException('Después de aplicar la resolución, al predio ' . $h['numero_predial'] . ' se le ' . ((int) $f->pagado !== 0 ? 'registró un pago' : 'hizo la factura ' . trim((string) $f->factura_pago))
                            . ' de ' . $f->ultimo_anio . ' con el avalúo o la tarifa nuevos. Revíselo a mano.');
                    }
                }
                if ($h['creado']) {
                    // Las vigencias que creó la resolución se borran con el predio, si nadie las tocó.
                    $h['pagos_propios'] = self::vigenciasPropiasIntactas($h);
                    $usos = self::usosDelPredio($h['id_predio'], $res->id_resolucion, $h['pagos_propios']);
                    if ($usos) {
                        throw new RuntimeException('El predio nuevo ' . $h['numero_predial'] . ' ya tiene movimientos (' . implode(', ', $usos) . '): no se puede borrar.');
                    }
                }
                $aDeshacer[] = $h;
            }

            // 2) Escribir.
            foreach ($aDeshacer as $h) {
                if ($h['creado']) {
                    if ($h['pagos_propios']) {
                        DB::table('predios_pagos')->whereIn('id', $h['pagos_propios'])->where('id_predio', $h['id_predio'])->delete();
                    }
                    DB::table('predios_propietarios')->where('id_predio', $h['id_predio'])->delete();
                    DB::table('resoluciones_predios')->where('id_predio', $h['id_predio'])->where('id_resolucion', $res->id_resolucion)->delete();
                    DB::table('predios')->where('id', $h['id_predio'])->delete();
                    continue;
                }
                if ($h['campos_antes']) {
                    DB::table('predios')->where('id', $h['id_predio'])->update($h['campos_antes'] + ['updated_at' => now()]);
                }
                if (!empty($h['anuladas'])) {
                    DB::table('predios_pagos')->whereIn('id', $h['anuladas'])->where('id_predio', $h['id_predio'])->update(['anulada' => 0, 'updated_at' => now()]);
                }
                if (is_array($h['propietarios_antes'])) {
                    DB::table('predios_propietarios')->where('id_predio', $h['id_predio'])->delete();
                    foreach ($h['propietarios_antes'] as $pp) {
                        DB::table('predios_propietarios')->insert(['id_predio' => $h['id_predio'], 'id_propietario' => $pp['id_propietario'],
                            'jerarquia' => trim($pp['jerarquia']), 'created_at' => now(), 'updated_at' => now()]);
                    }
                }
            }
            if ($res->id_resolucion) {
                DB::table('resoluciones_predios')->where('id_resolucion', $res->id_resolucion)->delete();
                DB::table('resoluciones')->where('id', $res->id_resolucion)->delete();
            }
            // Si su archivo ya se eliminó de la lista, no vuelve a quedar pendiente (nadie la vería): queda eliminada, y si se
            // volvió a cargar en otro archivo, esa copia (que estaba como repetida) pasa a pendiente.
            $sinArchivo = DB::table('igac_cargues')->where('id', $res->id_cargue)->value('estado') === 'eliminado';
            DB::table('igac_resoluciones')->where('id', $idRes)->update([
                'estado' => $sinArchivo ? 'eliminada' : 'pendiente', 'id_resolucion' => null, 'id_usuario_revierte' => $idUsuario,
                'revertida_en' => now(), 'updated_at' => now(),
            ]);
            if ($sinArchivo) {
                $copia = DB::table('igac_resoluciones as r')->join('igac_cargues as c', 'c.id', '=', 'r.id_cargue')
                    ->where('r.resolucion', $res->resolucion)->where('r.estado', 'repetida')->where('c.estado', '<>', 'eliminado')->orderByDesc('r.id')->value('r.id');
                if ($copia) {
                    DB::table('igac_resoluciones')->where('id', $copia)->update(['estado' => 'pendiente', 'updated_at' => now()]);
                }
            }
            return true;
        });
    }

    /* ======================================================================== correcciones y bitácora (2026-12-17) */

    /** Deja constancia de quién hizo qué. Sin la tabla (script SQL sin correr) queda al menos en el log. */
    public static function bitacora($accion, array $detalle, $idUsuario, $idCargue = null, $idRes = null)
    {
        if (Schema::hasTable('igac_bitacora')) {
            DB::table('igac_bitacora')->insert([
                'id_cargue' => $idCargue, 'id_resolucion_igac' => $idRes, 'accion' => $accion,
                'detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE), 'id_usuario' => $idUsuario, 'created_at' => now(),
            ]);
        } else {
            \Illuminate\Support\Facades\Log::warning('IGAC (sin tabla igac_bitacora): ' . $accion, $detalle + ['usuario' => $idUsuario, 'cargue' => $idCargue, 'resolucion_igac' => $idRes]);
        }
    }

    /** Historial de una resolución (o de un cargue), el más reciente primero. */
    public static function historial($idRes)
    {
        if (!Schema::hasTable('igac_bitacora')) {
            return [];
        }
        return DB::table('igac_bitacora as b')->leftJoin('usuarios as u', 'u.id', '=', 'b.id_usuario')
            ->where('b.id_resolucion_igac', $idRes)->orderByDesc('b.id')
            ->select('b.accion', 'b.detalle', 'b.created_at', 'u.nombres', 'u.apellidos')->get()
            ->map(function ($b) {
                return ['accion' => $b->accion, 'detalle' => json_decode((string) $b->detalle, true), 'fecha' => (string) $b->created_at,
                        'usuario' => trim(($b->nombres ?? '') . ' ' . ($b->apellidos ?? ''))];
            })->all();
    }

    /** Asunto en una línea y del largo que cabe en la columna. */
    /** Fecha de la resolución: AAAA-MM-DD que exista y no sea futura. */
    public static function validarFecha($fecha)
    {
        $fecha = is_scalar($fecha) ? trim((string) $fecha) : '';
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $fecha > date('Y-m-d')) {
            throw new RuntimeException('La fecha de la resolución no es válida (no puede ser futura).');
        }
        return $fecha;
    }

    public static function limpiarAsunto($texto)
    {
        if (!is_scalar($texto) && $texto !== null) {
            throw new RuntimeException('El asunto no es válido.');
        }
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $texto)), 0, 200);
    }

    /**
     * Elimina una resolución que está por revisar (2026-12-29). No borra nada: queda "eliminada", con quién y cuándo. Una
     * aplicada no se elimina: ya cambió predios y primero hay que deshacerla.
     */
    public static function eliminarPendiente($idRes, $idUsuario)
    {
        return DB::transaction(function () use ($idRes, $idUsuario) {
            // Bloquea la fila: nadie la aplica mientras se elimina.
            $res = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idRes)->first(['id', 'id_cargue', 'resolucion', 'estado', 'asunto', 'fecha']);
            if (!$res) {
                throw new RuntimeException('La resolución no existe.');
            }
            if ($res->estado === 'aplicada') {
                throw new RuntimeException('La resolución ' . $res->resolucion . ' ya está aplicada: no se puede eliminar. Si hay que quitarla, primero deshágala.');
            }
            if ($res->estado !== 'pendiente') {
                throw new RuntimeException('La resolución ' . $res->resolucion . ' ya no está por revisar.');
            }
            self::marcarEliminadas([$res->resolucion]);
            self::bitacora('eliminar_resolucion', ['resolucion' => $res->resolucion, 'asunto' => $res->asunto, 'fecha' => $res->fecha], $idUsuario, $res->id_cargue, $res->id);
            return ['resolucion' => $res->resolucion];
        });
    }

    /** Elimina todas las que están por revisar de un archivo. Las aplicadas de ese archivo no se tocan. */
    public static function eliminarCargue($idCargue, $idUsuario)
    {
        return DB::transaction(function () use ($idCargue, $idUsuario) {
            $cargue = DB::table('igac_cargues')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idCargue)->first();
            if (!$cargue || $cargue->estado === 'eliminado') {
                throw new RuntimeException('El archivo no existe o ya se eliminó.');
            }
            $pendientes = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id_cargue', $idCargue)
                ->where('estado', 'pendiente')->pluck('resolucion')->all();
            if (!$pendientes) {
                throw new RuntimeException('El archivo ' . $cargue->archivo . ' no tiene resoluciones por revisar.');
            }
            self::marcarEliminadas($pendientes);
            self::bitacora('eliminar_archivo', ['archivo' => $cargue->archivo, 'cargado_el' => (string) $cargue->created_at,
                'resoluciones' => count($pendientes), 'numeros' => $pendientes], $idUsuario, $idCargue);
            return ['archivo' => $cargue->archivo, 'resoluciones' => count($pendientes)];
        });
    }

    /**
     * Marca como eliminadas las resoluciones con esos números, con sus copias reemplazadas: si no, al eliminar la que se
     * cargó de última volvería a salir la anterior. El archivo que se queda sin nada pasa a "eliminado".
     */
    private static function marcarEliminadas(array $numeros)
    {
        $cargues = [];
        foreach (array_chunk($numeros, 500) as $lote) {
            $filas = DB::table('igac_resoluciones')->whereIn('resolucion', $lote)->whereIn('estado', ['pendiente', 'reemplazada']);
            $cargues = array_merge($cargues, (clone $filas)->distinct()->pluck('id_cargue')->all());
            $filas->update(['estado' => 'eliminada', 'updated_at' => now()]);
        }
        foreach (array_unique($cargues) as $c) {
            if (!DB::table('igac_resoluciones')->where('id_cargue', $c)->whereIn('estado', ['pendiente', 'aplicada', 'repetida', 'reemplazada'])->exists()) {
                DB::table('igac_cargues')->where('id', $c)->update(['estado' => 'eliminado', 'updated_at' => now()]);
            }
        }
    }

    /** Resoluciones por revisar, de todos los archivos cargados, en el orden en que se expidieron (2026-12-29). */
    public static function porRevisar()
    {
        return self::ordenar(DB::table('igac_resoluciones as r')->join('igac_cargues as c', 'c.id', '=', 'r.id_cargue')
            ->where('r.estado', 'pendiente')->where('c.estado', 'listo')
            ->get(['r.id', 'r.id_cargue', 'r.resolucion', 'r.fecha', 'r.asunto', 'r.predios', 'r.pdf', 'c.archivo', 'c.created_at as cargado_el']));
    }

    /**
     * Qué pasó con un archivo recién cargado: cuántas quedaron por revisar, cuáles ya estaban aplicadas (no se listan) y
     * cuántas reemplazaron una copia anterior.
     */
    public static function resumenCargue($idCargue)
    {
        $cargue = DB::table('igac_cargues')->where('id', $idCargue)->first();
        if (!$cargue || $cargue->estado !== 'listo') {
            return null;
        }
        $suyas = DB::table('igac_resoluciones')->where('id_cargue', $idCargue);
        return [
            'archivo' => $cargue->archivo, 'lineas_malas' => (int) $cargue->lineas_malas,
            'por_revisar' => (clone $suyas)->where('estado', 'pendiente')->count(),
            'ya_aplicadas' => collect(self::ordenar((clone $suyas)->where('estado', 'repetida')->get(['resolucion'])))->pluck('resolucion')->all(),
            'reemplazo' => (clone $suyas)->where('estado', 'pendiente')->whereExists(function ($q) {
                $q->select(DB::raw(1))->from('igac_resoluciones as v')->whereColumn('v.resolucion', 'igac_resoluciones.resolucion')
                  ->whereColumn('v.id', '<', 'igac_resoluciones.id')->where('v.estado', 'reemplazada');
            })->count(),
        ];
    }

    /**
     * Pagos de cada predio, para mostrarlos al revisar una resolución (2026-12-29). Solo lee.
     *  - anio, fecha, valor, factura: el último pago registrado (el año más reciente pagado, el día y el valor de ese año).
     *  - anio_ficha: el último año pagado que tiene el predio, que puede ser más reciente que el último pago registrado.
     *  - historial: los últimos 5 años, del más reciente al más viejo, con su estado: pagado, debe, prescrito, anulada o
     *    sin_registro (el año no está en predios_pagos).
     */
    public static function pagosDe(array $ids)
    {
        $hasta = self::anioEnCurso();
        $vacio = [];
        foreach (range($hasta, $hasta - 4) as $a) {
            $vacio[$a] = ['anio' => $a, 'estado' => 'sin_registro', 'avaluo' => null, 'fecha' => null, 'valor' => null, 'exento' => false];
        }
        // Si un año tiene varias filas, manda la que dice cómo está hoy.
        $peso = ['sin_registro' => 0, 'anulada' => 1, 'prescrito' => 2, 'debe' => 3, 'pagado' => 4];
        $pagos = [];
        foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $ids)))), 500) as $lote) {
            foreach (DB::table('predios')->whereIn('id', $lote)->pluck('ultimo_anio_pago', 'id') as $id => $anio) {
                $pagos[(int) $id] = ['anio_ficha' => (int) $anio ?: null, 'anio' => null, 'fecha' => null, 'valor' => null, 'exento' => false, 'factura' => '', 'historial' => $vacio];
            }
            // En orden: el último que pasa por cada predio es el más reciente. (En una sola consulta con predios, SQL Server
            // tardaba 8 s con los 251 predios de la 864; así, 0,2.)
            foreach (DB::table('predios_pagos')->whereIn('id_predio', $lote)->orderBy('ultimo_anio')->orderBy('id')
                ->get(['id_predio', 'ultimo_anio', 'fecha_pago', 'valor_pago', 'factura_pago', 'pagado', 'anulada', 'prescrito', 'exencion', 'avaluo']) as $f) {
                $id = (int) $f->id_predio;
                $a = (int) $f->ultimo_anio;
                if (!isset($pagos[$id])) {
                    continue;
                }
                $estado = (int) $f->anulada !== 0 ? 'anulada' : ((int) $f->pagado !== 0 ? 'pagado' : ((int) $f->prescrito !== 0 ? 'prescrito' : 'debe'));
                // Los pagos viejos sin día quedaron con 1899 o 1900.
                $dia = $estado === 'pagado' ? substr((string) $f->fecha_pago, 0, 10) : '';
                $pago = ['fecha' => $dia > '1901' ? $dia : null, 'valor' => $estado === 'pagado' ? (float) $f->valor_pago : null,
                    'exento' => (int) $f->exencion !== 0];
                if ($estado === 'pagado') {
                    $pagos[$id] = ['anio' => $a, 'factura' => trim((string) $f->factura_pago)] + $pago + $pagos[$id];
                }
                if (isset($vacio[$a]) && $peso[$estado] >= $peso[$pagos[$id]['historial'][$a]['estado']]) {
                    $pagos[$id]['historial'][$a] = ['anio' => $a, 'estado' => $estado, 'avaluo' => (float) $f->avaluo] + $pago;
                }
            }
        }
        foreach ($pagos as $id => $p) {
            $pagos[$id]['historial'] = array_values($p['historial']);
        }
        return $pagos;
    }

    /**
     * Corrige el asunto y la fecha de una resolución. En una pendiente, antes de aplicarla; en una aplicada también
     * (la fecha se cambia además en la tabla resoluciones, que es la que ve el resto del sistema).
     */
    public static function guardarDatos($idRes, $idUsuario, $asunto, $fecha)
    {
        return DB::transaction(function () use ($idRes, $idUsuario, $asunto, $fecha) {
            $res = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idRes)->first();
            if (!$res || !in_array($res->estado, ['pendiente', 'aplicada'], true)) {
                throw new RuntimeException('Solo se corrigen resoluciones pendientes o aplicadas.');
            }
            $asunto = self::limpiarAsunto($asunto);
            if ($asunto === '') {
                throw new RuntimeException('El asunto no puede quedar vacío.');
            }
            $fecha = self::validarFecha($fecha);
            $antes = ['asunto' => $res->asunto, 'fecha' => $res->fecha ? substr((string) $res->fecha, 0, 10) : null];
            $despues = ['asunto' => $asunto, 'fecha' => $fecha];
            if ($antes == $despues) {
                return ['cambio' => false];
            }
            DB::table('igac_resoluciones')->where('id', $idRes)->update($despues + ['updated_at' => now()]);
            if ($res->estado === 'aplicada' && $res->id_resolucion && $antes['fecha'] !== $fecha) {
                DB::table('resoluciones')->where('id', $res->id_resolucion)->update(['fecha_resolucion' => $fecha, 'updated_at' => now()]);
            }
            self::bitacora('datos', ['antes' => $antes, 'despues' => $despues, 'estado' => $res->estado], $idUsuario, $res->id_cargue, $res->id);
            return ['cambio' => true];
        });
    }

    /** Campos del registro 1 (propietarios y datos del predio) que se pueden corregir antes de aplicar. */
    const CAMPOS_REGISTRO = [
        'nombre' => ['Nombre', 100], 'documento' => ['Documento', 12], 'direccion' => ['Dirección', 100],
        'destino' => ['Destino económico', 1], 'area_terreno' => ['Área de terreno (m²)', null], 'area_construida' => ['Área construida (m²)', null],
    ];

    /**
     * Corrige datos que vinieron mal en el archivo, solo en una resolución PENDIENTE (todavía no tocó ningún predio).
     * $cambios: [id_registro1 => [campo => valor]]. Queda en la bitácora con el valor anterior.
     */
    public static function corregirRegistro($idRes, $idUsuario, array $cambios)
    {
        return DB::transaction(function () use ($idRes, $idUsuario, $cambios) {
            $res = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $idRes)->first();
            if (!$res || $res->estado !== 'pendiente') {
                throw new RuntimeException('Los datos del archivo solo se corrigen antes de aplicar la resolución. Si ya está aplicada, deshágala primero.');
            }
            $hechos = [];
            foreach ($cambios as $idReg => $campos) {
                $reg = DB::table('igac_registro1')->where('id', (int) $idReg)->where('id_cargue', $res->id_cargue)
                    ->where('resolucion', $res->resolucion)->first();
                if (!$reg || !is_array($campos)) {
                    throw new RuntimeException('Uno de los registros no es de esta resolución.');
                }
                if ($reg->cancela_inscribe !== 'I') {
                    throw new RuntimeException('Solo se corrigen los registros que se inscriben: los que se cancelan no pasan a los predios.');
                }
                $fila = [];
                foreach ($campos as $c => $v) {
                    if (!isset(self::CAMPOS_REGISTRO[$c])) {
                        throw new RuntimeException('El campo ' . $c . ' no se puede corregir.');
                    }
                    list($nombre, $largo) = self::CAMPOS_REGISTRO[$c];
                    if (!is_scalar($v) && $v !== null) {
                        throw new RuntimeException($nombre . ' no es válido.');
                    }
                    $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
                    if ($largo === null) {
                        $v = str_replace(',', '.', $v);
                        if ($v === '' || !preg_match('/^\d+(\.\d+)?$/', $v) || (float) $v > 1000000000) {
                            throw new RuntimeException($nombre . ' debe ser un número entre 0 y 1.000.000.000.');
                        }
                        $v = round((float) $v, 2);
                    } elseif (mb_strlen($v) > $largo) {
                        throw new RuntimeException($nombre . ' admite hasta ' . $largo . ' caracteres.');
                    }
                    if ($c === 'documento' && $v !== '' && !preg_match('/^[0-9A-Za-z]+$/', $v)) {
                        throw new RuntimeException('El documento solo lleva números y letras, sin puntos ni espacios.');
                    }
                    if (in_array($c, ['nombre', 'direccion'], true) && $v === '') {
                        throw new RuntimeException($nombre . ' no puede quedar vacío.');
                    }
                    if ($c === 'destino') {
                        $v = mb_strtoupper($v);
                        if (!preg_match('/^[A-Z]$/', $v)) {
                            throw new RuntimeException('El destino económico es una letra (A, C, D...).');
                        }
                    }
                    if (self::distinto($c === 'area_terreno' || $c === 'area_construida' ? 'area_metros' : $c, $reg->$c, $v)) {
                        $fila[$c] = $v;
                    }
                }
                if ($fila) {
                    DB::table('igac_registro1')->where('id', $reg->id)->update($fila);
                    $hechos[] = ['registro' => (int) $reg->id, 'numero_predial' => $reg->numero_predial, 'cancela_inscribe' => $reg->cancela_inscribe,
                        'antes' => array_intersect_key((array) $reg, $fila), 'despues' => $fila];
                }
            }
            if ($hechos) {
                self::bitacora('archivo', ['cambios' => $hechos], $idUsuario, $res->id_cargue, $res->id);
            }
            return ['corregidos' => count($hechos)];
        });
    }

    /** Lo que trae el archivo para cada predio de la resolución, tal como se subió (y como esté corregido). */
    public static function archivoDe($res)
    {
        $out = [];
        foreach ([1, 2, 3] as $t) {
            $filas = DB::table('igac_registro' . $t)->where('id_cargue', $res->id_cargue)->where('resolucion', $res->resolucion)
                ->orderBy('numero_predial')->orderBy('cancela_inscribe')->orderBy('orden')->orderBy('linea')->get();
            foreach ($filas as $f) {
                $f = (array) $f;
                unset($f['id_cargue'], $f['resolucion'], $f['radicacion'], $f['tipo_tramite'], $f['clase_mutacion']);
                if ($t === 2 && isset($f['construcciones'])) {
                    $f['construcciones'] = json_decode((string) $f['construcciones'], true);
                }
                $out[$f['numero_predial']]['r' . $t][] = $f;
            }
        }
        return $out;
    }

    /** Lo que hizo una resolución aplicada, predio por predio: lo que había antes y lo que dejó (con nombres de propietarios). */
    public static function aplicadoDe($res)
    {
        if ($res->estado !== 'aplicada') {
            return null;
        }
        $hechos = json_decode((string) $res->cambios, true) ?: [];
        $ids = [];
        foreach ($hechos as $h) {
            foreach ((array) ($h['propietarios_antes'] ?? []) as $pp) {
                $ids[] = (int) $pp['id_propietario'];
            }
        }
        $nombres = $ids ? DB::table('propietarios')->whereIn('id', array_values(array_unique($ids)))->get(['id', 'nombre', 'identificacion'])->keyBy('id') : collect();
        foreach ($hechos as &$h) {
            if (is_array($h['propietarios_antes'] ?? null)) {
                $h['propietarios_antes'] = array_map(function ($pp) use ($nombres) {
                    $n = $nombres->get((int) $pp['id_propietario']);
                    return ['nombre' => $n ? $n->nombre : '(ya no existe)', 'identificacion' => $n ? trim($n->identificacion) : '', 'jerarquia' => trim($pp['jerarquia'])];
                }, $h['propietarios_antes']);
            }
        }
        return $hechos;
    }

    /* ======================================================================== año pagado en el predio de origen (2026-12-17) */

    /** Vigencias sin anular (anulada 0 o NULL). */
    private static function noAnulada($q)
    {
        return $q->where(function ($w) { $w->whereNull('anulada')->orWhere('anulada', 0); });
    }

    /**
     * Si TODOS los predios de origen pagaron con plata el año $anio (por defecto el en curso), devuelve ese año y de dónde
     * sale; si alguno no, null y en $motivo el porqué. No cuenta una exención ni un acuerdo de pago: son del dueño o de su
     * trato con la Alcaldía, no del terreno, y eso lo decide una persona. Con $hasta, solo pagos de esa fecha o antes
     * (al reconstruir lo ya aplicado: un pago del origen después de partirlo es por lo que le quedó).
     * La deuda la decide la vigencia en predios_pagos, no el campo "Último año pagado": un predio nuevo sin vigencia del
     * año en curso queda debiéndolo en cuanto alguien lo consulta.
     */
    public static function vigenciaCubierta(array $idsOrigen, $anio = null, $hasta = null, &$motivo = null)
    {
        $anio = (int) ($anio ?: date('Y'));
        $motivo = null;
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsOrigen))));
        if (!$ids) {
            $motivo = 'no se halló el predio de origen';
            return null;
        }
        $pagos = [];
        foreach ($ids as $id) {
            $codigo = trim((string) DB::table('predios')->where('id', $id)->value('codigo_predio'));
            $q = self::noAnulada(DB::table('predios_pagos')->where('id_predio', $id)->where('ultimo_anio', $anio)->where('pagado', '<>', 0));
            if ($hasta) {
                $q->where('fecha_pago', '<=', $hasta);
            }
            $f = $q->orderByDesc('valor_pago')->orderByDesc('id')->first(['id', 'factura_pago', 'fecha_pago', 'valor_pago', 'exencion', 'acuerdo']);
            if (!$f) {
                $motivo = 'el predio de origen ' . $codigo . ' no tiene ' . $anio . ' pagado' . ($hasta ? ' antes de aplicar la resolución' : '');
                return null;
            }
            if ((int) $f->exencion !== 0 || (int) $f->acuerdo !== 0 || (float) $f->valor_pago <= 0) {
                $motivo = 'el predio de origen ' . $codigo . ' tiene ' . $anio . ' saldado por ' . ((int) $f->exencion !== 0 ? 'exención' : ((int) $f->acuerdo !== 0 ? 'acuerdo de pago' : 'un pago en $0'))
                    . ': el predio nuevo no lo hereda solo, decídalo a mano';
                return null;
            }
            $pagos[] = ['id_predio' => $id, 'codigo_predio' => $codigo, 'id_pago' => (int) $f->id, 'factura' => trim((string) $f->factura_pago),
                'fecha_pago' => substr((string) $f->fecha_pago, 0, 10), 'valor' => (float) $f->valor_pago];
        }
        return ['anio' => $anio, 'origen' => $pagos];
    }

    /** "código (factura N del AAAA-MM-DD)" de cada predio de origen, para descripciones y mensajes. */
    public static function textoPagoOrigen(array $cubierta)
    {
        return implode(', ', array_map(function ($o) {
            return $o['codigo_predio'] . ' (' . ($o['factura'] !== '' ? 'factura ' . $o['factura'] : 'sin factura') . ($o['fecha_pago'] !== '' ? ' del ' . $o['fecha_pago'] : '') . ')';
        }, $cubierta['origen']));
    }

    /** Pesos sin decimales para los mensajes. */
    private static function pesos($v)
    {
        return '$' . number_format((float) $v, 0, ',', '.');
    }

    /**
     * Cómo está la vigencia $anio de un predio:
     *  - sin_fila;
     *  - pendiente_sin_pago: la que deja el cálculo al consultar el predio, intacta (sin factura impresa, pago, banco,
     *    exención, acuerdo, prescripción, notas, abonos ni pagos registrados de ese año);
     *  - pagada;
     *  - otra (cualquier otra cosa: se revisa a mano).
     * Con $bloquear, bajo UPDLOCK y HOLDLOCK (también cubre "no hay fila", para que nadie la cree mientras tanto).
     */
    public static function estadoVigencia($idPredio, $anio, $bloquear = false)
    {
        $q = DB::table('predios_pagos');
        if ($bloquear) {
            $q->lock('WITH(UPDLOCK, HOLDLOCK)');
        }
        $filas = self::noAnulada($q->where('id_predio', $idPredio)->where('ultimo_anio', $anio))->orderBy('id')->get();
        if ($filas->isEmpty()) {
            return ['tipo' => 'sin_fila', 'fila' => null, 'texto' => 'sin vigencia ' . $anio];
        }
        $f = $filas->first();
        $factura = trim((string) $f->factura_pago);
        if ($filas->count() > 1) {
            return ['tipo' => 'otra', 'fila' => $f, 'texto' => $filas->count() . ' vigencias ' . $anio];
        }
        if ((int) $f->pagado !== 0) {
            return ['tipo' => 'pagada', 'fila' => $f, 'texto' => $anio . ' ya pagado' . ((float) $f->valor_pago > 0 ? ' con ' . self::pesos($f->valor_pago) : ' en $0')
                . ($factura !== '' ? ' factura ' . $factura : '')];
        }
        if ($factura !== '') {
            return ['tipo' => 'otra', 'fila' => $f, 'texto' => $anio . ' pendiente con la factura ' . $factura . ' ya generada: si la pagan en el banco, el pago debe entrar a esa vigencia (revisar a mano)'];
        }
        $movimientos = [];
        if ((float) $f->valor_pago != 0 || $f->fecha_pago !== null || $f->id_banco !== null) {
            $movimientos[] = 'pago';
        }
        if ((int) $f->exencion !== 0 || (int) $f->acuerdo !== 0 || (int) $f->prescrito !== 0) {
            $movimientos[] = 'exención, acuerdo o prescripción';
        }
        if (Schema::hasTable('notas') && DB::table('notas')->where('id_predio_pago', $f->id)->exists()) {
            $movimientos[] = 'nota';
        }
        if (Schema::hasTable('predios_abonos') && DB::table('predios_abonos')->where('id_predio', $idPredio)->where('anio_abono', $anio)->exists()) {
            $movimientos[] = 'abono';
        }
        if (Schema::hasTable('pagos') && DB::table('pagos')->where('id_predio', $idPredio)->where('anio_pago', $anio)->exists()) {
            $movimientos[] = 'pago registrado';
        }
        if (Schema::hasTable('predios_acuerdos_pago_detalle') && Schema::hasColumn('predios_acuerdos_pago_detalle', 'id_predio_pago')
            && DB::table('predios_acuerdos_pago_detalle')->where('id_predio_pago', $f->id)->exists()) {
            $movimientos[] = 'acuerdo de pago';
        }
        if ($movimientos) {
            return ['tipo' => 'otra', 'fila' => $f, 'texto' => $anio . ' pendiente con ' . implode(', ', $movimientos) . ' (revisar a mano)'];
        }
        return ['tipo' => 'pendiente_sin_pago', 'fila' => $f, 'texto' => $anio . ' pendiente ' . self::pesos($f->total_calculo) . ' sin factura'];
    }

    /**
     * Deja la vigencia $cubierta['anio'] del predio nuevo pagada en $0, sin banco ni factura: la crea si no existe; si
     * existe la pendiente que dejó el cálculo al consultar el predio (estadoVigencia: pendiente_sin_pago), la borra y crea
     * la pagada en su lugar (queda como si nadie lo hubiera consultado; se guarda lo que tenía). Así no se modifica
     * ninguna fila de predios_pagos. Sin banco no entra en los informes de recaudo que cruzan con los bancos.
     * Cualquier otra situación no se toca: se lanza. Devuelve lo hecho, para guardarlo en la resolución (Deshacer lo usa).
     */
    public static function cubrirVigencia($idPredio, array $cubierta, $idUsuario, $bloquear = true)
    {
        $anio = (int) $cubierta['anio'];
        // Al aplicar, el predio acaba de crearse en la misma transacción: nadie más puede tener vigencias suyas.
        $estado = self::estadoVigencia($idPredio, $anio, $bloquear);
        $hoy = now()->startOfDay();
        $hecho = ['anio' => $anio, 'origen' => $cubierta['origen'], 'fecha' => $hoy->format('Y-m-d')];
        if ($estado['tipo'] === 'pendiente_sin_pago') {
            $f = $estado['fila'];
            $borradas = DB::table('predios_pagos')->where('id', $f->id)->where('pagado', 0)->delete();
            if ($borradas !== 1) {
                throw new RuntimeException('La vigencia ' . $anio . ' pendiente del predio ' . $idPredio . ' cambió mientras se reparaba. Vuelva a correr la revisión.');
            }
            $hecho['reemplazo'] = ['id_pago' => (int) $f->id, 'total_calculo' => (float) $f->total_calculo, 'avaluo' => (float) $f->avaluo,
                'tarifa' => (float) $f->tarifa, 'id_usuario' => $f->id_usuario, 'creada' => (string) $f->created_at];
        } elseif ($estado['tipo'] !== 'sin_fila') {
            $codigo = trim((string) DB::table('predios')->where('id', $idPredio)->value('codigo_predio'));
            throw new RuntimeException('El predio ' . $codigo . ' tiene ' . $estado['texto'] . ': no se toca.');
        }
        $hecho['id_pago'] = self::filaEnCero($idPredio, $anio, $idUsuario);
        $hecho['accion'] = isset($hecho['reemplazo']) ? 'reemplazada' : 'creada';
        return $hecho;
    }

    /** Inserta la vigencia $anio del predio pagada en $0, sin banco ni factura, y devuelve su id. */
    private static function filaEnCero($idPredio, $anio, $idUsuario)
    {
        $id = (int) DB::table('predios_pagos')->insertGetId([
            'id_predio' => $idPredio, 'ultimo_anio' => $anio, 'valor_pago' => 0, 'fecha_pago' => now()->startOfDay(),
            'avaluo' => (float) DB::table('predios')->where('id', $idPredio)->value('avaluo'),
            'pagado' => -1, 'anulada' => 0, 'exencion' => 0, 'prescrito' => 0, 'acuerdo' => 0,
            'id_usuario' => $idUsuario, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Comprobación: la fila quedó como se pidió (un disparador o un id perdido no deben pasar callados).
        $ok = $id > 0 ? DB::table('predios_pagos')->where('id', $id)->first() : null;
        if (!$ok || (int) $ok->id_predio !== (int) $idPredio || (int) $ok->ultimo_anio !== (int) $anio || (int) $ok->pagado !== -1 || (float) $ok->valor_pago != 0) {
            throw new RuntimeException('No se pudo dejar la vigencia ' . $anio . ' del predio ' . $idPredio . ' pagada en $0. No se cambió nada.');
        }
        return $id;
    }

    /**
     * Ids de las vigencias que dejó la resolución en un predio nuevo (las pagadas en $0 y las liquidadas), si siguen tal
     * cual, para borrarlas con el predio al deshacer. Si alguien tocó una (factura, pago, abono, nota, acuerdo...), se
     * lanza: no se deshace. Que alguien haya consultado el predio no cuenta: el cálculo solo les pone la mora al día.
     */
    private static function vigenciasPropiasIntactas(array $h)
    {
        $ids = [];
        $cambio = function ($anio) use ($h) {
            throw new RuntimeException('La vigencia ' . $anio . ' del predio nuevo ' . $h['numero_predial'] . ' cambió después de aplicar la resolución. Revísela a mano.');
        };
        $v = $h['vigencia_cubierta'] ?? null;
        $enCero = $h['vigencias']['en_cero'] ?? [];
        if ($v && in_array($v['accion'] ?? '', ['creada', 'reemplazada'], true)) {
            $enCero[] = $v;
        }
        foreach ($enCero as $v) {
            $f = DB::table('predios_pagos')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $v['id_pago'])->first();
            if (!$f) {
                continue;
            }
            if ((int) $f->id_predio !== (int) $h['id_predio'] || (int) $f->pagado === 0 || (float) $f->valor_pago != 0 || (int) $f->anulada !== 0
                || $f->id_banco !== null || trim((string) $f->factura_pago) !== ''
                || (Schema::hasTable('notas') && DB::table('notas')->where('id_predio_pago', $f->id)->exists())) {
                $cambio($v['anio']);
            }
            $ids[] = (int) $f->id;
        }
        foreach ($h['vigencias']['creadas'] ?? [] as $v) {
            $e = self::estadoVigencia($h['id_predio'], $v['anio'], true);
            if ($e['tipo'] === 'sin_fila') {
                continue;
            }
            // Una etapa de Gestión Predial (investigación, determinación...) también es un movimiento.
            if ($e['tipo'] !== 'pendiente_sin_pago' || (int) ($e['fila']->estado_moroso ?? 0) !== 0) {
                $cambio($v['anio']);
            }
            $ids[] = (int) $e['fila']->id;
        }
        return $ids;
    }

    /* ======================================================================== buscar un predio en las resoluciones (2026-12-22) */

    /**
     * En qué resoluciones aplicadas está un predio: por código predial (o parte), código anterior o matrícula. Para responder
     * cuándo se canceló, cuándo nació o qué le cambió una resolución. Una fila por resolución y predio.
     */
    public static function buscarPredioEnResoluciones($texto, $tope = 60)
    {
        $texto = is_scalar($texto) ? trim((string) $texto) : '';
        $numero = preg_replace('/[\s.\-]/', '', $texto);
        if (strlen($numero) < 4 || strlen($numero) > 30 || !preg_match('/^[0-9A-Za-z\-]+$/', $numero)) {
            throw new RuntimeException('Escriba el código del predio, el código anterior o la matrícula (al menos 4 números).');
        }
        $como = '%' . $numero . '%';
        // La matrícula se compara sin guion (074-12345 o 07412345). Un código de 15 o más números no puede ser matrícula.
        $matricula = strlen($numero) < 15 ? " OR REPLACE(REPLACE(matricula, '-', ''), ' ', '') LIKE ?" : '';
        $hallados = DB::select("
            SELECT TOP " . ((int) $tope + 1) . " r.id, r.resolucion, r.fecha, r.asunto, r.estado, r.aplicada_en, r.pdf, x.numero_predial
              FROM (SELECT id_cargue, resolucion, numero_predial FROM igac_registro1 WHERE numero_predial LIKE ? OR predial_anterior LIKE ?
                    UNION SELECT id_cargue, resolucion, numero_predial FROM igac_registro2 WHERE numero_predial LIKE ? OR predial_anterior LIKE ?$matricula) x
              JOIN igac_resoluciones r ON r.id_cargue = x.id_cargue AND r.resolucion = x.resolucion AND r.estado = 'aplicada'
             ORDER BY r.fecha DESC, r.id DESC, x.numero_predial",
            array_merge([$como, $como, $como, $como], $matricula !== '' ? [$como] : []));
        $hayMas = count($hallados) > $tope;
        $out = [];
        $reg = [];
        foreach (array_slice($hallados, 0, $tope) as $h) {
            if (!isset($reg[$h->id])) {
                // Todo lo que hace esa resolución, para decir de dónde viene y a cuáles pasó.
                $res = DB::table('igac_resoluciones')->where('id', $h->id)->first(['id_cargue', 'resolucion']);
                $reg[$h->id] = ['r1' => [], 'mat' => []];
                foreach (DB::table('igac_registro1')->where('id_cargue', $res->id_cargue)->where('resolucion', $res->resolucion)
                    ->groupBy('numero_predial', 'cancela_inscribe')->get([DB::raw('numero_predial, cancela_inscribe, MAX(predial_anterior) AS anterior')]) as $x) {
                    $reg[$h->id]['r1'][$x->numero_predial][trim($x->cancela_inscribe)] = trim((string) $x->anterior);
                }
                foreach (DB::table('igac_registro2')->where('id_cargue', $res->id_cargue)->where('resolucion', $res->resolucion)->orderBy('cancela_inscribe')->get(['numero_predial', 'matricula']) as $x) {
                    $reg[$h->id]['mat'][$x->numero_predial] = trim((string) $x->matricula);
                }
            }
            $todos = $reg[$h->id]['r1'];
            $que = function ($ci) { return isset($ci['C'], $ci['I']) ? 'cambio' : (isset($ci['I']) ? 'nuevo' : (isset($ci['C']) ? 'cancela' : 'informativo')); };
            $accion = $que($todos[$h->numero_predial] ?? []);
            $contra = $accion === 'cancela' ? 'nuevo' : ($accion === 'nuevo' ? 'cancela' : null);
            $relacion = [];
            foreach ($contra ? $todos : [] as $n => $ci) {
                if ($que($ci) === $contra) {
                    $relacion[] = (string) $n;
                }
            }
            $mio = $todos[$h->numero_predial] ?? [];
            $out[] = ['id' => (int) $h->id, 'resolucion' => $h->resolucion, 'fecha' => $h->fecha, 'asunto' => $h->asunto, 'estado' => $h->estado,
                'aplicada_en' => $h->aplicada_en, 'pdf' => (bool) $h->pdf, 'numero_predial' => $h->numero_predial, 'accion' => $accion,
                'anterior' => $mio['I'] ?? ($mio['C'] ?? null), 'matricula' => $reg[$h->id]['mat'][$h->numero_predial] ?? null, 'relacion' => $relacion];
        }
        return ['filas' => $out, 'hay_mas' => $hayMas];
    }

    /**
     * De qué predios salió un predio creado por una resolución aplicada antes de guardar el origen: los que la misma
     * resolución cancela o cambia; si no hay, el del código anterior del archivo, sin contar predios creados por otra
     * resolución (serían hermanos, no la madre).
     */
    private static function origenDeAplicado($res, array $h, array $hechos)
    {
        $ids = [];
        foreach ($hechos as $o) {
            if (!empty($o['id_predio']) && empty($o['creado']) && in_array($o['accion'] ?? '', ['cancela', 'cambio'], true)) {
                $ids[] = (int) $o['id_predio'];
            }
        }
        if ($ids) {
            return $ids;
        }
        $ant = DB::table('igac_registro1')->where('id_cargue', $res->id_cargue)->where('resolucion', $res->resolucion)
            ->where('numero_predial', $h['numero_predial'])->where('cancela_inscribe', 'I')->value('predial_anterior');
        if ($ant === null || trim($ant, '0 ') === '') {
            return [];
        }
        $creados = self::creadosPorResoluciones();
        $candidatos = DB::table('predios')->where(function ($q) use ($ant) {
            $q->where('codigo_predio', trim($ant))->orWhere('codigo_predio_anterior', trim($ant));
        })->orderByDesc('id')->pluck('id')->map(function ($x) { return (int) $x; })->all();
        $candidatos = array_values(array_diff($candidatos, $creados));
        return count($candidatos) === 1 ? $candidatos : [];
    }

    /** Ids de todos los predios que crearon resoluciones aplicadas. */
    private static function creadosPorResoluciones()
    {
        $ids = [];
        foreach (DB::table('igac_resoluciones')->where('estado', 'aplicada')->pluck('cambios') as $c) {
            foreach (json_decode((string) $c, true) ?: [] as $h) {
                if (!empty($h['creado']) && !empty($h['id_predio'])) {
                    $ids[] = (int) $h['id_predio'];
                }
            }
        }
        return $ids;
    }

    /**
     * Predios creados por resoluciones aplicadas ANTES de este arreglo (lo guardado no trae "origen": las de después ya
     * decidieron al aplicar, con la casilla) cuyo predio de origen pagó $anio y que pueden haber quedado debiéndolo.
     * SOLO LEE. Cada fila dice qué haría la reparación: crear o reemplazar la vigencia, nada y por qué, o ya reparado.
     */
    public static function reparacionPendiente($anio = null)
    {
        $anio = (int) ($anio ?: date('Y'));
        $lista = [];
        foreach (DB::table('igac_resoluciones')->where('estado', 'aplicada')->orderBy('aplicada_en')->orderBy('id')->get() as $res) {
            $hechos = json_decode((string) $res->cambios, true) ?: [];
            foreach ($hechos as $i => $h) {
                if (empty($h['creado']) || empty($h['id_predio'])) {
                    continue;
                }
                $predio = DB::table('predios')->where('id', $h['id_predio'])->first(['id', 'codigo_predio', 'ultimo_anio_pago', 'estado']);
                if (!$predio) {
                    continue;
                }
                $fila = ['id_res' => (int) $res->id, 'resolucion' => $res->resolucion, 'indice' => $i, 'id_predio' => (int) $predio->id,
                    'codigo' => trim($predio->codigo_predio), 'cubierta' => null];
                if (!empty($h['vigencia_cubierta'])) {
                    $lista[] = $fila + ['accion' => 'hecho', 'texto' => ($h['vigencia_cubierta']['anio'] ?? '') . ' ya dado por pagado (id_pago ' . ($h['vigencia_cubierta']['id_pago'] ?? '') . ')'];
                    continue;
                }
                if (array_key_exists('origen', $h)) {
                    continue;   // aplicada con el código nuevo: quien aplicó ya decidió
                }
                if ((int) $predio->estado !== 1) {
                    $lista[] = $fila + ['accion' => 'nada', 'texto' => 'el predio ya no está activo (revisar a mano)'];
                    continue;
                }
                $motivo = null;
                $cubierta = self::vigenciaCubierta(self::origenDeAplicado($res, $h, $hechos), $anio, $res->aplicada_en, $motivo);
                $fila['cubierta'] = $cubierta;
                if (!$cubierta) {
                    $lista[] = $fila + ['accion' => 'nada', 'texto' => $motivo];
                    continue;
                }
                $estado = self::estadoVigencia($predio->id, $anio);
                if (!in_array($estado['tipo'], ['sin_fila', 'pendiente_sin_pago'], true)) {
                    $texto = $estado['texto'] . ($estado['tipo'] === 'pagada' && (float) $estado['fila']->valor_pago > 0 ? ' (posible doble pago: lo decide la Alcaldía)' : '');
                    $lista[] = $fila + ['accion' => 'nada', 'texto' => $texto];
                } elseif ((int) $predio->ultimo_anio_pago < $anio) {
                    $lista[] = $fila + ['accion' => 'nada', 'texto' => 'su último año pagado es ' . $predio->ultimo_anio_pago . ' (revisar a mano)'];
                } else {
                    $lista[] = $fila + ['accion' => $estado['tipo'] === 'sin_fila' ? 'crear' : 'reemplazar', 'texto' => $estado['texto']];
                }
            }
        }
        return $lista;
    }

    /**
     * Aplica la reparación (todo o nada): deja pagada en $0 la vigencia $anio de los predios que reparacionPendiente marca
     * para crear o reemplazar, lo anota en la resolución (para que Deshacer lo tenga en cuenta) y en la bitácora.
     * $solo: ids de predio a los que se limita (lo revisado); $esperado: cuántos deben ser, o no escribe nada.
     */
    public static function repararVigencias($anio = null, $idUsuario = null, array $solo = null, $esperado = null)
    {
        $anio = (int) ($anio ?: date('Y'));
        return DB::transaction(function () use ($anio, $idUsuario, $solo, $esperado) {
            $porHacer = array_values(array_filter(self::reparacionPendiente($anio), function ($c) use ($solo) {
                return in_array($c['accion'], ['crear', 'reemplazar'], true) && ($solo === null || in_array($c['id_predio'], $solo, true));
            }));
            if ($esperado !== null && count($porHacer) !== (int) $esperado) {
                throw new RuntimeException('Se esperaban ' . $esperado . ' predios por reparar y hay ' . count($porHacer) . '. Vuelva a correr la revisión.');
            }
            $hechas = [];
            foreach ($porHacer as $c) {
                $res = DB::table('igac_resoluciones')->lock('WITH(UPDLOCK, ROWLOCK)')->where('id', $c['id_res'])->first();
                $hechos = json_decode((string) $res->cambios, true) ?: [];
                $h = $hechos[$c['indice']] ?? null;
                if ($res->estado !== 'aplicada' || !$h || (int) $h['id_predio'] !== $c['id_predio'] || !empty($h['vigencia_cubierta'])) {
                    throw new RuntimeException('La resolución ' . $c['resolucion'] . ' cambió mientras se reparaba. Vuelva a correr la revisión.');
                }
                $hecho = self::cubrirVigencia($c['id_predio'], $c['cubierta'], $idUsuario) + ['reparada' => now()->format('Y-m-d H:i:s')];
                $hechos[$c['indice']]['vigencia_cubierta'] = $hecho;
                $json = json_encode($hechos, JSON_UNESCAPED_UNICODE);
                if ($json === false) {
                    throw new RuntimeException('No se pudo guardar lo hecho en la resolución ' . $c['resolucion'] . '.');
                }
                DB::table('igac_resoluciones')->where('id', $res->id)->update(['cambios' => $json, 'updated_at' => now()]);
                self::bitacora('vigencia', ['predio' => $c['codigo'], 'id_predio' => $c['id_predio'], 'anio' => $anio, 'accion' => $hecho['accion'],
                    'id_pago' => $hecho['id_pago'], 'reemplazo' => $hecho['reemplazo'] ?? null, 'origen' => self::textoPagoOrigen($c['cubierta'])],
                    $idUsuario, $res->id_cargue, $res->id);
                $hechas[] = $c + ['hecho' => $hecho];
            }
            return $hechas;
        });
    }
}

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
 *  - solo I -> predio nuevo: se crea (la tarifa y el último año pagado los pone quien aplica).
 *  - solo C -> el predio se cancela (estado 0, como Anular predio).
 *
 * El avalúo de los predios que ya existen NO se cambia: el registro I trae el avalúo de la vigencia siguiente y
 * los registros 3 traen los avalúos por vigencia; qué hacer con ellos (reliquidar vigencias sin pagar) lo decide
 * la Secretaría. Se guardan y se muestran.
 *
 * Cada aplicación guarda lo que había antes (columna cambios) para poder deshacerla.
 */
class ResolucionesIgac
{
    const TAMANO_LOTE = 40;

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
                $yaEsta = DB::table('igac_resoluciones')->where('resolucion', $g->resolucion)
                    ->where('id_cargue', '<>', $idCargue)->where('estado', 'aplicada')->exists();
                $heredado = [];
                if (!$yaEsta) {
                    $viejas = DB::table('igac_resoluciones')->where('resolucion', $g->resolucion)->where('id_cargue', '<>', $idCargue)
                        ->where('estado', 'pendiente')->orderByDesc('id')->get();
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
                    if ($viejas->isNotEmpty()) {
                        DB::table('igac_resoluciones')->whereIn('id', $viejas->pluck('id')->all())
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

    /** Guarda el PDF de una resolución (el nombre trae el número: 15-516-000642-2026.pdf) y toma la fecha. */
    public static function guardarPdf($idCargue, $nombre, $contenido)
    {
        if (!preg_match('/(\d{2}-\d{3}-\d{6}-\d{4})\.pdf$/i', (string) $nombre, $m)) {
            return ['ok' => false, 'mensaje' => 'El nombre no trae el número de la resolución: ' . $nombre];
        }
        if (substr((string) $contenido, 0, 5) !== '%PDF-') {
            return ['ok' => false, 'mensaje' => 'No es un PDF: ' . $nombre];
        }
        $numero = $m[1];
        $res = DB::table('igac_resoluciones')->where('id_cargue', $idCargue)->where('resolucion', $numero)->first();
        if (!$res) {
            return ['ok' => false, 'mensaje' => 'La resolución ' . $numero . ' no está en el archivo cargado.'];
        }
        $carpeta = self::carpetaPdf($idCargue);
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0775, true);
        }
        file_put_contents($carpeta . '/' . $numero . '.pdf', $contenido);
        $datos = LectorTxt::fechaDelPdf($contenido);
        $cambios = ['pdf' => $numero . '.pdf', 'updated_at' => now()];
        if ($datos['fecha'] && $res->estado !== 'aplicada') {
            $cambios['fecha'] = $datos['fecha'];
        }
        if ($datos['asunto']) {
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

        $anioActual = (int) date('Y');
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
                    // El avalúo no se cambia: es una nota, no un aviso que frene la aplicación.
                    $anio = (string) $anioActual;
                    if (isset($avaluos[$anio]) && abs($avaluos[$anio]['avaluo'] - (float) $actual->avaluo) >= 1) {
                        $p['nota_avaluo'] = 'Avalúo ' . $anio . ' según el IGAC: $' . number_format($avaluos[$anio]['avaluo'], 0, ',', '.')
                            . ' (en el sistema: $' . number_format((float) $actual->avaluo, 0, ',', '.') . '). No se cambia hasta que la Secretaría decida cómo reliquidar.';
                    }
                }
            }
            $p['cambia_propietarios'] = in_array($p['accion'], ['cambio', 'nuevo'], true)
                && self::firmaPropietarios($p['propietarios_antes']) !== self::firmaPropietarios($p['propietarios_despues']);
            $predios[] = $p;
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

        // Orden: si una resolución anterior del mismo cargue (sin aplicar) toca uno de estos predios, va primero.
        if ($res->estado === 'pendiente') {
            $miClave = self::claveOrden($res->resolucion);
            $otras = DB::table('igac_resoluciones')->where('id_cargue', $res->id_cargue)->where('estado', 'pendiente')
                ->where('id', '<>', $res->id)->pluck('resolucion')->filter(function ($n) use ($miClave) {
                    return strcmp(self::claveOrden($n), $miClave) < 0;
                })->values()->all();
            if ($otras) {
                // Por bloques: SQL Server no acepta más de 2.100 parámetros en una consulta.
                $tocan = [];
                foreach ($numeros->chunk(500) as $bloque) {
                    $hallados = DB::table('igac_registro1')->where('id_cargue', $res->id_cargue)
                        ->whereIn('numero_predial', $bloque->values()->all())->distinct()->pluck('resolucion')->all();
                    $tocan = array_merge($tocan, array_intersect($hallados, $otras));
                }
                $tocan = array_values(array_unique($tocan));
                foreach (self::ordenar(array_map(function ($n) { return ['resolucion' => $n]; }, $tocan)) as $x) {
                    $problemas[] = 'Primero hay que aplicar la resolución ' . $x['resolucion'] . ', que toca uno de estos predios.';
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
            'tiene_avisos' => collect($predios)->contains(function ($p) { return count($p['avisos']) > 0; }),
        ];
    }

    private static function firmaPropietarios($lista)
    {
        return implode('|', array_map(function ($p) {
            return ltrim(trim((string) $p['identificacion']), '0') . '~' . self::nombreComparable($p['nombre']);
        }, $lista));
    }

    /* ======================================================================== aplicar / deshacer */

    /**
     * Aplica la resolución. $datos: ['fecha' => 'AAAA-MM-DD', 'nuevos' => [numero_predial => ['tarifa_actual' =>, 'ultimo_anio_pago' =>, 'id_zona' =>]]].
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
            $fecha = $datos['fecha'] ?? $res->fecha;
            if (!$fecha || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $fecha)) {
                throw new RuntimeException('Falta la fecha de la resolución (se toma del PDF o se escribe).');
            }

            $idResolucion = DB::table('resoluciones')->insertGetId([
                'numero_resolucion' => $res->resolucion, 'fecha_resolucion' => $fecha, 'firma_resolucion' => 'IGAC',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $registro = [];
            foreach ($plan['predios'] as $p) {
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
                    $ultimo = $extra['ultimo_anio_pago'] ?? null;
                    if (!is_numeric($tarifa) || (float) $tarifa <= 0 || !preg_match('/^\d{4}$/', (string) $ultimo)) {
                        throw new RuntimeException('Para el predio nuevo ' . $p['numero_predial'] . ' falta la tarifa (por mil) o el último año pagado.');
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
                    $hecho['campos_despues'] = $fila;
                    self::ponerPropietarios($idPredio, $p['propietarios_despues'], $fila['direccion'] ?? '');
                    $hecho['vinculos_despues'] = self::vinculos($idPredio);
                    $descripcion = 'Predio nuevo ' . $p['numero_predial'];
                } else {
                    $idPredio = $p['id_predio'];
                    if (!$idPredio) {
                        $registro[] = $hecho;
                        continue;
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
            DB::table('igac_resoluciones')->where('id', $idRes)->update([
                'estado' => 'aplicada', 'fecha' => $fecha, 'id_resolucion' => $idResolucion,
                'cambios' => json_encode($registro, JSON_UNESCAPED_UNICODE), 'id_usuario' => $idUsuario,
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
    public static function usosDelPredio($idPredio, $idResolucion = null)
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
                if (DB::table($t)->where('id_predio', $idPredio)->exists()) {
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
                if ($h['creado']) {
                    $usos = self::usosDelPredio($h['id_predio'], $res->id_resolucion);
                    if ($usos) {
                        throw new RuntimeException('El predio nuevo ' . $h['numero_predial'] . ' ya tiene movimientos (' . implode(', ', $usos) . '): no se puede borrar.');
                    }
                }
                $aDeshacer[] = $h;
            }

            // 2) Escribir.
            foreach ($aDeshacer as $h) {
                if ($h['creado']) {
                    DB::table('predios_propietarios')->where('id_predio', $h['id_predio'])->delete();
                    DB::table('resoluciones_predios')->where('id_predio', $h['id_predio'])->where('id_resolucion', $res->id_resolucion)->delete();
                    DB::table('predios')->where('id', $h['id_predio'])->delete();
                    continue;
                }
                if ($h['campos_antes']) {
                    DB::table('predios')->where('id', $h['id_predio'])->update($h['campos_antes'] + ['updated_at' => now()]);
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
            DB::table('igac_resoluciones')->where('id', $idRes)->update([
                'estado' => 'pendiente', 'id_resolucion' => null, 'id_usuario_revierte' => $idUsuario,
                'revertida_en' => now(), 'updated_at' => now(),
            ]);
            return true;
        });
    }
}

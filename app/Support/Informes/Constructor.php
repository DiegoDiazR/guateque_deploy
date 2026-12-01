<?php

namespace App\Support\Informes;

use Illuminate\Support\Facades\DB;

/**
 * EL CONSTRUCTOR DEL INFORME GENERAL (2026-11-30).
 *
 * Recibe la configuración que arma la pantalla y hace dos cosas, siempre en este orden:
 *
 *   1. VALIDAR contra el catálogo (Catalogo). La configuración solo trae CLAVES del catálogo y valores:
 *      la fuente, las claves de columna, las claves de filtro con su valor y la clave de orden. Una clave
 *      que no está en el catálogo o un valor del tipo equivocado se rechazan (InformeException).
 *   2. ARMAR el SQL con las expresiones del catálogo, que son constantes del servidor. Todo valor de la
 *      persona va como parámetro "?"; al texto SQL solo llegan esas constantes y los marcadores.
 *
 * La configuración:
 *
 *   { "fuente":   "predios" | "vigencias",
 *     "agrupar":  "" | "<clave de una columna que se puede agrupar>",
 *     "filtros":  [ { "c": "<clave>", "v": <valor> }, ... ],
 *     "columnas": [ "<clave>", ... ],
 *     "orden":    { "c": "<clave>", "d": "asc" | "desc" } }
 *
 * El valor de cada filtro, según su tipo:
 *   texto   "palabras"                 (cada palabra, sin distinguir tildes ni mayúsculas)
 *   lista   [valor, ...]               (alguno de estos)
 *   entero  [desde | null, hasta | null]
 *   dinero  [desde | null, hasta | null]
 *   fecha   ["AAAA-MM-DD" | null, "AAAA-MM-DD" | null]
 *   sino    true | false
 *
 * Agrupado: una fila por cada valor de la columna elegida, con la cantidad de filas y la suma de las
 * columnas de valores que se pidan.
 *
 * Solo lee. No escribe en la base ni toca los cálculos del impuesto.
 */
class Constructor
{
    const CLAVE_CANTIDAD = 'cantidad';

    /** La fuente del catálogo. */
    private $fuente;
    private $claveFuente;
    /** Columnas de salida: [['c', 't', 'tipo', 'suma', 'ancho', 'alias'], ...]. */
    private $columnas = [];
    private $agrupado = false;
    private $sql = '';
    private $bind = [];
    private $orden = '';
    private $ordenado = ['c' => '', 'd' => 'asc'];
    /** Los filtros en palabras, para el encabezado del Excel y del PDF. */
    private $descripcion = [];

    public function __construct($config)
    {
        if (!is_array($config)) { throw new InformeException('La configuración del informe no es válida.'); }
        $this->armar($config);
    }

    /** Lee el JSON de la pantalla, con tope de tamaño. */
    public static function desdeJson($texto)
    {
        $texto = (string) $texto;
        if ($texto === '') { throw new InformeException('Falta la configuración del informe.'); }
        if (strlen($texto) > 20000) { throw new InformeException('La configuración del informe es demasiado grande.'); }
        $c = json_decode($texto, true, 6);
        if (!is_array($c)) { throw new InformeException('La configuración del informe no es válida.'); }
        return new self($c);
    }

    /* =====================================================================
     * VALIDAR Y ARMAR
     * ===================================================================== */

    private function armar(array $config)
    {
        $this->claveFuente = isset($config['fuente']) && is_string($config['fuente']) ? $config['fuente'] : '';
        $this->fuente = Catalogo::fuente($this->claveFuente);
        if (!$this->fuente) { throw new InformeException('Elija de qué quiere el informe.'); }
        $f = $this->fuente;

        $usados = [];   // joins que hacen falta

        /* ---------- columnas ---------- */
        $pedidas = isset($config['columnas']) && is_array($config['columnas']) ? array_values($config['columnas']) : [];
        if (count($pedidas) > Catalogo::MAX_COLUMNAS) {
            throw new InformeException('El informe admite hasta ' . Catalogo::MAX_COLUMNAS . ' columnas.');
        }
        $vistas = [];
        foreach ($pedidas as $c) {
            if (!is_string($c) || !isset($f['columnas'][$c])) { throw new InformeException('Hay una columna que no existe en este informe.'); }
            if (isset($vistas[$c])) { continue; }
            $vistas[$c] = true;
        }
        $pedidas = array_keys($vistas);

        $agrupar = isset($config['agrupar']) && is_string($config['agrupar']) ? $config['agrupar'] : '';
        $select = [];
        if ($agrupar !== '') {
            if (!isset($f['columnas'][$agrupar]) || empty($f['columnas'][$agrupar]['agrupa'])) {
                throw new InformeException('No se puede agrupar por esa columna.');
            }
            $this->agrupado = true;
            $d = $f['columnas'][$agrupar];
            $dim = $this->expresion($d);
            $this->usar($usados, $d);
            $select[] = "$dim AS c0";
            $this->columnas[] = ['c' => $agrupar, 't' => $d['t'], 'tipo' => $d['tipo'] === 'fecha' ? 'fecha' : $d['tipo'], 'suma' => false,
                                 'ancho' => isset($d['ancho']) ? $d['ancho'] : 20, 'alias' => 'c0'];
            $select[] = 'COUNT(*) AS c1';
            $this->columnas[] = ['c' => self::CLAVE_CANTIDAD, 't' => 'Cantidad de ' . $this->plural($f['fila']), 'tipo' => 'entero',
                                 'suma' => true, 'ancho' => 14, 'alias' => 'c1'];
            $n = 2;
            foreach ($pedidas as $c) {
                $d = $f['columnas'][$c];
                if (empty($d['suma'])) { continue; }   // agrupado: solo las que se pueden sumar
                $this->usar($usados, $d);
                $select[] = 'SUM(' . $d['sql'] . ") AS c$n";
                $this->columnas[] = ['c' => $c, 't' => $d['t'], 'tipo' => $d['tipo'], 'suma' => true,
                                     'ancho' => isset($d['ancho']) ? $d['ancho'] : 18, 'alias' => "c$n"];
                $n++;
            }
        } else {
            if (!$pedidas) { throw new InformeException('Elija al menos una columna para el informe.'); }
            $n = 0;
            foreach ($pedidas as $c) {
                $d = $f['columnas'][$c];
                $this->usar($usados, $d);
                $select[] = $this->expresion($d) . " AS c$n";
                $this->columnas[] = ['c' => $c, 't' => $d['t'], 'tipo' => $d['tipo'], 'suma' => !empty($d['suma']),
                                     'ancho' => isset($d['ancho']) ? $d['ancho'] : 18, 'alias' => "c$n"];
                $n++;
            }
            $select[] = $f['llave'] . ' AS k';
        }

        /* ---------- filtros ---------- */
        $filtros = isset($config['filtros']) && is_array($config['filtros']) ? array_values($config['filtros']) : [];
        if (count($filtros) > Catalogo::MAX_FILTROS) {
            throw new InformeException('El informe admite hasta ' . Catalogo::MAX_FILTROS . ' filtros.');
        }
        $where = [];
        $puestos = [];
        foreach ($filtros as $fil) {
            $c = is_array($fil) && isset($fil['c']) && is_string($fil['c']) ? $fil['c'] : '';
            if (!isset($f['filtros'][$c])) { throw new InformeException('Hay un filtro que no existe en este informe.'); }
            if (isset($puestos[$c])) { throw new InformeException('El filtro "' . $f['filtros'][$c]['t'] . '" está repetido.'); }
            $d = $f['filtros'][$c];
            $parte = $this->condicion($d, array_key_exists('v', $fil) ? $fil['v'] : null);
            if ($parte === null) { continue; }   // filtro vacío: no filtra
            $puestos[$c] = true;
            $this->usar($usados, $d);
            $where[] = $parte;
        }
        if (isset($f['sinFiltro'])) {
            foreach ($f['sinFiltro'] as $c => $condicion) {
                if (!isset($puestos[$c])) { $where[] = $condicion; }
            }
        }

        /* ---------- joins, en el orden del catálogo y con sus dependencias ---------- */
        $joins = '';
        foreach ($f['joins'] as $alias => $j) {
            if (isset($usados[$alias])) { $joins .= "\n" . $j['sql']; }
        }

        $this->sql = 'SELECT ' . implode(', ', $select) . "\nFROM " . $f['desde'] . $joins
                   . ($where ? "\nWHERE " . implode("\n  AND ", $where) : '')
                   . ($this->agrupado ? "\nGROUP BY " . $dim : '');

        /* ---------- orden ---------- */
        $o = isset($config['orden']) && is_array($config['orden']) ? $config['orden'] : [];
        $oc = isset($o['c']) && is_string($o['c']) ? $o['c'] : '';
        $od = isset($o['d']) && $o['d'] === 'desc' ? 'desc' : 'asc';
        $alias = null;
        foreach ($this->columnas as $col) {
            if ($col['c'] === $oc) { $alias = $col['alias']; break; }
        }
        if ($alias === null) {
            $alias = $this->columnas[0]['alias'];
            $oc = $this->columnas[0]['c'];
        }
        $this->ordenado = ['c' => $oc, 'd' => $od];
        $this->orden = 'ORDER BY ' . $alias . ' ' . strtoupper($od) . ($this->agrupado ? '' : ', k');
    }

    /** La expresión de una columna en el SELECT: las fechas salen como AAAA-MM-DD. */
    private function expresion(array $d)
    {
        return $d['tipo'] === 'fecha' ? 'CONVERT(char(10), ' . $d['sql'] . ', 23)' : $d['sql'];
    }

    private function usar(array &$usados, array $d)
    {
        if (empty($d['joins'])) { return; }
        foreach ($d['joins'] as $alias) {
            if (!isset($this->fuente['joins'][$alias])) { continue; }
            foreach ($this->fuente['joins'][$alias]['dep'] as $dep) { $usados[$dep] = true; }
            $usados[$alias] = true;
        }
    }

    private function plural($fila)
    {
        return $fila === 'predio' ? 'predios' : 'vigencias';
    }

    /**
     * La condición SQL de un filtro, con sus parámetros agregados a $this->bind, o null si el valor
     * viene vacío. También deja el filtro escrito en palabras.
     */
    private function condicion(array $d, $v)
    {
        $sql = $d['sql'];
        $titulo = $d['t'];
        switch ($d['tipo']) {
            case 'texto':
                if (!is_string($v)) { if ($v === null) { return null; } throw new InformeException("El filtro \"{$titulo}\" no es válido."); }
                $v = trim(mb_substr($v, 0, 100, 'UTF-8'));
                if ($v === '') { return null; }
                $partes = [];
                foreach (array_slice(preg_split('/\s+/u', $v), 0, 6) as $palabra) {
                    $partes[] = "$sql " . Catalogo::SIN_TILDES . " LIKE ? ESCAPE '\\'";
                    $this->bind[] = '%' . str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $palabra) . '%';
                }
                $this->descripcion[] = "$titulo: contiene \"{$v}\"";
                return '(' . implode(' AND ', $partes) . ')';

            case 'lista':
                if ($v === null || $v === []) { return null; }
                if (!is_array($v)) { throw new InformeException("El filtro \"{$titulo}\" no es válido."); }
                $validas = [];
                foreach ($d['opciones'] as $o) { $validas[(string) $o[0]] = $o[1]; }
                $elegidas = [];
                $textos = [];
                foreach ($v as $x) {
                    if (!is_scalar($x) || !isset($validas[(string) $x])) { throw new InformeException("El filtro \"{$titulo}\" tiene una opción que no existe."); }
                    $elegidas[(string) $x] = !empty($d['numerico']) ? (int) $x : (string) $x;
                    $textos[(string) $x] = $validas[(string) $x];
                }
                if (!$elegidas) { return null; }
                foreach ($elegidas as $x) { $this->bind[] = $x; }
                $this->descripcion[] = "$titulo: " . implode(', ', $textos);
                return "$sql IN (" . implode(', ', array_fill(0, count($elegidas), '?')) . ')';

            case 'entero':
            case 'dinero':
                list($desde, $hasta) = $this->rango($v, $titulo);
                $num = function ($x) use ($titulo, $d) {
                    if ($x === null || $x === '') { return null; }
                    if (!is_numeric($x) || abs((float) $x) > 9999999999999) { throw new InformeException("El filtro \"{$titulo}\" debe ser un número."); }
                    return $d['tipo'] === 'entero' ? (int) $x : round((float) $x, 2);
                };
                $desde = $num($desde);
                $hasta = $num($hasta);
                $fmt = function ($x) use ($d) { return $d['tipo'] === 'dinero' ? '$ ' . number_format($x, 0, ',', '.') : (string) $x; };
                return $this->entre($sql, $titulo, $desde, $hasta, $fmt);

            case 'fecha':
                list($desde, $hasta) = $this->rango($v, $titulo);
                $fecha = function ($x) use ($titulo) {
                    if ($x === null || $x === '') { return null; }
                    if (!is_string($x) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $x, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                        throw new InformeException("El filtro \"{$titulo}\" tiene una fecha que no es válida.");
                    }
                    return $x;
                };
                $desde = $fecha($desde);
                $hasta = $fecha($hasta);
                $fmt = function ($x) { return substr($x, 8, 2) . '/' . substr($x, 5, 2) . '/' . substr($x, 0, 4); };
                return $this->entre($sql, $titulo, $desde, $hasta, $fmt);

            case 'sino':
                if ($v === null || $v === '') { return null; }
                if (!is_bool($v)) { throw new InformeException("El filtro \"{$titulo}\" no es válido."); }
                $this->bind[] = $v ? 1 : 0;
                $this->descripcion[] = "$titulo: " . ($v ? 'Sí' : 'No');
                return "$sql = ?";
        }
        throw new InformeException("El filtro \"{$titulo}\" no es válido.");
    }

    private function rango($v, $titulo)
    {
        if ($v === null) { return [null, null]; }
        if (!is_array($v) || count($v) !== 2) { throw new InformeException("El filtro \"{$titulo}\" no es válido."); }
        $v = array_values($v);
        foreach ($v as $x) {
            if ($x !== null && !is_scalar($x)) { throw new InformeException("El filtro \"{$titulo}\" no es válido."); }
        }
        return $v;
    }

    private function entre($sql, $titulo, $desde, $hasta, $fmt)
    {
        if ($desde === null && $hasta === null) { return null; }
        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            throw new InformeException("En el filtro \"{$titulo}\" el valor inicial es mayor que el final.");
        }
        if ($desde !== null && $hasta !== null) {
            $this->bind[] = $desde;
            $this->bind[] = $hasta;
            $this->descripcion[] = $desde === $hasta ? "$titulo: " . $fmt($desde) : "$titulo: de " . $fmt($desde) . ' a ' . $fmt($hasta);
            return "$sql BETWEEN ? AND ?";
        }
        if ($desde !== null) {
            $this->bind[] = $desde;
            $this->descripcion[] = "$titulo: desde " . $fmt($desde);
            return "$sql >= ?";
        }
        $this->bind[] = $hasta;
        $this->descripcion[] = "$titulo: hasta " . $fmt($hasta);
        return "$sql <= ?";
    }

    /* =====================================================================
     * CONSULTAR
     * ===================================================================== */

    public function columnas()    { return $this->columnas; }
    public function agrupado()    { return $this->agrupado; }
    public function descripcion() { return $this->descripcion; }
    public function ordenado()    { return $this->ordenado; }
    public function tituloFuente() { return $this->fuente['titulo']; }
    public function nombreFila($n = 2) { return (int) $n === 1 ? $this->fuente['fila'] : $this->plural($this->fuente['fila']); }

    /** Cuántas filas trae el informe. */
    public function contar()
    {
        $r = DB::selectOne('SELECT COUNT(*) AS n FROM (' . $this->sql . ') q', $this->bind);
        return (int) $r->n;
    }

    /** La suma de las columnas que llevan total: [alias => valor]. */
    public function totales()
    {
        $sumas = [];
        foreach ($this->columnas as $c) {
            if ($c['suma']) { $sumas[] = 'SUM(CAST(' . $c['alias'] . ' AS FLOAT)) AS ' . $c['alias']; }
        }
        if (!$sumas) { return []; }
        $r = (array) DB::selectOne('SELECT ' . implode(', ', $sumas) . ' FROM (' . $this->sql . ') q', $this->bind);
        $t = [];
        foreach ($r as $alias => $v) { $t[$alias] = $v === null ? 0.0 : (float) $v; }
        return $t;
    }

    /** Una página de la vista previa: filas como arreglos en el orden de columnas(). */
    public function pagina($pagina, $porPagina)
    {
        $porPagina = in_array((int) $porPagina, Catalogo::FILAS_POR_PAGINA, true) ? (int) $porPagina : Catalogo::FILAS_POR_PAGINA[0];
        $pagina = max(1, min(100000, (int) $pagina));
        $filas = DB::select(
            'SELECT * FROM (' . $this->sql . ') q ' . $this->orden . ' OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
            array_merge($this->bind, [($pagina - 1) * $porPagina, $porPagina])
        );
        $salida = [];
        foreach ($filas as $f) { $salida[] = $this->fila((array) $f); }
        return $salida;
    }

    /** Recorre todo el informe en orden, fila por fila, sin cargarlo entero en memoria. */
    public function recorrer(callable $cada, $maximo)
    {
        $n = 0;
        $sql = 'SELECT TOP ' . ((int) $maximo) . ' * FROM (' . $this->sql . ') q ' . $this->orden;
        foreach (DB::cursor($sql, $this->bind) as $f) {
            $cada($this->fila((array) $f), $n);
            $n++;
        }
        return $n;
    }

    /** Una fila con cada valor en su tipo: números como números, texto recortado, vacíos como null. */
    private function fila(array $f)
    {
        $salida = [];
        foreach ($this->columnas as $c) {
            $v = isset($f[$c['alias']]) ? $f[$c['alias']] : null;
            if ($v === null) { $salida[] = null; continue; }
            switch ($c['tipo']) {
                case 'entero':  $salida[] = (int) $v; break;
                case 'dinero':
                case 'decimal': $salida[] = round((float) $v, 4); break;
                default:
                    $v = trim((string) $v);
                    $salida[] = $v === '' ? null : $v;
            }
        }
        return $salida;
    }
}

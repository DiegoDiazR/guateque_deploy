<?php

namespace App\Support\Informes;

use Illuminate\Support\Facades\DB;

/**
 * CATÁLOGO DEL INFORME GENERAL (2026-11-30).
 *
 * El Informe general deja armar un informe libremente: qué filas trae, con qué filtros, qué columnas y en
 * qué orden. Este catálogo es la lista CERRADA de lo que se puede pedir. La pantalla solo manda claves de
 * este catálogo y valores; las expresiones SQL viven aquí, en el servidor, y nunca viajan desde el navegador
 * (ver Constructor).
 *
 * Fuentes:
 *   predios    una fila por predio (el padrón), con su propietario principal y lo que debe.
 *   vigencias  una fila por predio y año (predios_pagos): lo facturado, lo pagado y lo pendiente.
 *
 * Cada columna:  't' título, 'g' grupo, 'tipo' (texto | entero | dinero | decimal | fecha), 'sql' la expresión,
 *                'joins' los que necesita, 'ancho' en caracteres del Excel, 'suma' si lleva total y
 *                'agrupa' si se puede agrupar por ella.
 * Cada filtro:   't', 'g', 'tipo' (texto | lista | entero | dinero | fecha | sino), 'sql', 'joins' y, en las
 *                listas, 'opciones' [[valor, texto], ...].
 *
 * Solo lectura: nada de aquí escribe en la base ni toca los cálculos del impuesto.
 */
class Catalogo
{
    const MAX_COLUMNAS      = 40;
    const MAX_FILTROS       = 20;
    const MAX_FILAS_EXCEL   = 150000;
    const MAX_CELDAS_EXCEL  = 2500000;
    const MAX_FILAS_PDF     = 2000;
    const MAX_COLUMNAS_PDF  = 12;
    const FILAS_POR_PAGINA  = [25, 50, 100];

    /** Texto sin distinguir mayúsculas ni tildes (la ñ sigue siendo otra letra en Modern_Spanish). */
    const SIN_TILDES = 'COLLATE Latin1_General_CI_AI';

    const ESTADOS_VIGENCIA = [
        ['pendiente', 'Pendiente'],
        ['pagada', 'Pagada'],
        ['prescrita', 'Prescrita'],
        ['exenta', 'Exenta'],
        ['anulada', 'Anulada'],
    ];

    const SQL_ESTADO_VIGENCIA = "CASE WHEN ISNULL(pp.anulada, 0) <> 0 THEN 'anulada'
                                      WHEN ISNULL(pp.prescrito, 0) <> 0 THEN 'prescrita'
                                      WHEN ISNULL(pp.exencion, 0) <> 0 THEN 'exenta'
                                      WHEN ISNULL(pp.pagado, 0) <> 0 THEN 'pagada'
                                      ELSE 'pendiente' END";

    private static $fuentes = null;

    /** Las fuentes completas (con SQL): solo para el servidor. */
    public static function fuentes()
    {
        if (self::$fuentes === null) {
            self::$fuentes = [
                'predios'   => self::fuentePredios(),
                'vigencias' => self::fuenteVigencias(),
            ];
        }
        return self::$fuentes;
    }

    public static function fuente($clave)
    {
        $f = self::fuentes();
        return is_string($clave) && isset($f[$clave]) ? $f[$clave] : null;
    }

    /** Lo que ve la pantalla: títulos, tipos y opciones. Sin SQL. */
    public static function paraPantalla()
    {
        $salida = [];
        foreach (self::fuentes() as $clave => $f) {
            $cols = [];
            foreach ($f['columnas'] as $c => $d) {
                $cols[] = ['c' => $c, 't' => $d['t'], 'g' => $d['g'], 'tipo' => $d['tipo'],
                           'suma' => !empty($d['suma']), 'agrupa' => !empty($d['agrupa'])];
            }
            $fils = [];
            foreach ($f['filtros'] as $c => $d) {
                $fils[] = ['c' => $c, 't' => $d['t'], 'g' => $d['g'], 'tipo' => $d['tipo'],
                           'opciones' => isset($d['opciones']) ? $d['opciones'] : null,
                           'ayuda' => isset($d['ayuda']) ? $d['ayuda'] : null];
            }
            $salida[] = [
                'c' => $clave, 't' => $f['titulo'], 'ayuda' => $f['ayuda'], 'fila' => $f['fila'],
                'columnas' => $cols, 'filtros' => $fils, 'plantillas' => $f['plantillas'],
            ];
        }
        return [
            'fuentes' => $salida,
            'limites' => [
                'columnas' => self::MAX_COLUMNAS, 'filtros' => self::MAX_FILTROS,
                'filasExcel' => self::MAX_FILAS_EXCEL, 'filasPdf' => self::MAX_FILAS_PDF,
                'columnasPdf' => self::MAX_COLUMNAS_PDF, 'porPagina' => self::FILAS_POR_PAGINA,
            ],
        ];
    }

    /* =====================================================================
     * LO QUE ES DEL PREDIO (lo comparten las dos fuentes; el predio siempre es "p")
     * ===================================================================== */

    private static function joinsPredio()
    {
        return [
            // Un solo renglón de datos por predio aunque alguna base tenga repetidos.
            'pd'  => ['sql' => 'OUTER APPLY (SELECT TOP 1 x.* FROM predios_datos x WHERE x.id_predio = p.id ORDER BY x.id DESC) pd', 'dep' => []],
            'z'   => ['sql' => 'LEFT JOIN zonas z ON z.id = p.id_zona', 'dep' => []],
            'tp'  => ['sql' => 'LEFT JOIN tipos_predio tp ON tp.id = pd.id_tipo_predio', 'dep' => ['pd']],
            'cp'  => ['sql' => 'LEFT JOIN clases_predio cp ON cp.id = pd.id_clase_predio', 'dep' => ['pd']],
            'cm'  => ['sql' => 'LEFT JOIN clases_mutacion cm ON cm.id = pd.id_clase_mutacion', 'dep' => ['pd']],
            // El propietario principal: la jerarquía más baja (001).
            'pr'  => ['sql' => 'OUTER APPLY (SELECT TOP 1 o.identificacion, LTRIM(RTRIM(o.nombre)) AS nombre, o.direccion, o.correo_electronico
                                              FROM predios_propietarios x INNER JOIN propietarios o ON o.id = x.id_propietario
                                             WHERE x.id_predio = p.id ORDER BY x.jerarquia, x.id) pr', 'dep' => []],
            'npr' => ['sql' => 'OUTER APPLY (SELECT COUNT(*) AS n FROM predios_propietarios x WHERE x.id_predio = p.id) npr', 'dep' => []],
        ];
    }

    private static function columnasPredio()
    {
        $g = 'Predio';
        $gp = 'Propietario';
        return [
            'codigo_predio'    => ['t' => 'Código del predio', 'g' => $g, 'tipo' => 'texto', 'sql' => 'p.codigo_predio', 'ancho' => 30],
            'codigo_anterior'  => ['t' => 'Código anterior', 'g' => $g, 'tipo' => 'texto', 'sql' => 'p.codigo_predio_anterior', 'ancho' => 22],
            'direccion'        => ['t' => 'Dirección del predio', 'g' => $g, 'tipo' => 'texto', 'sql' => 'LTRIM(RTRIM(p.direccion))', 'ancho' => 34],
            'zona'             => ['t' => 'Zona', 'g' => $g, 'tipo' => 'texto', 'sql' => 'z.descripcion', 'joins' => ['z'], 'ancho' => 14, 'agrupa' => true],
            'tipo_predio'      => ['t' => 'Tipo de predio', 'g' => $g, 'tipo' => 'texto', 'sql' => 'tp.nombre', 'joins' => ['tp'], 'ancho' => 30, 'agrupa' => true],
            'clase_predio'     => ['t' => 'Clase de predio', 'g' => $g, 'tipo' => 'texto', 'sql' => 'cp.nombre', 'joins' => ['cp'], 'ancho' => 24, 'agrupa' => true],
            'clase_mutacion'   => ['t' => 'Clase de mutación', 'g' => $g, 'tipo' => 'texto', 'sql' => 'cm.nombre', 'joins' => ['cm'], 'ancho' => 22, 'agrupa' => true],
            'destino'          => ['t' => 'Destino económico', 'g' => $g, 'tipo' => 'texto', 'sql' => 'LTRIM(RTRIM(p.destino_economico))', 'ancho' => 12, 'agrupa' => true],
            'matricula'        => ['t' => 'Matrícula inmobiliaria', 'g' => $g, 'tipo' => 'texto', 'sql' => 'pd.matricula_inmobiliaria', 'joins' => ['pd'], 'ancho' => 20],
            'avaluo_predio'    => ['t' => 'Avalúo actual del predio', 'g' => $g, 'tipo' => 'dinero', 'sql' => 'p.avaluo', 'ancho' => 18, 'suma' => true],
            'tarifa_actual'    => ['t' => 'Tarifa actual (por mil)', 'g' => $g, 'tipo' => 'decimal', 'sql' => 'p.tarifa_actual', 'ancho' => 12],
            'area_terreno'     => ['t' => 'Área del terreno (m²)', 'g' => $g, 'tipo' => 'decimal', 'sql' => 'p.area_metros', 'ancho' => 14, 'suma' => true],
            'area_hectareas'   => ['t' => 'Área (hectáreas)', 'g' => $g, 'tipo' => 'decimal', 'sql' => 'p.area_hectareas', 'ancho' => 14, 'suma' => true],
            'area_construida'  => ['t' => 'Área construida (m²)', 'g' => $g, 'tipo' => 'decimal', 'sql' => 'p.area_construida', 'ancho' => 14, 'suma' => true],
            'ultimo_anio_pago' => ['t' => 'Último año pagado', 'g' => $g, 'tipo' => 'entero', 'sql' => 'p.ultimo_anio_pago', 'ancho' => 12, 'agrupa' => true],
            'estado_predio'    => ['t' => 'Estado del predio', 'g' => $g, 'tipo' => 'texto',
                                   'sql' => "CASE WHEN ISNULL(p.estado, 0) = 1 THEN 'Activo' ELSE 'Anulado' END", 'ancho' => 12, 'agrupa' => true],
            'exento'           => ['t' => 'Exento del impuesto', 'g' => $g, 'tipo' => 'texto',
                                   'sql' => "CASE WHEN ISNULL(p.ind_excento, 0) <> 0 THEN 'Sí' ELSE 'No' END", 'ancho' => 10, 'agrupa' => true],
            'propietario'      => ['t' => 'Propietario principal', 'g' => $gp, 'tipo' => 'texto', 'sql' => 'pr.nombre', 'joins' => ['pr'], 'ancho' => 36],
            'identificacion'   => ['t' => 'Identificación del propietario', 'g' => $gp, 'tipo' => 'texto', 'sql' => 'pr.identificacion', 'joins' => ['pr'], 'ancho' => 18],
            'correo'           => ['t' => 'Correo del propietario', 'g' => $gp, 'tipo' => 'texto', 'sql' => 'pr.correo_electronico', 'joins' => ['pr'], 'ancho' => 30],
            'direccion_prop'   => ['t' => 'Dirección del propietario', 'g' => $gp, 'tipo' => 'texto', 'sql' => 'LTRIM(RTRIM(pr.direccion))', 'joins' => ['pr'], 'ancho' => 30],
            'num_propietarios' => ['t' => 'Número de propietarios', 'g' => $gp, 'tipo' => 'entero', 'sql' => 'npr.n', 'joins' => ['npr'], 'ancho' => 12],
        ];
    }

    private static function filtrosPredio()
    {
        $g = 'Predio';
        return [
            'codigo_predio'    => ['t' => 'Código del predio', 'g' => $g, 'tipo' => 'texto', 'sql' => 'p.codigo_predio',
                                   'ayuda' => 'Todo el código o una parte.'],
            'direccion'        => ['t' => 'Dirección del predio', 'g' => $g, 'tipo' => 'texto', 'sql' => 'p.direccion'],
            'propietario'      => ['t' => 'Propietario (nombre o identificación)', 'g' => 'Propietario', 'tipo' => 'texto',
                                   'sql' => "ISNULL(pr.nombre, '') + ' ' + ISNULL(pr.identificacion, '')", 'joins' => ['pr'],
                                   'ayuda' => 'Busca en el propietario principal del predio.'],
            'zona'             => ['t' => 'Zona', 'g' => $g, 'tipo' => 'lista', 'sql' => 'p.id_zona', 'numerico' => true,
                                   'opciones' => self::lista('SELECT id AS v, descripcion AS t FROM zonas ORDER BY descripcion')],
            'tipo_predio'      => ['t' => 'Tipo de predio', 'g' => $g, 'tipo' => 'lista', 'sql' => 'pd.id_tipo_predio', 'joins' => ['pd'], 'numerico' => true,
                                   'opciones' => self::lista('SELECT id AS v, nombre AS t FROM tipos_predio ORDER BY nombre')],
            'clase_predio'     => ['t' => 'Clase de predio', 'g' => $g, 'tipo' => 'lista', 'sql' => 'pd.id_clase_predio', 'joins' => ['pd'], 'numerico' => true,
                                   'opciones' => self::lista('SELECT id AS v, nombre AS t FROM clases_predio ORDER BY nombre')],
            'destino'          => ['t' => 'Destino económico', 'g' => $g, 'tipo' => 'lista', 'sql' => 'LTRIM(RTRIM(p.destino_economico))',
                                   'opciones' => self::lista("SELECT DISTINCT LTRIM(RTRIM(destino_economico)) AS v, LTRIM(RTRIM(destino_economico)) AS t
                                                                FROM predios WHERE destino_economico IS NOT NULL AND LTRIM(RTRIM(destino_economico)) <> '' ORDER BY 1")],
            'estado_predio'    => ['t' => 'Estado del predio', 'g' => $g, 'tipo' => 'lista', 'sql' => 'CASE WHEN ISNULL(p.estado, 0) = 1 THEN 1 ELSE 0 END',
                                   'numerico' => true, 'opciones' => [[1, 'Activo'], [0, 'Anulado']]],
            'exento'           => ['t' => 'Exento del impuesto', 'g' => $g, 'tipo' => 'sino', 'sql' => 'CASE WHEN ISNULL(p.ind_excento, 0) <> 0 THEN 1 ELSE 0 END'],
            'avaluo_predio'    => ['t' => 'Avalúo actual del predio', 'g' => $g, 'tipo' => 'dinero', 'sql' => 'p.avaluo'],
            'ultimo_anio_pago' => ['t' => 'Último año pagado', 'g' => $g, 'tipo' => 'entero', 'sql' => 'p.ultimo_anio_pago'],
        ];
    }

    /* =====================================================================
     * FUENTE: PREDIOS
     * ===================================================================== */

    private static function fuentePredios()
    {
        $joins = self::joinsPredio();
        // Lo pendiente del predio: vigencias sin pagar, sin anular, sin prescribir y sin exención.
        // Una sola pasada por predios_pagos, agrupada por predio. Con OUTER APPLY (una búsqueda por cada predio)
        // "Predios con deuda" tardaba 16 s en Paipa (27.000 predios).
        $joins['deu'] = ['sql' => 'LEFT JOIN (SELECT x.id_predio, COUNT(*) AS vigencias, SUM(x.total_calculo) AS valor, MIN(x.ultimo_anio) AS desde, MAX(x.ultimo_anio) AS hasta
                                                FROM predios_pagos x
                                               WHERE ISNULL(x.pagado, 0) = 0 AND ISNULL(x.anulada, 0) = 0
                                                 AND ISNULL(x.prescrito, 0) = 0 AND ISNULL(x.exencion, 0) = 0
                                               GROUP BY x.id_predio) deu ON deu.id_predio = p.id', 'dep' => []];
        $joins['upg'] = ['sql' => 'LEFT JOIN (SELECT x.id_predio, MAX(x.fecha_pago) AS fecha FROM predios_pagos x
                                               WHERE ISNULL(x.pagado, 0) <> 0 AND ISNULL(x.anulada, 0) = 0 AND x.fecha_pago IS NOT NULL
                                               GROUP BY x.id_predio) upg ON upg.id_predio = p.id', 'dep' => []];

        $gd = 'Lo que debe';
        $columnas = self::columnasPredio() + [
            'vigencias_pendientes' => ['t' => 'Vigencias pendientes', 'g' => $gd, 'tipo' => 'entero', 'sql' => 'ISNULL(deu.vigencias, 0)', 'joins' => ['deu'], 'ancho' => 12, 'suma' => true],
            'valor_pendiente'      => ['t' => 'Valor pendiente (última liquidación)', 'g' => $gd, 'tipo' => 'dinero', 'sql' => 'ISNULL(deu.valor, 0)', 'joins' => ['deu'], 'ancho' => 20, 'suma' => true],
            'debe_desde'           => ['t' => 'Debe desde el año', 'g' => $gd, 'tipo' => 'entero', 'sql' => 'deu.desde', 'joins' => ['deu'], 'ancho' => 12],
            'debe_hasta'           => ['t' => 'Debe hasta el año', 'g' => $gd, 'tipo' => 'entero', 'sql' => 'deu.hasta', 'joins' => ['deu'], 'ancho' => 12],
            'fecha_ultimo_pago'    => ['t' => 'Fecha del último pago', 'g' => $gd, 'tipo' => 'fecha', 'sql' => 'upg.fecha', 'joins' => ['upg'], 'ancho' => 14],
        ];
        $filtros = self::filtrosPredio() + [
            'con_deuda'            => ['t' => 'Con vigencias pendientes', 'g' => $gd, 'tipo' => 'sino', 'sql' => 'CASE WHEN ISNULL(deu.vigencias, 0) > 0 THEN 1 ELSE 0 END', 'joins' => ['deu']],
            'vigencias_pendientes' => ['t' => 'Número de vigencias pendientes', 'g' => $gd, 'tipo' => 'entero', 'sql' => 'ISNULL(deu.vigencias, 0)', 'joins' => ['deu']],
            'valor_pendiente'      => ['t' => 'Valor pendiente', 'g' => $gd, 'tipo' => 'dinero', 'sql' => 'ISNULL(deu.valor, 0)', 'joins' => ['deu']],
        ];

        return [
            'titulo' => 'Predios',
            'fila'   => 'predio',
            'ayuda'  => 'Una fila por predio: sus datos, el propietario principal y lo que tiene pendiente.',
            'desde'  => 'predios p',
            'llave'  => 'p.id',
            'joins'  => $joins,
            'columnas' => $columnas,
            'filtros'  => $filtros,
            'plantillas' => [
                ['t' => 'Padrón de predios activos', 'ayuda' => 'Todos los predios activos con su propietario y avalúo.',
                 'config' => ['fuente' => 'predios', 'agrupar' => '',
                              'filtros' => [['c' => 'estado_predio', 'v' => [1]]],
                              'columnas' => ['codigo_predio', 'direccion', 'zona', 'tipo_predio', 'propietario', 'identificacion', 'avaluo_predio', 'tarifa_actual', 'ultimo_anio_pago'],
                              'orden' => ['c' => 'codigo_predio', 'd' => 'asc']]],
                ['t' => 'Predios con deuda', 'ayuda' => 'Predios activos con vigencias pendientes, del que más debe al que menos.',
                 'config' => ['fuente' => 'predios', 'agrupar' => '',
                              'filtros' => [['c' => 'estado_predio', 'v' => [1]], ['c' => 'con_deuda', 'v' => true]],
                              'columnas' => ['codigo_predio', 'direccion', 'propietario', 'identificacion', 'vigencias_pendientes', 'debe_desde', 'debe_hasta', 'valor_pendiente'],
                              'orden' => ['c' => 'valor_pendiente', 'd' => 'desc']]],
                ['t' => 'Predios por zona', 'ayuda' => 'Cuántos predios activos hay en cada zona, con su avalúo y lo pendiente.',
                 'config' => ['fuente' => 'predios', 'agrupar' => 'zona',
                              'filtros' => [['c' => 'estado_predio', 'v' => [1]]],
                              'columnas' => ['avaluo_predio', 'vigencias_pendientes', 'valor_pendiente'],
                              'orden' => ['c' => 'zona', 'd' => 'asc']]],
            ],
        ];
    }

    /* =====================================================================
     * FUENTE: VIGENCIAS (predios_pagos)
     * ===================================================================== */

    private static function fuenteVigencias()
    {
        $joins = self::joinsPredio() + [
            'b' => ['sql' => 'LEFT JOIN bancos b ON b.id = pp.id_banco', 'dep' => []],
            'u' => ['sql' => 'LEFT JOIN usuarios u ON u.id = pp.id_usuario', 'dep' => []],
        ];

        $g = 'Vigencia';
        $gp = 'Pago';
        $estado = self::SQL_ESTADO_VIGENCIA;
        $textoEstado = "CASE $estado WHEN 'anulada' THEN 'Anulada' WHEN 'prescrita' THEN 'Prescrita' WHEN 'exenta' THEN 'Exenta' WHEN 'pagada' THEN 'Pagada' ELSE 'Pendiente' END";

        $columnas = [
            'anio'           => ['t' => 'Año de la vigencia', 'g' => $g, 'tipo' => 'entero', 'sql' => 'pp.ultimo_anio', 'ancho' => 10, 'agrupa' => true],
            'factura'        => ['t' => 'Factura', 'g' => $g, 'tipo' => 'texto', 'sql' => 'pp.factura_pago', 'ancho' => 14],
            'estado'         => ['t' => 'Estado de la vigencia', 'g' => $g, 'tipo' => 'texto', 'sql' => $textoEstado, 'ancho' => 12, 'agrupa' => true],
            'fecha_emision'  => ['t' => 'Fecha de la factura', 'g' => $g, 'tipo' => 'fecha', 'sql' => 'pp.fecha_emision', 'ancho' => 14],
            'avaluo'         => ['t' => 'Avalúo de la vigencia', 'g' => $g, 'tipo' => 'dinero', 'sql' => 'pp.avaluo', 'ancho' => 18, 'suma' => true],
            'tarifa'         => ['t' => 'Tarifa de la vigencia (por mil)', 'g' => $g, 'tipo' => 'decimal', 'sql' => 'pp.tarifa * 1000', 'ancho' => 12],
            'total'          => ['t' => 'Total liquidado', 'g' => $g, 'tipo' => 'dinero', 'sql' => 'pp.total_calculo', 'ancho' => 18, 'suma' => true],
            'en_acuerdo'     => ['t' => 'En acuerdo de pago', 'g' => $g, 'tipo' => 'texto', 'sql' => "CASE WHEN ISNULL(pp.acuerdo, 0) <> 0 THEN 'Sí' ELSE 'No' END", 'ancho' => 10, 'agrupa' => true],
            'fecha_pago'     => ['t' => 'Fecha de pago', 'g' => $gp, 'tipo' => 'fecha', 'sql' => 'pp.fecha_pago', 'ancho' => 14],
            'mes_pago'       => ['t' => 'Mes de pago', 'g' => $gp, 'tipo' => 'texto', 'sql' => 'CONVERT(char(7), pp.fecha_pago, 126)', 'ancho' => 10, 'agrupa' => true],
            'anio_pago'      => ['t' => 'Año de pago', 'g' => $gp, 'tipo' => 'entero', 'sql' => 'YEAR(pp.fecha_pago)', 'ancho' => 10, 'agrupa' => true],
            'banco'          => ['t' => 'Banco', 'g' => $gp, 'tipo' => 'texto', 'sql' => 'LTRIM(RTRIM(b.nombre))', 'joins' => ['b'], 'ancho' => 26, 'agrupa' => true],
            'valor_pagado'   => ['t' => 'Valor pagado', 'g' => $gp, 'tipo' => 'dinero', 'sql' => 'pp.valor_pago', 'ancho' => 18, 'suma' => true],
            'usuario'        => ['t' => 'Usuario que registró', 'g' => $gp, 'tipo' => 'texto',
                                 'sql' => "LTRIM(RTRIM(ISNULL(u.nombres, '') + ' ' + ISNULL(u.apellidos, '')))", 'joins' => ['u'], 'ancho' => 26, 'agrupa' => true],
        ];
        foreach (self::conceptos() as $n => $nombre) {
            $columnas['concepto' . $n] = ['t' => $nombre, 'g' => 'Conceptos liquidados', 'tipo' => 'dinero',
                                          'sql' => 'pp.valor_concepto' . $n, 'ancho' => 18, 'suma' => true];
        }
        $columnas += self::columnasPredio();

        $filtros = [
            'anio'          => ['t' => 'Año de la vigencia', 'g' => $g, 'tipo' => 'entero', 'sql' => 'pp.ultimo_anio'],
            'estado'        => ['t' => 'Estado de la vigencia', 'g' => $g, 'tipo' => 'lista', 'sql' => $estado, 'opciones' => self::ESTADOS_VIGENCIA,
                                'ayuda' => 'Sin este filtro no se incluyen las anuladas.'],
            'factura'       => ['t' => 'Factura', 'g' => $g, 'tipo' => 'texto', 'sql' => 'pp.factura_pago'],
            'fecha_emision' => ['t' => 'Fecha de la factura', 'g' => $g, 'tipo' => 'fecha', 'sql' => 'CAST(pp.fecha_emision AS DATE)'],
            'total'         => ['t' => 'Total liquidado', 'g' => $g, 'tipo' => 'dinero', 'sql' => 'pp.total_calculo'],
            'en_acuerdo'    => ['t' => 'En acuerdo de pago', 'g' => $g, 'tipo' => 'sino', 'sql' => 'CASE WHEN ISNULL(pp.acuerdo, 0) <> 0 THEN 1 ELSE 0 END'],
            'fecha_pago'    => ['t' => 'Fecha de pago', 'g' => $gp, 'tipo' => 'fecha', 'sql' => 'CAST(pp.fecha_pago AS DATE)'],
            'banco'         => ['t' => 'Banco', 'g' => $gp, 'tipo' => 'lista', 'sql' => 'pp.id_banco', 'numerico' => true,
                                'opciones' => self::lista('SELECT id AS v, LTRIM(RTRIM(nombre)) AS t FROM bancos ORDER BY nombre')],
            'valor_pagado'  => ['t' => 'Valor pagado', 'g' => $gp, 'tipo' => 'dinero', 'sql' => 'pp.valor_pago'],
        ] + self::filtrosPredio();

        $mesDesde = date('Y-m-01');
        $mesHasta = date('Y-m-t');

        return [
            'titulo' => 'Vigencias (facturación, pagos y cartera)',
            'fila'   => 'vigencia',
            'ayuda'  => 'Una fila por predio y año: lo liquidado, lo pagado y lo que sigue pendiente.',
            'desde'  => 'predios_pagos pp INNER JOIN predios p ON p.id = pp.id_predio',
            'llave'  => 'pp.id',
            // Sin filtro de estado, las anuladas no entran (no inflan los totales).
            'sinFiltro' => ['estado' => 'ISNULL(pp.anulada, 0) = 0'],
            'joins'  => $joins,
            'columnas' => $columnas,
            'filtros'  => $filtros,
            'plantillas' => [
                ['t' => 'Pagos del mes', 'ayuda' => 'Lo pagado en el mes en curso, factura por factura.',
                 'config' => ['fuente' => 'vigencias', 'agrupar' => '',
                              'filtros' => [['c' => 'estado', 'v' => ['pagada']], ['c' => 'fecha_pago', 'v' => [$mesDesde, $mesHasta]]],
                              'columnas' => ['fecha_pago', 'banco', 'factura', 'codigo_predio', 'propietario', 'anio', 'valor_pagado'],
                              'orden' => ['c' => 'fecha_pago', 'd' => 'asc']]],
                ['t' => 'Recaudo del mes por banco', 'ayuda' => 'Cuánto entró por cada banco en el mes en curso.',
                 'config' => ['fuente' => 'vigencias', 'agrupar' => 'banco',
                              'filtros' => [['c' => 'estado', 'v' => ['pagada']], ['c' => 'fecha_pago', 'v' => [$mesDesde, $mesHasta]]],
                              'columnas' => ['valor_pagado'],
                              'orden' => ['c' => 'banco', 'd' => 'asc']]],
                ['t' => 'Cartera por vigencia', 'ayuda' => 'Lo pendiente de cobro, sumado por año.',
                 'config' => ['fuente' => 'vigencias', 'agrupar' => 'anio',
                              'filtros' => [['c' => 'estado', 'v' => ['pendiente']], ['c' => 'estado_predio', 'v' => [1]]],
                              'columnas' => ['total'],
                              'orden' => ['c' => 'anio', 'd' => 'asc']]],
                ['t' => 'Cartera detallada', 'ayuda' => 'Cada vigencia pendiente con su predio y su propietario.',
                 'config' => ['fuente' => 'vigencias', 'agrupar' => '',
                              'filtros' => [['c' => 'estado', 'v' => ['pendiente']], ['c' => 'estado_predio', 'v' => [1]]],
                              'columnas' => ['anio', 'codigo_predio', 'direccion', 'propietario', 'identificacion', 'factura', 'total'],
                              'orden' => ['c' => 'codigo_predio', 'd' => 'asc']]],
            ],
        ];
    }

    /* =====================================================================
     * AYUDAS
     * ===================================================================== */

    /**
     * Los conceptos de la liquidación (valor_concepto1..20) con el nombre que tienen en el año más reciente
     * de conceptos_predio: cada municipio los nombra a su manera. [número => nombre].
     */
    private static function conceptos()
    {
        $nombres = [];
        try {
            $filas = DB::select('SELECT codigo, nombre FROM conceptos_predio WHERE anio = (SELECT MAX(anio) FROM conceptos_predio)');
            foreach ($filas as $f) {
                $n = (int) trim((string) $f->codigo);
                $nombre = trim((string) $f->nombre);
                if ($n >= 1 && $n <= 30 && $nombre !== '' && !preg_match('/^CONCEPTO\s*\d+$/i', $nombre)) {
                    $nombres[$n] = self::oracion($nombre);
                }
            }
        } catch (\Throwable $e) {
            // Sin la tabla: los cuatro de siempre.
        }
        if (!$nombres) {
            $nombres = [1 => 'Impuesto predial presente año', 2 => 'Intereses predial presente año',
                        3 => 'Impuesto CAR presente año', 4 => 'Intereses CAR presente año'];
        }
        ksort($nombres);
        return $nombres;
    }

    /** "IMPUESTO CAR PRESENTE AÑO" → "Impuesto CAR presente año". */
    private static function oracion($texto)
    {
        $t = mb_strtolower($texto, 'UTF-8');
        $t = mb_strtoupper(mb_substr($t, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($t, 1, null, 'UTF-8');
        return preg_replace_callback('/\b(car|iva|ipc)\b/u', function ($m) { return mb_strtoupper($m[1], 'UTF-8'); }, $t);
    }

    /** Opciones de una lista, leídas de la base: [[valor, texto], ...]. Vacía si la consulta falla. */
    private static function lista($sql)
    {
        $o = [];
        try {
            foreach (DB::select($sql) as $f) {
                $v = is_numeric($f->v) ? (int) $f->v : trim((string) $f->v);
                $o[] = [$v, trim((string) $f->t)];
            }
        } catch (\Throwable $e) {
            // Una base sin ese catálogo: el filtro sale sin opciones.
        }
        return $o;
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\Informes\Catalogo;
use App\Support\Informes\Constructor;
use App\Support\Informes\InformeException;
use App\Support\Informes\XlsxSimple;
use App\Support\PdfIdentidad;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PDF;

/**
 * INFORME GENERAL (2026-11-30): un informe que se arma libremente desde la pantalla de Informes.
 *
 * La persona elige de qué quiere el informe (predios o vigencias), los filtros, las columnas, si lo
 * agrupa y el orden; lo ve en pantalla y lo descarga en Excel o PDF. Lo que se puede pedir es la lista
 * cerrada de App\Support\Informes\Catalogo y el SQL lo arma App\Support\Informes\Constructor.
 *
 * Solo para el Administrador (tipo de usuario 1): el informe deja descargar el padrón completo con
 * nombres e identificaciones. Solo lee: no escribe en la base ni toca los cálculos.
 */
class InformeGeneralController extends Controller
{
    const TIPO_ADMINISTRADOR = 1;

    /** ¿Quién puede usar el Informe general? */
    public static function permitido(Request $request)
    {
        return $request->session()->exists('userid')
            && (int) $request->session()->get('id_tipo_usuario') === self::TIPO_ADMINISTRADOR;
    }

    /** Respuesta de rechazo si no hay sesión o no es administrador; null si puede seguir. */
    private function rechazo(Request $request)
    {
        if (!$request->session()->exists('userid')) {
            return response()->json(['ok' => false, 'mensaje' => 'La sesión terminó. Vuelva a iniciar sesión.'], 401);
        }
        if (!self::permitido($request)) {
            return response()->json(['ok' => false, 'mensaje' => 'El Informe general es solo para el Administrador.'], 403);
        }
        return null;
    }

    private function error(\Throwable $e)
    {
        if ($e instanceof InformeException) {
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }
        Log::error('Informe general: ' . $e->getMessage(), ['en' => $e->getFile() . ':' . $e->getLine()]);
        return response()->json(['ok' => false, 'mensaje' => 'No se pudo generar el informe. Intente de nuevo; si continúa, informe a soporte.'], 500);
    }

    /** Lo que la pantalla necesita para armar el informe: fuentes, columnas, filtros y plantillas. */
    public function catalogo(Request $request)
    {
        if ($r = $this->rechazo($request)) { return $r; }
        try {
            return response()->json(['ok' => true] + Catalogo::paraPantalla());
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    /** Una página de la vista previa, con el total de filas y las sumas. */
    public function vista(Request $request)
    {
        if ($r = $this->rechazo($request)) { return $r; }
        try {
            $informe = Constructor::desdeJson($request->input('config'));
            $total = $informe->contar();
            $porPagina = (int) $request->input('porPagina', Catalogo::FILAS_POR_PAGINA[0]);
            if (!in_array($porPagina, Catalogo::FILAS_POR_PAGINA, true)) { $porPagina = Catalogo::FILAS_POR_PAGINA[0]; }
            $paginas = max(1, (int) ceil($total / $porPagina));
            $pagina = max(1, min($paginas, (int) $request->input('pagina', 1)));

            $columnas = [];
            foreach ($informe->columnas() as $c) {
                $columnas[] = ['c' => $c['c'], 't' => $c['t'], 'tipo' => $c['tipo'], 'suma' => $c['suma'], 'alias' => $c['alias']];
            }
            return response()->json([
                'ok' => true,
                'columnas' => $columnas,
                'filas' => $total > 0 ? $informe->pagina($pagina, $porPagina) : [],
                'total' => $total,
                'totales' => $total > 0 ? $informe->totales() : [],
                'pagina' => $pagina,
                'paginas' => $paginas,
                'porPagina' => $porPagina,
                'agrupado' => $informe->agrupado(),
                'orden' => $informe->ordenado(),
                'fila' => [$informe->nombreFila(1), $informe->nombreFila(2)],
                'descripcion' => $informe->descripcion(),
            ]);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    /** El informe completo en Excel. */
    public function excel(Request $request)
    {
        if ($r = $this->rechazo($request)) { return $r; }
        try {
            $informe = Constructor::desdeJson($request->input('config'));
            $columnas = $informe->columnas();
            $total = $informe->contar();
            if ($total === 0) { throw new InformeException('El informe no trae ninguna fila con esos filtros.'); }
            if ($total > Catalogo::MAX_FILAS_EXCEL) {
                throw new InformeException('El informe trae ' . number_format($total, 0, ',', '.') . ' filas y el Excel admite hasta '
                    . number_format(Catalogo::MAX_FILAS_EXCEL, 0, ',', '.') . '. Agregue un filtro (por ejemplo, un rango de años o de fechas).');
            }
            if ($total * count($columnas) > Catalogo::MAX_CELDAS_EXCEL) {
                throw new InformeException('El informe es demasiado grande para un solo Excel (' . number_format($total, 0, ',', '.')
                    . ' filas por ' . count($columnas) . ' columnas). Quite columnas o agregue un filtro.');
            }
            @ini_set('memory_limit', '1024M');
            @set_time_limit(300);

            $id = PdfIdentidad::datos();
            $ahora = Carbon::now('America/Bogota');
            $x = new XlsxSimple('Informe', ltrim((string) $id['c']['oscuro'], '#'));
            $n = count($columnas);
            $ultima = XlsxSimple::columna($n);

            $x->texto(1, 1, 'Informe general de ' . mb_strtolower($informe->tituloFuente(), 'UTF-8'), XlsxSimple::TITULO);
            $x->texto(2, 1, $id['nombre'] . ($id['nit'] !== '' ? ' · NIT ' . $id['nit'] : '') . ' · Impuesto predial', XlsxSimple::SUBTITULO);
            $descripcion = $informe->descripcion();
            $x->texto(3, 1, $descripcion ? 'Filtros: ' . implode(' | ', $descripcion) : 'Sin filtros', XlsxSimple::SUBTITULO);
            $x->texto(4, 1, 'Generado el ' . $ahora->format('d/m/Y') . ' a las ' . $ahora->format('H:i') . ' · '
                . number_format($total, 0, ',', '.') . ' ' . $informe->nombreFila($total)
                . ($informe->agrupado() ? ' agrupadas' : ''), XlsxSimple::SUBTITULO);

            $cab = 6;
            $anchos = [];
            foreach ($columnas as $i => $c) {
                $x->texto($cab, $i + 1, $c['t'], XlsxSimple::ENCABEZADO);
                $anchos[] = max(10, min(60, (int) $c['ancho']));
            }
            $x->anchos($anchos);
            $x->congelarDebajoDe($cab);

            $estilo = ['texto' => XlsxSimple::TEXTO, 'entero' => XlsxSimple::CENTRADO, 'dinero' => XlsxSimple::PESOS,
                       'decimal' => XlsxSimple::DECIMAL, 'fecha' => XlsxSimple::FECHA];
            $filas = $informe->recorrer(function ($fila, $k) use ($x, $columnas, $cab, $estilo) {
                $r = $cab + 1 + $k;
                foreach ($columnas as $i => $c) {
                    $v = $fila[$i];
                    $s = $estilo[$c['tipo']];
                    if ($v === null)                 { $x->texto($r, $i + 1, '', $s); }
                    elseif ($c['tipo'] === 'fecha')  { $x->fecha($r, $i + 1, $v, $s); }
                    elseif ($c['tipo'] === 'texto')  { $x->texto($r, $i + 1, $v, $s); }
                    else                             { $x->numero($r, $i + 1, $v, $s); }
                }
            }, Catalogo::MAX_FILAS_EXCEL);

            $fin = $cab + $filas;
            $x->autofiltro('A' . $cab . ':' . $ultima . $fin);
            // Totales con SUBTOTAL: siguen a los filtros que se apliquen en Excel.
            $totales = $informe->totales();
            if ($totales) {
                $t = $fin + 1;
                foreach ($columnas as $i => $c) {
                    $col = XlsxSimple::columna($i + 1);
                    if ($c['suma']) {
                        $x->formula($t, $i + 1, 'SUBTOTAL(109,' . $col . ($cab + 1) . ':' . $col . $fin . ')',
                            $c['tipo'] === 'dinero' ? XlsxSimple::TOTAL_PESOS : XlsxSimple::TOTAL_NUMERO,
                            isset($totales[$c['alias']]) ? $totales[$c['alias']] : 0);
                    } else {
                        $x->texto($t, $i + 1, $i === 0 ? 'Total' : '', XlsxSimple::TOTAL);
                    }
                }
            }

            $nombre = 'Informe_' . ($informe->agrupado() ? 'agrupado_' : '') . $informe->nombreFila(2) . '_' . $ahora->format('Y-m-d_Hi') . '.xlsx';
            return response($x->contenido(), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="' . $nombre . '"',
                'Cache-Control' => 'no-store',
            ]);
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }

    /** El informe en PDF (hoja horizontal). Para informes cortos: el PDF tiene tope de filas y de columnas. */
    public function pdf(Request $request)
    {
        if ($r = $this->rechazo($request)) { return $r; }
        try {
            $informe = Constructor::desdeJson($request->input('config'));
            $columnas = $informe->columnas();
            if (count($columnas) > Catalogo::MAX_COLUMNAS_PDF) {
                throw new InformeException('El PDF admite hasta ' . Catalogo::MAX_COLUMNAS_PDF . ' columnas (este informe tiene '
                    . count($columnas) . '). Quite columnas o descárguelo en Excel.');
            }
            $total = $informe->contar();
            if ($total === 0) { throw new InformeException('El informe no trae ninguna fila con esos filtros.'); }
            if ($total > Catalogo::MAX_FILAS_PDF) {
                throw new InformeException('El informe trae ' . number_format($total, 0, ',', '.') . ' filas y el PDF admite hasta '
                    . number_format(Catalogo::MAX_FILAS_PDF, 0, ',', '.') . '. Agregue un filtro o descárguelo en Excel.');
            }
            @ini_set('memory_limit', '1024M');
            @set_time_limit(300);

            $filas = [];
            $informe->recorrer(function ($fila) use (&$filas) { $filas[] = $fila; }, Catalogo::MAX_FILAS_PDF);
            $ahora = Carbon::now('America/Bogota');
            $pdf = PDF::loadView('informes.generalPDF', [
                'titulo' => 'Informe general de ' . mb_strtolower($informe->tituloFuente(), 'UTF-8'),
                'columnas' => $columnas,
                'filas' => $filas,
                'totales' => $informe->totales(),
                'descripcion' => $informe->descripcion(),
                'total' => $total,
                'nombreFila' => $informe->nombreFila($total),
                'agrupado' => $informe->agrupado(),
                'generado' => $ahora->format('d/m/Y H:i'),
            ])->setPaper('a4', 'landscape');
            return $pdf->download('Informe_' . $informe->nombreFila(2) . '_' . $ahora->format('Y-m-d_Hi') . '.pdf');
        } catch (\Throwable $e) {
            return $this->error($e);
        }
    }
}

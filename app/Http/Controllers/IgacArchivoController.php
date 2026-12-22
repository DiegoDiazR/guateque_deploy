<?php

namespace App\Http\Controllers;

use App\Support\Igac\ResolucionesIgac;
use App\Support\Permisos;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Procesos > Resoluciones IGAC > Archivo del IGAC (2026-12-07).
 *
 * Se sube el TXT de resoluciones (por bloques, desde el navegador, para no chocar con el límite de subida) y los
 * PDF; se revisa cada resolución (cómo está el predio y cómo queda) y se aplica o se deshace.
 */
class IgacArchivoController extends Controller
{
    const LINEAS_POR_BLOQUE_MAX = 1500;

    public function index(Request $request)
    {
        $idOpcion = DB::table('opciones')->where('url', 'registro_resolucion_igac')->value('id');
        $opcion = DB::table('opciones')->where('id', $idOpcion)->first();
        if (!ResolucionesIgac::instalado()) {
            return view('ResolucionesIgac.archivo', ['opcion' => $opcion, 'instalado' => false, 'cargues' => collect(), 'aplicadas' => collect(),
                'cargue' => null, 'resoluciones' => collect(), 'puedeAplicar' => false, 'resumen' => []]);
        }
        // Los archivos eliminados ya no se ofrecen (2026-12-17).
        $cargues = DB::table('igac_cargues')->where('estado', '<>', 'eliminado')->orderByDesc('id')->limit(15)->get();
        $idCargue = (int) $request->query('cargue', optional($cargues->first())->id);
        $cargue = $cargues->firstWhere('id', $idCargue) ?: DB::table('igac_cargues')->where('id', $idCargue)->where('estado', '<>', 'eliminado')->first();
        $resoluciones = $cargue
            ? collect(ResolucionesIgac::ordenar(DB::table('igac_resoluciones')->where('id_cargue', $cargue->id)->get()))
            : collect();
        $resumen = $resoluciones->groupBy('estado')->map->count()->all();

        // Listado de las resoluciones que ya se aplicaron a los predios (de todos los archivos), la más reciente primero.
        $aplicadas = DB::table('igac_resoluciones as r')
            ->leftJoin('usuarios as u', 'u.id', '=', 'r.id_usuario')
            ->where('r.estado', 'aplicada')
            ->orderByDesc('r.aplicada_en')->orderByDesc('r.id')
            ->select('r.id', 'r.resolucion', 'r.fecha', 'r.asunto', 'r.predios', 'r.pdf', 'r.aplicada_en', 'u.nombres', 'u.apellidos')
            ->get();

        return view('ResolucionesIgac.archivo', [
            'aplicadas' => $aplicadas,
            'opcion' => $opcion,
            'instalado' => true,
            'cargues' => $cargues,
            'cargue' => $cargue,
            'resoluciones' => $resoluciones,
            'resumen' => $resumen,
            'puedeAplicar' => Permisos::puede('igac.aplicar'),
            'idOpcion' => base64_encode((string) $idOpcion),
        ]);
    }

    private function responder(callable $fn)
    {
        try {
            return response()->json(['ok' => true] + (array) $fn());
        } catch (QueryException $e) { // va primero: también es una RuntimeException
            // El detalle (con la consulta) queda en el log; a la pantalla va un mensaje sin SQL.
            Log::error('IGAC: error de base de datos', ['error' => $e->getMessage()]);
            return response()->json(['ok' => false, 'mensaje' => 'La base de datos rechazó la operación y no se guardó nada. Avise a soporte (queda registrado en el log).'], 500);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'mensaje' => $e->getMessage()], 422);
        }
    }

    public function iniciar(Request $request)
    {
        return $this->responder(function () use ($request) {
            if (!ResolucionesIgac::instalado()) {
                throw new RuntimeException('Falta crear las tablas del IGAC en la base (script 2026_12_07_igac_resoluciones.sql).');
            }
            $nombre = trim((string) $request->input('archivo'));
            if ($nombre === '') {
                throw new RuntimeException('Falta el nombre del archivo.');
            }
            return ['id' => ResolucionesIgac::iniciar($nombre, $request->session()->get('userid'))];
        });
    }

    public function lineas(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            $lineas = $request->input('lineas');
            if (!is_array($lineas) || count($lineas) > self::LINEAS_POR_BLOQUE_MAX) {
                throw new RuntimeException('Bloque de líneas inválido.');
            }
            return ResolucionesIgac::agregarLineas((int) $id, $lineas, (int) $request->input('desde', 1));
        });
    }

    public function cerrar(Request $request, $id)
    {
        return $this->responder(function () use ($id) {
            $c = ResolucionesIgac::cerrar((int) $id);
            return ['cargue' => $c];
        });
    }

    public function pdf(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            $archivo = $request->file('pdf');
            if (!$archivo || !$archivo->isValid()) {
                throw new RuntimeException('No llegó el PDF (puede ser más grande de lo que deja el servidor).');
            }
            $r = ResolucionesIgac::guardarPdf((int) $id, $archivo->getClientOriginalName(), file_get_contents($archivo->getRealPath()));
            if (!$r['ok']) {
                throw new RuntimeException($r['mensaje']);
            }
            return $r;
        });
    }

    /** Abre el PDF en el navegador; con ?descargar=1 lo baja como archivo. */
    public function verPdf(Request $request, $id)
    {
        $res = DB::table('igac_resoluciones')->where('id', (int) $id)->first();
        $ruta = $res && $res->pdf ? ResolucionesIgac::carpetaPdf($res->id_cargue) . '/' . basename($res->pdf) : null;
        if (!$ruta || !is_file($ruta)) {
            abort(404);
        }
        return response()->file($ruta, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->query('descargar') ? 'attachment' : 'inline') . '; filename="' . basename($res->pdf) . '"']);
    }

    public function detalle($id)
    {
        return $this->responder(function () use ($id) {
            $plan = ResolucionesIgac::plan((int) $id);
            $plan['nombres'] = ResolucionesIgac::NOMBRES_CAMPOS + ['matricula' => 'Matrícula inmobiliaria'];
            $plan['campos_ficha'] = ResolucionesIgac::CAMPOS_FICHA;
            $plan['zonas'] = DB::table('zonas')->orderBy('id')->get();
            // Para revisar la subida tal cual (2026-12-17): lo que trae el archivo, lo que hizo al aplicarse y quién corrigió qué.
            $plan['archivo'] = ResolucionesIgac::archivoDe($plan['resolucion']);
            $plan['aplicado'] = ResolucionesIgac::aplicadoDe($plan['resolucion']);
            $plan['historial'] = ResolucionesIgac::historial((int) $id);
            $plan['campos_registro'] = array_map(function ($x) { return $x[0]; }, ResolucionesIgac::CAMPOS_REGISTRO);
            return $plan;
        });
    }

    public function aplicar(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            $r = ResolucionesIgac::aplicar((int) $id, $request->session()->get('userid'), [
                'fecha' => $request->input('fecha') ?: null,
                'asunto' => $request->has('asunto') ? (string) $request->input('asunto') : null,
                'nuevos' => (array) $request->input('nuevos', []),
                'cambios' => (array) $request->input('cambios', []),
            ]);
            return $r + ['mensaje' => 'Resolución aplicada a ' . $r['predios'] . ' predio(s).'];
        });
    }

    public function deshacer(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            ResolucionesIgac::deshacer((int) $id, $request->session()->get('userid'));
            return ['mensaje' => 'Resolución deshecha: los predios quedaron como estaban.'];
        });
    }

    /** Aplica en orden todas las pendientes que no tengan problemas ni pidan datos (las de predios nuevos se hacen una a una). */
    public function aplicarTodas(Request $request, $id)
    {
        @set_time_limit(600);
        return $this->responder(function () use ($request, $id) {
            $hechas = 0;
            $saltadas = [];
            $pendientes = ResolucionesIgac::ordenar(DB::table('igac_resoluciones')->where('id_cargue', (int) $id)->where('estado', 'pendiente')->get());
            foreach ($pendientes as $res) {
                $plan = ResolucionesIgac::plan($res->id);
                // Las que tienen avisos (código que cambia, predio anulado que vuelve...) las mira una persona.
                if (!$plan['puede_aplicar'] || $plan['pide_datos'] || $plan['tiene_avisos'] || !$res->fecha || trim((string) $res->asunto) === '') {
                    $saltadas[] = $res->resolucion;
                    continue;
                }
                try {
                    ResolucionesIgac::aplicar($res->id, $request->session()->get('userid'));
                    $hechas++;
                } catch (RuntimeException $e) {
                    if ($e instanceof QueryException) {
                        Log::error('IGAC: error de base de datos al aplicar ' . $res->resolucion, ['error' => $e->getMessage()]);
                    }
                    $saltadas[] = $res->resolucion;
                }
            }
            return ['aplicadas' => $hechas, 'saltadas' => $saltadas,
                'mensaje' => $hechas . ' resolución(es) aplicada(s); ' . count($saltadas) . ' quedan para revisar una a una (predios nuevos, sin fecha o sin asunto, con avisos o que esperan a otra).'];
        });
    }

    /** Elimina un archivo de la lista. Lo que ya se aplicó sigue aplicado y se puede consultar o deshacer (2026-12-22). */
    public function eliminarCargue(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            $r = ResolucionesIgac::eliminarCargue((int) $id, $request->session()->get('userid'));
            return ['mensaje' => 'Archivo ' . $r['archivo'] . ' eliminado de la lista (' . $r['resoluciones'] . ' resolución(es) sin aplicar). Ningún predio cambió.'
                . ($r['aplicadas'] ? ' ' . $r['aplicadas'] . ' ya aplicada(s) siguen en "Resoluciones aplicadas".' : '')
                . ($r['devueltas'] ? ' ' . $r['devueltas'] . ' resolución(es) que este archivo había reemplazado vuelven a estar pendientes en el archivo anterior.' : '')];
        });
    }

    /** En qué resoluciones está un predio (2026-12-22). */
    public function buscar(Request $request)
    {
        return $this->responder(function () use ($request) {
            return ResolucionesIgac::buscarPredioEnResoluciones($request->query('q'));
        });
    }

    /** Corrige el asunto y la fecha de una resolución (2026-12-17). */
    public function datos(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            $r = ResolucionesIgac::guardarDatos((int) $id, $request->session()->get('userid'), (string) $request->input('asunto'), (string) $request->input('fecha'));
            return ['mensaje' => $r['cambio'] ? 'Datos de la resolución guardados.' : 'No había nada que cambiar.'];
        });
    }

    /** Corrige datos que vinieron mal en el archivo, antes de aplicar (2026-12-17). */
    public function corregir(Request $request, $id)
    {
        return $this->responder(function () use ($request, $id) {
            $r = ResolucionesIgac::corregirRegistro((int) $id, $request->session()->get('userid'), (array) $request->input('cambios', []));
            return ['mensaje' => $r['corregidos'] ? 'Datos del archivo corregidos (' . $r['corregidos'] . ' registro(s)). Revise de nuevo antes de aplicar.' : 'No había nada que cambiar.'];
        });
    }
}

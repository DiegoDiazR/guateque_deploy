<?php

namespace App\Http\Middleware;

use App\Support\Permisos;
use Closure;
use Illuminate\Http\Request;

/**
 * Solo deja entrar a una pantalla si el rol del usuario tiene esa opción en su menú (2026-12-07).
 * Uso: ->middleware('opcion') toma la url del primer segmento (registro_predios/...);
 *      ->middleware('opcion:registro_usuarios') para las acciones (POST) de una pantalla.
 */
class OpcionMenu
{
    public function handle(Request $request, Closure $next, $url = null)
    {
        if (!$request->session()->exists('userid')) {
            return redirect('/');
        }
        $url = $url ?: $request->segment(1);
        if (!Permisos::tieneOpcion($url)) {
            $mensaje = 'Su rol no tiene acceso a esta pantalla. Pídaselo al Administrador.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => $mensaje, 'mensaje' => $mensaje], 403);
            }
            if ($request->isMethod('get')) {
                return redirect('/profile')->with(['fail' => $mensaje]);
            }
            return back()->with(['fail' => $mensaje]);
        }
        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\Permisos;
use Closure;
use Illuminate\Http\Request;

/**
 * Uso en rutas: ->middleware('permiso:predios.editar').
 * Reemplaza al filtro nooperador (2026-12-07): ahora cada rol tiene sus acciones, que el Administrador marca en Roles.
 */
class Permiso
{
    public function handle(Request $request, Closure $next, $clave)
    {
        if (!$request->session()->exists('userid')) {
            return redirect('/');
        }
        if (!Permisos::puede($clave)) {
            $titulo = Permisos::ACCIONES[$clave][0] ?? $clave;
            $mensaje = 'Su rol no tiene permiso para: ' . $titulo . '. Pídaselo al Administrador.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => $mensaje, 'mensaje' => $mensaje], 403);
            }
            return back()->with(['fail' => $mensaje, 'tab_current' => 'li-section-bar-2']);
        }
        return $next($request);
    }
}

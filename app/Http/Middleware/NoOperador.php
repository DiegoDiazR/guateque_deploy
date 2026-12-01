<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Cierra al Operador (tipo de usuario 2) las acciones que cambian un predio (2026-11-30).
 *
 * El Operador solo consulta el predio y genera la factura y el paz y salvo. La pantalla ya no le muestra
 * "Nuevo predio" ni los botones de editar, anular o acuerdo de pago; este filtro hace que tampoco pueda
 * llegar a esas acciones escribiendo la dirección o repitiendo una petición.
 */
class NoOperador
{
    const TIPO_OPERADOR = 2;

    public static function esOperador(Request $request)
    {
        return (int) $request->session()->get('id_tipo_usuario') === self::TIPO_OPERADOR;
    }

    public function handle(Request $request, Closure $next)
    {
        if (self::esOperador($request)) {
            $mensaje = 'Su usuario (Operador) no puede crear ni modificar predios. Pídaselo al Administrador.';
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => $mensaje, 'mensaje' => $mensaje], 403);
            }
            return back()->with(['fail' => $mensaje, 'tab_current' => 'li-section-bar-2']);
        }
        return $next($request);
    }
}

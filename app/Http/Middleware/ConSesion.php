<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Exige haber entrado a la plataforma (2026-12-07): para rutas que cambian datos y antes no lo revisaban. */
class ConSesion
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->session()->exists('userid')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => 'La sesión terminó. Vuelva a entrar.', 'mensaje' => 'La sesión terminó. Vuelva a entrar.'], 401);
            }
            return redirect('/');
        }
        return $next($request);
    }
}

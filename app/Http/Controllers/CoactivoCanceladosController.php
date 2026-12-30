<?php

namespace App\Http\Controllers;

use App\Support\CoactivoCancelados;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use RuntimeException;

/**
 * Predios > Otras operaciones > Predios cancelados en cobro coactivo (2026-12-29). Solo el Administrador (ver las rutas).
 *
 * Un predio cancelado no sale en la pantalla Predios ni en el portal de pagos. Los años en cobro coactivo que se quedaron
 * en él se facturan desde aquí.
 */
class CoactivoCanceladosController extends Controller
{
    public function index(Request $request)
    {
        $opcion = DB::table('opciones')->where('url', 'registro_predios')->first();
        $buscar = trim((string) $request->query('buscar'));
        $id = (int) $request->query('predio');
        list($desde, $hasta) = self::fechas();
        return view('predios.coactivo_cancelados', [
            'opcion' => $opcion,
            'idOpcion' => $opcion ? base64_encode((string) $opcion->id) : null,
            'instalado' => CoactivoCancelados::hayEtapa(),
            'buscar' => $buscar,
            'abierto' => $id,
            'detalle' => $id ? CoactivoCancelados::detalle($id) : null,
            'lista' => $id ? null : CoactivoCancelados::lista($buscar),
            'fechaMin' => $desde->toDateString(),
            'fechaMax' => $hasta->toDateString(),
            'fechaSugerida' => $desde->copy()->addDay()->min($hasta)->toDateString(),
        ]);
    }

    /** La fecha hasta la que se puede pagar: de hoy al 31 de diciembre, como en la pantalla Predios. */
    private static function fechas()
    {
        $hoy = Carbon::today();
        return [$hoy, Carbon::create($hoy->year, 12, 31)->startOfDay()];
    }

    public function facturar(Request $request, $id)
    {
        try {
            $fecha = (string) $request->input('fecha_pago');
            list($desde, $hasta) = self::fechas();
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha < $desde->toDateString() || $fecha > $hasta->toDateString() || !checkdate((int) substr($fecha, 5, 2), (int) substr($fecha, 8, 2), (int) substr($fecha, 0, 4))) {
                throw new RuntimeException('La fecha de pago debe estar entre hoy y el 31 de diciembre de ' . $hasta->year . '.');
            }
            $propietario = (string) $request->input('propietario', '-1');
            if ($propietario !== '-1' && (!ctype_digit($propietario) || !DB::table('predios_propietarios')->where('id', $propietario)->where('id_predio', $id)->exists())) {
                throw new RuntimeException('Ese propietario no es de este predio. Vuelva a abrir la página.');
            }
            return DB::transaction(function () use ($request, $id, $fecha, $propietario) {
                $vigencias = CoactivoCancelados::validar($id, (array) $request->input('anios', []));
                if ($vigencias['numero_nuevo']) {
                    DB::table('predios_pagos')->whereIn('id', $vigencias['ids'])->update(['factura_pago' => null]);
                }
                $pdf = CoactivoCancelados::sinTocarLosDemas($id, $vigencias['ids'], function () use ($request, $id, $vigencias, $fecha, $propietario) {
                    return app(PrediosController::class)->facturaPredioCancelado($request, $id, $vigencias, $fecha, $propietario);
                });
                // La factura devuelve null si algo falló: así no queda nada a medias.
                if (!$pdf || DB::table('predios_pagos')->whereIn('id', $vigencias['ids'])->whereNull('factura_pago')->exists()) {
                    throw new RuntimeException('No se pudo generar la factura y no se guardó nada. Intente otra vez; si sigue igual, avise a soporte.');
                }
                return $pdf;
            });
        } catch (PDOException $e) { // va primero: los errores de la base también son RuntimeException
            Log::error('Coactivo de predio cancelado: error de base de datos', ['predio' => $id, 'error' => $e->getMessage()]);
            return response()->json(['mensaje' => 'La base de datos rechazó la operación y no se guardó nada. Avise a soporte (queda registrado en el log).'], 500);
        } catch (RuntimeException $e) {
            return response()->json(['mensaje' => $e->getMessage()], 422);
        }
    }
}

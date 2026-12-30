<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AcuerdosController;
use App\Http\Controllers\IgacArchivoController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\AdministracionController;
use App\Http\Controllers\AniosController;
use App\Http\Controllers\BancosController;
use App\Http\Controllers\ChangePasswordController;
use App\Http\Controllers\ClasesMutacionController;
use App\Http\Controllers\ClasesPredioController;
use App\Http\Controllers\CoactivoCanceladosController;
use App\Http\Controllers\ConceptosPredioController;
use App\Http\Controllers\DescuentosController;
use App\Http\Controllers\ErrorRequestController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PagosController;
use App\Http\Controllers\InformeGeneralController;
use App\Http\Controllers\PrediosController;
use App\Http\Controllers\TarifasPredialController;
use App\Http\Controllers\TasasInteresController;
use App\Http\Controllers\TiposPredioController;
use App\Http\Controllers\ResolucionesIgacController;
use App\Http\Controllers\PrediosExencionesController;
use App\Http\Controllers\PrediosPrescripcionesController;
use App\Http\Controllers\PrediosTarifaController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\NotasController;
use App\Http\Controllers\QrValidationController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// QR Validation Route - Public access
Route::get('validate-qr/{token}', [QrValidationController::class, 'validateQr'])->name('qr.validate');

// Temporary debug route
Route::middleware('sesion')->get('test-db', function() {
    return response()->json([
        'pagos_columns' => \Illuminate\Support\Facades\DB::select("SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'pagos'"),
        'predios_acuerdos_pago_detalle_columns' => \Illuminate\Support\Facades\DB::select("SELECT COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'predios_acuerdos_pago_detalle'")
    ]);
});

// Route::get('/', function () {
//     return view('auth.login');
// });
Route::get('/', [LoginController::class, 'login']);
Route::get('logout', [LoginController::class, 'logout'])->name('auth.logout');

//Login
Route::post('checkLogin', [LoginController::class, 'checkLogin'])->name('auth.checkLogin')->middleware('checkdb');
Route::get('profile', [LoginController::class, 'profile'])->middleware('checkdb');

Route::get('cambiar_password', [ChangePasswordController::class, 'index'])->name('auth.index_change_pass')->middleware('checkdb');
Route::post('changepass', [ChangePasswordController::class, 'changepass'])->name('auth.change_pass')->middleware('checkdb');

//AcuerdosController
Route::get('registro_acuerdos/{id}', [AcuerdosController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_acuerdos', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_acuerdos', [AcuerdosController::class, 'store'])->name('acuerdos.create_acuerdo')->middleware(['checkdb', 'opcion:registro_acuerdos']);
Route::post('update_acuerdos', [AcuerdosController::class, 'update'])->name('acuerdos.update_acuerdos')->middleware(['checkdb', 'opcion:registro_acuerdos']);
// Route::post('delete_acuerdos', [AcuerdosController::class, 'destroy'])->name('acuerdos.delete_acuerdos')->middleware('checkdb');

// Route::post('/get_factura', [AcuerdosController::class, 'get_factura']);
// Route::post('/get_factura_anio', [AcuerdosController::class, 'get_factura_anio']);
Route::post('/list/acuerdos', [AcuerdosController::class, 'list_acuerdos']);
Route::post('/list/acuerdo-detalle', [AcuerdosController::class, 'list_acuerdo_detalle']);
Route::post('/list/acuerdo-anios', [AcuerdosController::class, 'list_acuerdo_anios']);
Route::get('/export-excel-acuerdos/{fechainicial}/{fechafinal}',[AcuerdosController::class, 'exportExcelAcuerdos']);
Route::get('/export-excel-acuerdo-detalle/{id_acuerdo}',[AcuerdosController::class, 'exportExcelAcuerdoDetalle']);
Route::post('/store/acuerdos_delete', [AcuerdosController::class, 'store_acuerdos_delete'])->middleware('opcion:registro_acuerdos');
Route::get('generate_factura_acuerdo_pdf/{id}/{tmp}/{lista_cuotas}/{fecha_hasta?}', [AcuerdosController::class, 'generate_factura_acuerdo_pdf'])->middleware('checkdb');
Route::get('regenerate_factura_acuerdo_pdf/{id_acuerdo_detalle}', [AcuerdosController::class, 'regenerate_factura_acuerdo_pdf'])->middleware('checkdb');

//Administracion
Route::get('registro_usuarios/{id}', [AdministracionController::class, 'registro_usuarios'])->middleware(['checkdb', 'opcion']);
Route::get('registro_usuarios', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('createusu', [AdministracionController::class, 'createusu'])->name('admin.create_usu')->middleware(['checkdb', 'opcion:registro_usuarios']);
Route::post('updateusu', [AdministracionController::class, 'updateusu'])->name('admin.update_usu')->middleware(['checkdb', 'opcion:registro_usuarios']);
Route::post('deleteusu', [AdministracionController::class, 'deleteusu'])->name('admin.delete_usu')->middleware(['checkdb', 'opcion:registro_usuarios']);

// Roles con permisos (2026-12-07)
Route::get('registro_roles/{id}', [RolesController::class, 'index'])->middleware(['checkdb', 'opcion']);
Route::get('registro_roles', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');
Route::post('roles/crear', [RolesController::class, 'crear'])->name('roles.crear')->middleware(['checkdb', 'opcion:registro_roles']);
Route::post('roles/guardar', [RolesController::class, 'guardar'])->name('roles.guardar')->middleware(['checkdb', 'opcion:registro_roles']);
Route::post('roles/eliminar', [RolesController::class, 'eliminar'])->name('roles.eliminar')->middleware(['checkdb', 'opcion:registro_roles']);

//AniosController
Route::get('registro_anios/{id}', [AniosController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_anios', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_anios', [AniosController::class, 'store'])->name('anios.create_anios')->middleware(['checkdb', 'opcion:registro_anios']);
Route::post('update_anios', [AniosController::class, 'update'])->name('anios.update_anios')->middleware(['checkdb', 'opcion:registro_anios']);
Route::post('delete_anios', [AniosController::class, 'destroy'])->name('anios.delete_anios')->middleware(['checkdb', 'opcion:registro_anios']);

//BancosController
Route::get('registro_bancos/{id}', [BancosController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_bancos', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_bancos', [BancosController::class, 'store'])->name('bancos.create_bancos')->middleware(['checkdb', 'opcion:registro_bancos']);
Route::post('update_bancos', [BancosController::class, 'update'])->name('bancos.update_bancos')->middleware(['checkdb', 'opcion:registro_bancos']);
Route::post('delete_bancos', [BancosController::class, 'destroy'])->name('bancos.delete_bancos')->middleware(['checkdb', 'opcion:registro_bancos']);

//ClasesMutacionController
Route::get('registro_clasesmutacion/{id}', [ClasesMutacionController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_clasesmutacion', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_clasesmutacion', [ClasesMutacionController::class, 'store'])->name('clasesmutacion.create_clasesmutacion')->middleware(['checkdb', 'opcion:registro_clasesmutacion']);
Route::post('update_clasesmutacion', [ClasesMutacionController::class, 'update'])->name('clasesmutacion.update_clasesmutacion')->middleware(['checkdb', 'opcion:registro_clasesmutacion']);
Route::post('delete_clasesmutacion', [ClasesMutacionController::class, 'destroy'])->name('clasesmutacion.delete_clasesmutacion')->middleware(['checkdb', 'opcion:registro_clasesmutacion']);

//ClasesPredioController
Route::get('registro_clasespredio/{id}', [ClasesPredioController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_clasespredio', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_clasespredio', [ClasesPredioController::class, 'store'])->name('clasespredio.create_clasespredio')->middleware(['checkdb', 'opcion:registro_clasespredio']);
Route::post('update_clasespredio', [ClasesPredioController::class, 'update'])->name('clasespredio.update_clasespredio')->middleware(['checkdb', 'opcion:registro_clasespredio']);
Route::post('delete_clasespredio', [ClasesPredioController::class, 'destroy'])->name('clasespredio.delete_clasespredio')->middleware(['checkdb', 'opcion:registro_clasespredio']);

//ConceptosPredioController
Route::get('registro_conceptospredio/{id}', [ConceptosPredioController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_conceptospredio', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_conceptospredio', [ConceptosPredioController::class, 'store'])->name('conceptospredio.create_conceptospredio')->middleware(['checkdb', 'opcion:registro_conceptospredio']);
Route::post('update_conceptospredio', [ConceptosPredioController::class, 'update'])->name('conceptospredio.update_conceptospredio')->middleware(['checkdb', 'opcion:registro_conceptospredio']);
Route::post('delete_conceptospredio', [ConceptosPredioController::class, 'destroy'])->name('conceptospredio.delete_conceptospredio')->middleware(['checkdb', 'opcion:registro_conceptospredio']);

//DescuentosController
Route::get('registro_descuentos/{id}', [DescuentosController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_descuentos', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_descuentos', [DescuentosController::class, 'store'])->name('descuentos.create_descuentos')->middleware(['checkdb', 'opcion:registro_descuentos']);
Route::post('update_descuentos', [DescuentosController::class, 'update'])->name('descuentos.update_descuentos')->middleware(['checkdb', 'opcion:registro_descuentos']);
Route::post('delete_descuentos', [DescuentosController::class, 'destroy'])->name('descuentos.delete_descuentos')->middleware(['checkdb', 'opcion:registro_descuentos']);

//NotasController
Route::get('registro_notas/{id}', [NotasController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_notas', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_nota_factura', [NotasController::class, 'store'])->name('notas.create_nota_factura')->middleware(['checkdb', 'opcion:registro_notas']);
// Route::get('generate_nota_factura_pdf/{id_predio}', [PrediosController::class, 'generate_nota_factura_pdf'])->middleware('checkdb');

Route::post('/get_factura', [NotasController::class, 'get_factura']);
Route::post('/get_factura_anio', [NotasController::class, 'get_factura_anio']);
Route::post('/list/notas', [NotasController::class, 'list_notas']);
Route::get('/export-excel-notas/{fechainicial}/{fechafinal}',[NotasController::class, 'exportExcelNotas']);
Route::post('/store/notas_delete', [NotasController::class, 'store_notas_delete'])->middleware('opcion:registro_notas');

//PagosController
Route::get('registro_pagos/{id}', [PagosController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_pagos', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_pagos', [PagosController::class, 'store'])->name('pagos.create_pagos')->middleware(['checkdb', 'opcion:registro_pagos']);
Route::post('update_pagos', [PagosController::class, 'update'])->name('pagos.update_pagos')->middleware(['checkdb', 'opcion:registro_pagos']);
Route::post('delete_pagos', [PagosController::class, 'destroy'])->name('pagos.delete_pagos')->middleware(['checkdb', 'opcion:registro_pagos']);
Route::post('/store/pagos_delete', [PagosController::class, 'store_pagos_delete'])->middleware('opcion:registro_pagos');
Route::post('/store/pagos_edit', [PagosController::class, 'store_pagos_edit'])->middleware('opcion:registro_pagos');

//lista de pagos
Route::post('/list/pagos_fecha', [PagosController::class, 'list_pagos_fecha']);
Route::post('/get_info_pago', [PagosController::class, 'get_info_pago']);
// recibo
Route::post('/get_info_recibo', [PagosController::class, 'get_info_recibo']);
Route::get('/export-pagos/{fechainicial}/{fechafinal}/{bancoinicial}/{bancofinal}',[PagosController::class, 'exportPagos']);


//PrediosController
Route::get('registro_predios/{id}', [PrediosController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_predios', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_predios', [PrediosController::class, 'store'])->name('predios.create_predios')->middleware(['checkdb', 'permiso:predios.crear']);
Route::post('update_predios', [PrediosController::class, 'update'])->name('predios.update_predios')->middleware(['checkdb', 'permiso:predios.editar']);
Route::post('delete_predios', [PrediosController::class, 'destroy'])->name('predios.delete_predios')->middleware(['checkdb', 'permiso:predios.anular']);
Route::post('prescribe_predios', [PrediosController::class, 'prescribe'])->name('predios.prescribe_predios')->middleware(['checkdb', 'permiso:predios.editar']);

Route::get('/show/predios_datos', [PrediosController::class, 'show_predios_datos']);
Route::get('generate_factura_pdf/{id}/{tmp}/{anios}/{fecha_pago}/{informativa}/{propietario}/{vigencias}', [PrediosController::class, 'generate_factura_pdf'])->middleware('checkdb');
// Route::get('generate_factura_pdf/{id}/{vistaPrevia}/{anio}/{cuotas}/{fecha_pago}', [PrediosController::class, 'generate_factura_pdf'])->middleware('checkdb');
Route::get('generate_paz_pdf/{id}/{destino}/{fecha}/{valor}', [PrediosController::class, 'generate_paz_pdf'])->middleware('checkdb');
Route::get('generate_avaluos_predio_pdf/{id}', [PrediosController::class, 'generate_avaluos_predio_pdf'])->middleware('checkdb');
Route::get('generate_estado_cuenta_predio_pdf/{id}', [PrediosController::class, 'generate_estado_cuenta_predio_pdf'])->middleware('checkdb');
Route::get('/autocomplete', [PrediosController::class, 'autocomplete']);
Route::get('/autocomplete_check', [PrediosController::class, 'autocomplete_check']);
Route::post('/get_predio', [PrediosController::class, 'get_predio']);
Route::post('/avaluos_predio', [PrediosController::class, 'avaluos_predio']);
Route::post('/estado_cuenta_predio', [PrediosController::class, 'estado_cuenta_predio']);
Route::post('/get_propietario_by_identificacion', [PrediosController::class, 'get_propietario_by_identificacion']);
Route::post('/get_predios_no_calculados', [PrediosController::class, 'get_predios_no_calculados']);
Route::post('/ejecutar_calculo_batch', [PrediosController::class, 'ejecutar_calculo_batch'])->middleware('permiso:predios.consultas');
Route::post('/update_anios_factura', [PrediosController::class, 'update_anios_factura'])->middleware('opcion:registro_predios');
Route::get('/export-cartera',[PrediosController::class,'exportCartera']);
Route::get('/export-excel-exenciones/{fechainicial}/{fechafinal}',[PrediosController::class, 'exportExcelExenciones']);
Route::get('/export-excel-prescripciones/{fechainicial}/{fechafinal}',[PrediosController::class, 'exportExcelPrescripciones']);
Route::get('/export-excel-avaluos/{idpredio}',[PrediosController::class, 'exportExcelAvaluos']);
Route::get('/export-excel-estado-cuenta/{idpredio}',[PrediosController::class, 'exportExcelEstadoCuenta']);
Route::get('/informes', [PrediosController::class, 'informesIndex']);
// Informe general (2026-11-30): se arma libremente desde la pantalla de Informes. Solo el Administrador.
Route::post('/informes/general/catalogo', [InformeGeneralController::class, 'catalogo'])->middleware('checkdb');
Route::post('/informes/general/vista', [InformeGeneralController::class, 'vista'])->middleware('checkdb');
Route::post('/informes/general/excel', [InformeGeneralController::class, 'excel'])->middleware('checkdb');
Route::post('/informes/general/pdf', [InformeGeneralController::class, 'pdf'])->middleware('checkdb');
Route::get('/export-excel-recaudo-car/{fechainicial}/{fechafinal}/{bancoinicial}/{bancofinal}', [PrediosController::class, 'exportExcelRecaudoCAR']);
Route::get('/export-pdf-recaudo-car/{fechainicial}/{fechafinal}/{bancoinicial}/{bancofinal}', [PrediosController::class, 'exportPdfRecaudoCAR']);

//datos_basicos
Route::post('/store/predios_datos_basicos', [PrediosController::class, 'store_predios_datos_basicos'])->middleware('permiso:predios.editar');
//datos_propietarios
Route::post('/store/predios_datos_propietarios', [PrediosController::class, 'store_predios_datos_propietarios'])->middleware('permiso:predios.propietarios');
Route::post('/store/predios_propietarios_jerarquia', [PrediosController::class, 'store_predios_propietarios_jerarquia'])->middleware('permiso:predios.propietarios');
Route::post('/store/predios_propietarios_delete', [PrediosController::class, 'store_predios_propietarios_delete'])->middleware('permiso:predios.propietarios');
//datos_calculo
Route::post('/store/predios_datos_calculo', [PrediosController::class, 'store_predios_datos_calculo'])->middleware('permiso:predios.editar');
//datos_pagos
//Route::post('/store/predios_datos_pagos', [PrediosController::class, 'store_predios_datos_pagos']);
//datos_acuerdos_pago
Route::post('/store/predios_datos_acuerdos_pago', [PrediosController::class, 'store_predios_datos_acuerdos_pago'])->middleware('permiso:predios.editar');
//datos_abonos
Route::post('/store/predios_datos_abonos', [PrediosController::class, 'store_predios_datos_abonos'])->middleware('permiso:predios.abonos');
//procesos_historicos
Route::post('/store/predios_datos_procesos_historicos', [PrediosController::class, 'store_predios_datos_procesos_historicos'])->middleware('permiso:predios.procesos');

// Años en cobro coactivo que se quedaron en un predio cancelado: los factura solo el Administrador (2026-12-29)
Route::middleware(['checkdb', 'opcion:coactivo_cancelados'])->group(function () {
    Route::get('predios_cancelados/coactivo', [CoactivoCanceladosController::class, 'index']);
    Route::post('predios_cancelados/coactivo/{id}/factura', [CoactivoCanceladosController::class, 'facturar'])->where('id', '[0-9]+');
});

//PrediosExencionesController
Route::get('registro_exencion/{id}', [PrediosExencionesController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_exencion', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_exenciones', [PrediosExencionesController::class, 'store'])->name('prediosexenciones.create_exenciones')->middleware(['checkdb', 'opcion:registro_exencion']);
Route::get('generate_exenciones_pdf/{fecha_minima}/{fecha_maxima}', [PrediosController::class, 'generate_exenciones_pdf'])->middleware('checkdb');

// Route::post('update_exenciones', [PrediosExencionesController::class, 'update'])->name('prediosexenciones.update_exenciones')->middleware('checkdb');
// Route::post('delete_exenciones', [PrediosExencionesController::class, 'destroy'])->name('prediosexenciones.delete_exenciones')->middleware('checkdb');

//PrediosPrescripcionesController
Route::get('registro_prescripciones/{id}', [PrediosPrescripcionesController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_prescripciones', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_prescripciones', [PrediosPrescripcionesController::class, 'store'])->name('prediosprescripciones.create_prescripciones')->middleware(['checkdb', 'opcion:registro_prescripciones']);
Route::get('generate_prescripciones_pdf/{fecha_minima}/{fecha_maxima}', [PrediosController::class, 'generate_prescripciones_pdf'])->middleware('checkdb');

// Route::post('update_prescripciones', [PrediosPrescripcionesController::class, 'update'])->name('prediosprescripciones.update_prescripciones')->middleware('checkdb');
// Route::post('delete_prescripciones', [PrediosPrescripcionesController::class, 'destroy'])->name('prediosprescripciones.delete_prescripciones')->middleware('checkdb');

//PrediosTarifaController
Route::get('registro_cambio_tarifa/{id}', [PrediosTarifaController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_cambio_tarifa', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');
Route::post('create_cambio_tarifa', [PrediosTarifaController::class, 'store'])->name('predioscambiotarifa.create_cambio_tarifa')->middleware(['checkdb', 'opcion:registro_cambio_tarifa']);

//TarifasPredialController
Route::get('registro_tarifaspredial/{id}', [TarifasPredialController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_tarifaspredial', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_tarifaspredial', [TarifasPredialController::class, 'store'])->name('tarifaspredial.create_tarifaspredial')->middleware(['checkdb', 'opcion:registro_tarifaspredial']);
Route::post('update_tarifaspredial', [TarifasPredialController::class, 'update'])->name('tarifaspredial.update_tarifaspredial')->middleware(['checkdb', 'opcion:registro_tarifaspredial']);
Route::post('delete_tarifaspredial', [TarifasPredialController::class, 'destroy'])->name('tarifaspredial.delete_tarifaspredial')->middleware(['checkdb', 'opcion:registro_tarifaspredial']);

//TasasInteresController
Route::get('registro_tasasinteres/{id}', [TasasInteresController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_tasasinteres', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_tasasinteres', [TasasInteresController::class, 'store'])->name('tasasinteres.create_tasasinteres')->middleware(['checkdb', 'opcion:registro_tasasinteres']);
Route::post('update_tasasinteres', [TasasInteresController::class, 'update'])->name('tasasinteres.update_tasasinteres')->middleware(['checkdb', 'opcion:registro_tasasinteres']);
Route::post('delete_tasasinteres', [TasasInteresController::class, 'destroy'])->name('tasasinteres.delete_tasasinteres')->middleware(['checkdb', 'opcion:registro_tasasinteres']);

//TiposPredioController
Route::get('registro_tipospredio/{id}', [TiposPredioController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_tipospredio', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_tipospredio', [TiposPredioController::class, 'store'])->name('tipospredio.create_tipospredio')->middleware(['checkdb', 'opcion:registro_tipospredio']);
Route::post('update_tipospredio', [TiposPredioController::class, 'update'])->name('tipospredio.update_tipospredio')->middleware(['checkdb', 'opcion:registro_tipospredio']);
Route::post('delete_tipospredio', [TiposPredioController::class, 'destroy'])->name('tipospredio.delete_tipospredio')->middleware(['checkdb', 'opcion:registro_tipospredio']);

//ResolucionesIgacController
Route::get('registro_resolucion_igac/{id}', [ResolucionesIgacController::class, 'create'])->middleware(['checkdb', 'opcion']);
Route::get('registro_resolucion_igac', [ErrorRequestController::class, 'error_request'])->middleware('checkdb');

Route::post('create_resolucion_igac', [ResolucionesIgacController::class, 'store'])->name('resoluciones_igac.create_resolucion_igac')->middleware(['checkdb', 'opcion:registro_resolucion_igac']);
Route::post('update_resolucion_igac', [ResolucionesIgacController::class, 'update'])->name('resoluciones_igac.update_resolucion_igac')->middleware(['checkdb', 'opcion:registro_resolucion_igac']);
Route::post('delete_resolucion_igac', [ResolucionesIgacController::class, 'destroy'])->name('resoluciones_igac.delete_resolucion_igac')->middleware(['checkdb', 'opcion:registro_resolucion_igac']);

// Archivo plano del IGAC: cargue, revisión y aplicación (2026-12-07)
Route::middleware(['checkdb', 'opcion:registro_resolucion_igac'])->group(function () {
    Route::get('resoluciones_igac/archivo', [IgacArchivoController::class, 'index'])->name('igac.archivo');
    Route::get('igac/buscar', [IgacArchivoController::class, 'buscar']);
    Route::get('igac/resolucion/{id}', [IgacArchivoController::class, 'detalle'])->where('id', '[0-9]+');
    Route::get('igac/resolucion/{id}/pdf', [IgacArchivoController::class, 'verPdf'])->where('id', '[0-9]+');
    Route::middleware('permiso:igac.aplicar')->group(function () {
        Route::post('igac/cargue', [IgacArchivoController::class, 'iniciar']);
        Route::post('igac/cargue/{id}/lineas', [IgacArchivoController::class, 'lineas'])->where('id', '[0-9]+');
        Route::post('igac/cargue/{id}/cerrar', [IgacArchivoController::class, 'cerrar'])->where('id', '[0-9]+');
        Route::post('igac/cargue/{id}/pdf', [IgacArchivoController::class, 'pdf'])->where('id', '[0-9]+');
        Route::post('igac/pdf', [IgacArchivoController::class, 'pdf']);
        Route::post('igac/aplicar_todas', [IgacArchivoController::class, 'aplicarTodas']);
        Route::post('igac/resolucion/{id}/eliminar', [IgacArchivoController::class, 'eliminar'])->where('id', '[0-9]+');
        Route::post('igac/resolucion/{id}/aplicar', [IgacArchivoController::class, 'aplicar'])->where('id', '[0-9]+');
        Route::post('igac/resolucion/{id}/deshacer', [IgacArchivoController::class, 'deshacer'])->where('id', '[0-9]+');
        Route::post('igac/resolucion/{id}/datos', [IgacArchivoController::class, 'datos'])->where('id', '[0-9]+');
        Route::post('igac/resolucion/{id}/corregir', [IgacArchivoController::class, 'corregir'])->where('id', '[0-9]+');
        Route::post('igac/cargue/{id}/eliminar', [IgacArchivoController::class, 'eliminarCargue'])->where('id', '[0-9]+');
    });
});

//UploadController
Route::post('uploadFileAsobancaria', [UploadController::class, 'uploadFileAsobancaria'])->name('upload-file-asobancaria')->middleware('opcion:registro_pagos');
Route::post('uploadFileResolucion', [UploadController::class, 'uploadFileResolucion'])->name('upload-file-resolucion')->middleware('sesion');
Route::post('uploadFileResolucionList', [UploadController::class, 'uploadFileResolucionList'])->name('upload-file-resolucion-list')->middleware('sesion');

//DownloadController
Route::get('/downloadFileResolucion/{filename}', [DownloadController::class, 'downloadFileResolucion'])->name('download-file-resolucion');
Route::get('/downloadFileAcuerdo/{filename}', [DownloadController::class, 'downloadFileAcuerdo'])->name('download-file-acuerdo');


@extends('theme.default')
@section('content')
{{-- Procesos > Resoluciones IGAC > Archivo del IGAC (2026-12-07). --}}
<style>
    .igac-pasos { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; }
    .igac-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 4px 0 14px; }
    .igac-chip { border-radius: 999px; padding: 3px 12px; font-size: 13px; border: 1px solid #dfe5e8; background: #f7f9fa; }
    .igac-estado { display: inline-block; border-radius: 999px; padding: 1px 10px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .igac-estado.pendiente { background: #fff4e0; color: #8a5a00; }
    .igac-estado.aplicada { background: #e3f6ec; color: #1d6b40; }
    .igac-estado.repetida, .igac-estado.reemplazada { background: #eceff1; color: #546e7a; }
    .igac-tabla td, .igac-tabla th { vertical-align: middle !important; }
    .igac-tabla tr.sel td { background: #eef8fd; }
    .igac-progreso { margin-top: 10px; font-size: 13px; color: #45525a; min-height: 20px; }
    .igac-barra { height: 6px; background: #e8edf0; border-radius: 3px; overflow: hidden; margin-top: 6px; }
    .igac-barra span { display: block; height: 100%; width: 0; background: #2cabe3; transition: width .2s; }
    .igac-predio { border: 1px solid #e4e7ea; border-radius: 4px; padding: 12px 14px; margin-bottom: 12px; }
    .igac-predio h5 { margin: 0 0 8px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-weight: 600; }
    .igac-accion { border-radius: 3px; padding: 1px 8px; font-size: 12px; color: #fff; }
    .igac-accion.cambio { background: #2cabe3; } .igac-accion.nuevo { background: #1d9e5a; } .igac-accion.cancela { background: #d9534f; } .igac-accion.informativo { background: #8a8f98; }
    .igac-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    @media (max-width: 767px) { .igac-cols { grid-template-columns: 1fr; } }
    .igac-cols h6 { margin: 0 0 4px; font-weight: 600; color: #6b7880; text-transform: uppercase; letter-spacing: .04em; font-size: 11px; }
    .igac-cols ol { padding-left: 18px; margin: 0; }
    .igac-ficha { margin-top: 8px; font-size: 13px; }
    .igac-ficha p { margin: 0 0 4px; }
    .igac-cambios { width: 100%; font-size: 13px; margin-top: 8px; }
    .igac-cambios td { padding: 3px 6px; border-top: 1px solid #f0f2f4; }
    .igac-cambios td:first-child { color: #6b7880; width: 30%; }
    .igac-cambios .antes { text-decoration: line-through; color: #a0522d; }
    .igac-cambios .despues { color: #1d6b40; font-weight: 600; }
    .igac-aviso { font-size: 13px; color: #8a5a00; margin-top: 6px; }
    .igac-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    #igac-detalle .modal-dialog { width: 96%; max-width: 1100px; }
    .igac-estado.eliminada { background: #eceff1; color: #546e7a; }
    .igac-sin-asunto { color: #a94442; }
    .igac-bloque { border-top: 1px dashed #e4e7ea; margin-top: 10px; padding-top: 8px; }
    .igac-bloque > summary { cursor: pointer; font-size: 13px; font-weight: 600; color: #45525a; }
    .igac-txt { width: 100%; font-size: 12px; margin-top: 6px; }
    .igac-txt th { font-weight: 600; color: #6b7880; padding: 3px 6px; background: #f7f9fa; white-space: nowrap; }
    .igac-txt td { padding: 3px 6px; border-top: 1px solid #f0f2f4; }
    .igac-txt input { width: 100%; min-width: 70px; font-size: 12px; padding: 2px 4px; }
    .igac-origen { font-size: 13px; background: #f2f9fd; border: 1px solid #d6ecf7; border-radius: 4px; padding: 8px 10px; margin-top: 10px; }
    .igac-datos-res { display: grid; grid-template-columns: 1fr 180px; gap: 10px; margin-bottom: 10px; }
    @media (max-width: 767px) { .igac-datos-res { grid-template-columns: 1fr; } }
    .igac-pdf { width: 100%; height: 640px; border: 1px solid #e4e7ea; border-radius: 4px; }
    .igac-vig { width: 100%; font-size: 13px; margin: 6px 0 4px; }
    .igac-vig th { font-weight: 600; color: #6b7880; font-size: 12px; padding: 3px 6px; text-align: left; }
    .igac-vig td { padding: 4px 6px; border-top: 1px solid #f0f2f4; vertical-align: middle; }
    .igac-vig label { margin: 0; font-weight: 600; cursor: pointer; }
    .igac-vig input[type=text] { max-width: 150px; height: 28px; padding: 2px 8px; font-size: 13px; }
    .igac-coactivo { color: #a94442; font-weight: 600; }
    .igac-hallado { font-size: 12px; color: #1d5f82; }
    .igac-pago { font-size: 13px; margin: 10px 0 0; }
    @media (max-width: 767px) { .igac-tabla td.igac-ancha { white-space: normal !important; min-width: 200px; } }
    .igac-historial { font-size: 12px; color: #45525a; margin: 0; padding-left: 18px; }
</style>
<div class="container-fluid">
    <div class="row bg-title">
        <div class="col-lg-6 col-md-8 col-sm-12 col-xs-12">
            <h4 class="page-title">Archivo de resoluciones del IGAC</h4>
        </div>
        <div class="col-lg-6 col-md-4 col-sm-12 col-xs-12">
            <ol class="breadcrumb">
                @if(!empty($idOpcion))<li><a href="/registro_resolucion_igac/{{ $idOpcion }}" style="color: #fff;">Resoluciones IGAC</a></li>@endif
                <li class="active">Archivo del IGAC</li>
            </ol>
        </div>
    </div>

    @if(!$instalado)
        <div class="alert alert-warning">La base todav&iacute;a no tiene las tablas del archivo del IGAC. Hay que correr primero el script de instalaci&oacute;n (2026_12_07_igac_resoluciones.sql).</div>
    @else
    <div class="row">
        <div class="col-sm-12">
            @if($puedeAplicar)
            <div class="white-box">
                <h3 class="box-title m-b-10">Cargar un archivo nuevo</h3>
                <div class="igac-pasos">
                    <div class="form-group">
                        <label class="control-label" for="igac-txt">1. Archivo TXT de resoluciones</label>
                        <input type="file" id="igac-txt" class="form-control" accept=".txt,.TXT,text/plain">
                    </div>
                    <div class="form-group">
                        <label class="control-label" for="igac-pdfs">2. PDF de las resoluciones (puede seleccionar todos)</label>
                        <input type="file" id="igac-pdfs" class="form-control" accept=".pdf,application/pdf" multiple>
                    </div>
                    <div class="form-group">
                        <label class="control-label">&nbsp;</label>
                        <button type="button" id="igac-cargar" class="btn btn-info btn-block"><i class="fa fa-upload"></i>&nbsp; Cargar</button>
                    </div>
                </div>
                <div class="igac-progreso" id="igac-progreso" role="status" aria-live="polite"></div>
                <div class="igac-barra" id="igac-barra" style="display:none;"><span></span></div>
                <p class="text-muted m-t-10" style="font-size: 13px;">Cargar no cambia ning&uacute;n predio: solo deja las resoluciones listas para revisar. Cada una se aplica despu&eacute;s, y se puede deshacer.</p>
            </div>
            @endif

            @if($cargado)
            <div class="alert alert-info" id="igac-cargado">
                <b>{{ $cargado['archivo'] }} cargado.</b>
                {{ $cargado['por_revisar'] === 1 ? 'Trae 1 resolución por revisar.' : ($cargado['por_revisar'] ? 'Trae ' . $cargado['por_revisar'] . ' resoluciones por revisar.' : 'No trae ninguna resolución por revisar.') }}
                @if($cargado['reemplazo']){{ $cargado['reemplazo'] === 1 ? '1 ya estaba cargada y se reemplazó.' : $cargado['reemplazo'] . ' ya estaban cargadas y se reemplazaron.' }}@endif
                @if($cargado['ya_aplicadas']){{ count($cargado['ya_aplicadas']) === 1 ? 'Ya estaba aplicada, y no se cargó otra vez:' : 'Ya estaban aplicadas, y no se cargaron otra vez:' }} {{ implode(', ', array_slice($cargado['ya_aplicadas'], 0, 10)) }}{{ count($cargado['ya_aplicadas']) > 10 ? ' y ' . (count($cargado['ya_aplicadas']) - 10) . ' más' : '' }}.@endif
                @if($cargado['lineas_malas']){{ $cargado['lineas_malas'] === 1 ? 'Hay 1 línea del archivo que no se pudo leer.' : 'Hay ' . $cargado['lineas_malas'] . ' líneas del archivo que no se pudieron leer.' }}@endif
            </div>
            @endif

            <div class="white-box" id="igac-por-revisar">
                <div style="display:flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <h3 class="box-title" style="margin:0;">Resoluciones por revisar</h3>
                    @if($puedeAplicar && ($pendientes->isNotEmpty() || $aplicadas->whereNull('pdf')->isNotEmpty()))
                    <div style="display:flex; gap: 8px; flex-wrap: wrap;">
                        <label class="btn btn-default btn-outline" style="margin:0;" for="igac-mas-pdfs"><i class="fa fa-file-pdf-o"></i>&nbsp; Agregar PDF</label>
                        <input type="file" id="igac-mas-pdfs" accept=".pdf,application/pdf" multiple style="display:none;">
                        @if($pendientes->isNotEmpty())
                        @foreach($archivos as $idArchivo => $suyas)
                        <button type="button" class="btn btn-danger btn-outline igac-quitar-archivo" data-id="{{ $idArchivo }}" data-cuantas="{{ $suyas->count() }}" data-archivo="{{ $suyas[0]->archivo }}"><i class="fa fa-trash"></i>&nbsp; Eliminar las {{ $suyas->count() }} de {{ \Illuminate\Support\Str::limit($suyas[0]->archivo, 30) }}</button>
                        @endforeach
                        <button type="button" id="igac-todas" class="btn btn-success"><i class="fa fa-check-square-o"></i>&nbsp; Aplicar las que no necesitan revisi&oacute;n</button>
                        @endif
                    </div>
                    @endif
                </div>
                @if($pendientes->isEmpty())
                    <p class="text-muted m-t-10">No hay resoluciones por revisar.</p>
                @else
                    <div class="igac-chips m-t-15">
                        <span class="igac-chip">{{ $pendientes->count() }} por revisar</span>
                        @if($pendientes->whereNull('pdf')->count())<span class="igac-chip">{{ $pendientes->whereNull('pdf')->count() }} sin PDF</span>@endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover igac-tabla">
                            <thead><tr><th>Resoluci&oacute;n</th><th>Fecha</th><th>Asunto</th><th class="text-right">Predios</th><th>Archivo cargado</th><th></th></tr></thead>
                            <tbody>
                            @foreach($pendientes as $r)
                                <tr data-id="{{ $r->id }}">
                                    <td class="igac-num">{{ $r->resolucion }}</td>
                                    <td class="igac-num">{{ $r->fecha ? \Carbon\Carbon::parse($r->fecha)->format('d/m/Y') : '—' }}</td>
                                    <td class="igac-ancha" style="font-size: 13px;">@if($r->asunto){{ \Illuminate\Support\Str::limit(preg_replace('/^POR MEDIO DE LA CUAL (SE )?/i', '', $r->asunto), 70) }}@else<span class="igac-sin-asunto">{{ $r->pdf ? 'Asunto no legible en el PDF' . ($puedeAplicar ? ': escríbalo al revisar' : '') : 'Sin PDF ni asunto' }}</span>@endif</td>
                                    <td class="text-right igac-num">{{ $r->predios }}</td>
                                    <td class="igac-ancha" style="font-size: 13px;">{{ $r->archivo }}<div class="text-muted" style="font-size: 12px;">{{ \Carbon\Carbon::parse($r->cargado_el)->format('d/m/Y H:i') }}</div></td>
                                    <td class="text-right" style="white-space: nowrap;">
                                        <button type="button" class="btn btn-sm btn-default btn-outline igac-ver" data-id="{{ $r->id }}">Revisar</button>
                                        @if($puedeAplicar)<button type="button" class="btn btn-sm btn-danger btn-outline igac-quitar" data-id="{{ $r->id }}" data-resolucion="{{ $r->resolucion }}"><i class="fa fa-trash"></i>&nbsp; Eliminar</button>@endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="white-box" id="igac-aplicadas">
                <h3 class="box-title m-b-10">Resoluciones aplicadas</h3>
                @if($aplicadas->isEmpty())
                    <p class="text-muted">Todav&iacute;a no se ha aplicado ninguna resoluci&oacute;n.</p>
                @else
                    <p class="text-muted" style="font-size: 13px;">{{ $aplicadas->count() }} resoluci&oacute;n(es) aplicada(s) a los predios, de todos los archivos cargados. La m&aacute;s reciente va primero.</p>
                    <div class="form-group" style="max-width: 560px;">
                        <label class="control-label" for="igac-buscar">Buscar por n&uacute;mero de resoluci&oacute;n, asunto, c&oacute;digo del predio, c&oacute;digo anterior o matr&iacute;cula</label>
                        <input type="search" id="igac-buscar" class="form-control" maxlength="60" autocomplete="off">
                    </div>
                    <p id="igac-buscar-nota" class="text-muted" role="status" aria-live="polite" style="font-size: 13px; display: none;"></p>
                    <div class="table-responsive">
                        <table class="table table-hover igac-tabla" id="igac-tabla-aplicadas">
                            <thead><tr><th>Resoluci&oacute;n</th><th>Fecha</th><th>Asunto</th><th class="text-right">Predios</th><th>Aplicada el</th><th>Por</th><th></th></tr></thead>
                            <tbody>
                            @foreach($aplicadas as $a)
                                <tr data-aplicada="{{ $a->id }}" data-texto="{{ mb_strtolower($a->resolucion . ' ' . $a->asunto) }}">
                                    <td class="igac-num">{{ $a->resolucion }}</td>
                                    <td class="igac-num">{{ $a->fecha ? \Carbon\Carbon::parse($a->fecha)->format('d/m/Y') : '—' }}</td>
                                    <td class="igac-ancha" style="font-size: 13px;">@if($a->asunto){{ \Illuminate\Support\Str::limit(preg_replace('/^POR MEDIO DE LA CUAL (SE )?/i', '', $a->asunto), 70) }}@else<span class="igac-sin-asunto">Sin asunto{{ $puedeAplicar ? ': ábrala con Ver para escribirlo' : '' }}</span>@endif<div class="igac-hallado"></div></td>
                                    <td class="text-right igac-num">{{ $a->predios }}</td>
                                    <td class="igac-num">{{ $a->aplicada_en ? \Carbon\Carbon::parse($a->aplicada_en)->format('d/m/Y H:i') : '—' }}</td>
                                    <td style="font-size: 13px;">{{ trim(($a->nombres ?? '') . ' ' . ($a->apellidos ?? '')) ?: '—' }}</td>
                                    <td class="text-right" style="white-space: nowrap;">
                                        <button type="button" class="btn btn-sm btn-default btn-outline igac-ver" data-id="{{ $a->id }}">Ver</button>
                                        @if($a->pdf)
                                            <a class="btn btn-sm btn-info" href="/igac/resolucion/{{ $a->id }}/pdf?descargar=1"><i class="fa fa-download"></i>&nbsp; PDF</a>
                                        @else
                                            <span class="text-muted" style="font-size: 12px;">Sin PDF</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
    @endif
</div>

<div class="modal fade" id="igac-detalle" tabindex="-1" role="dialog" aria-labelledby="igac-detalle-titulo">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="igac-detalle-titulo">Resoluci&oacute;n</h4>
            </div>
            <div class="modal-body" id="igac-detalle-cuerpo"></div>
            <div class="modal-footer" id="igac-detalle-pie"></div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var PUEDE = {{ $puedeAplicar ? 'true' : 'false' }};
    var ES_ADMIN = {{ \App\Support\Permisos::tipoActual() === \App\Support\Permisos::TIPO_ADMINISTRADOR ? 'true' : 'false' }};
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var LOTE = 500;

    // Escapa también comillas: el resultado se usa dentro de atributos (data-numero="...").
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function pesos(v) { return v == null || v === '' ? '—' : '$' + Math.round(Number(v)).toLocaleString('es-CO'); }
    function num(v) { return v == null || v === '' ? '—' : Number(v).toLocaleString('es-CO'); }
    var anioCurso = new Date().getFullYear();   // el que se cobra hoy; lo confirma el servidor al abrir la resolución
    function hoyLocal() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function fechaCorta(f) { if (!f) return '—'; var p = String(f).substr(0, 10).split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }

    function pedir(metodo, url, cuerpo, esForm) {
        var op = { method: metodo, headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        if (cuerpo !== undefined) {
            if (esForm) { op.body = cuerpo; } else { op.headers['Content-Type'] = 'application/json'; op.body = JSON.stringify(cuerpo); }
        }
        return fetch(url, op).then(function (r) {
            return r.json().catch(function () { return { ok: false, mensaje: 'El servidor respondió ' + r.status + '.' }; })
                .then(function (j) { if (!r.ok || !j.ok) { throw new Error(j.mensaje || j.error || ('Error ' + r.status)); } return j; });
        });
    }

    var progreso = document.getElementById('igac-progreso');
    var barra = document.getElementById('igac-barra');
    function avance(texto, fraccion) {
        if (progreso) progreso.textContent = texto;
        if (barra) { barra.style.display = fraccion == null ? 'none' : ''; barra.firstElementChild.style.width = Math.round((fraccion || 0) * 100) + '%'; }
    }

    // El IGAC manda el TXT en Latin-1, pero puede llegar en UTF-8 (si se abrió y se guardó de nuevo). Leer un UTF-8
    // como Latin-1 convierte cada Ñ o tilde en dos letras y corre todas las columnas de la línea, así que se prueba
    // primero UTF-8 estricto y, si no lo es, Latin-1 (Windows-1252).
    function leerTexto(archivo) {
        return new Promise(function (ok, mal) {
            var fr = new FileReader();
            fr.onload = function () {
                var bytes = new Uint8Array(fr.result), texto;
                try {
                    texto = new TextDecoder('utf-8', { fatal: true }).decode(bytes);
                } catch (e) {
                    texto = new TextDecoder('windows-1252').decode(bytes);
                }
                ok(texto.replace(/^\uFEFF/, ''));
            };
            fr.onerror = function () { mal(new Error('No se pudo leer el archivo.')); };
            fr.readAsArrayBuffer(archivo);
        });
    }

    function subirPdfs(idCargue, archivos) {
        var lista = Array.prototype.slice.call(archivos || []);
        var hechos = 0, malos = [];
        var i = 0;
        function siguiente() {
            if (i >= lista.length) return Promise.resolve();
            var a = lista[i++];
            var f = new FormData(); f.append('pdf', a, a.name);
            return pedir('POST', idCargue ? '/igac/cargue/' + idCargue + '/pdf' : '/igac/pdf', f, true)
                .then(function () { hechos++; }, function (e) { malos.push(a.name + ': ' + e.message); })
                .then(function () { avance('PDF ' + (hechos + malos.length) + ' de ' + lista.length + '...', (hechos + malos.length) / lista.length); return siguiente(); });
        }
        // Tres a la vez.
        return Promise.all([siguiente(), siguiente(), siguiente()]).then(function () { return { hechos: hechos, malos: malos }; });
    }

    var botonCargar = document.getElementById('igac-cargar');
    if (botonCargar) botonCargar.addEventListener('click', function () {
        var txt = document.getElementById('igac-txt').files[0];
        var pdfs = document.getElementById('igac-pdfs').files;
        if (!txt) { avance('Seleccione el archivo TXT.'); return; }
        botonCargar.disabled = true;
        var idCargue;
        leerTexto(txt).then(function (texto) {
            var lineas = texto.split(/\r?\n/);
            while (lineas.length && lineas[lineas.length - 1].trim() === '') lineas.pop();
            if (!lineas.length) throw new Error('El archivo está vacío.');
            return pedir('POST', '/igac/cargue', { archivo: txt.name }).then(function (j) {
                idCargue = j.id;
                var desde = 0;
                function bloque() {
                    if (desde >= lineas.length) return Promise.resolve();
                    var parte = lineas.slice(desde, desde + LOTE);
                    var inicio = desde + 1;
                    desde += LOTE;
                    return pedir('POST', '/igac/cargue/' + idCargue + '/lineas', { desde: inicio, lineas: parte }).then(function () {
                        avance('Líneas ' + Math.min(desde, lineas.length) + ' de ' + lineas.length + '...', Math.min(desde, lineas.length) / lineas.length);
                        return bloque();
                    });
                }
                return bloque();
            });
        }).then(function () {
            avance('Armando las resoluciones...', 1);
            return pedir('POST', '/igac/cargue/' + idCargue + '/cerrar', {});
        }).then(function () {
            return pdfs && pdfs.length ? subirPdfs(idCargue, pdfs) : { hechos: 0, malos: [] };
        }).then(function (r) {
            avance('Listo.' + (r.malos.length ? ' ' + r.malos.length + ' PDF sin asociar.' : ''), null);
            if (r.malos.length) alert('PDF sin asociar:\n' + r.malos.slice(0, 15).join('\n'));
            location.href = '{{ route('igac.archivo') }}?cargue=' + idCargue;
        }).catch(function (e) {
            avance('No se pudo cargar: ' + e.message, null);
            botonCargar.disabled = false;
        });
    });

    var masPdfs = document.getElementById('igac-mas-pdfs');
    if (masPdfs) masPdfs.addEventListener('change', function () {
        if (!masPdfs.files.length) return;
        subirPdfs(null, masPdfs.files).then(function (r) {
            alert(r.hechos + (r.hechos === 1 ? ' PDF asociado.' : ' PDF asociados.') + (r.malos.length ? '\nSin asociar:\n' + r.malos.slice(0, 15).join('\n') : ''));
            location.reload();
        });
    });

    var botonTodas = document.getElementById('igac-todas');
    if (botonTodas) botonTodas.addEventListener('click', function () {
        if (!confirm('Se aplicarán, en orden de expedición, las resoluciones por revisar que tienen fecha y asunto, no crean predios, no tienen avisos y no esperan a otra. Los predios que cambian quedan con el avalúo de este año que trae la resolución. Las demás quedan para revisar una a una. ¿Seguir?')) return;
        botonTodas.disabled = true;
        botonTodas.innerHTML = '<i class="fa fa-spinner fa-spin"></i>&nbsp; Aplicando...';
        pedir('POST', '/igac/aplicar_todas', {}).then(function (j) {
            alert(j.mensaje); location.reload();
        }).catch(function (e) { alert(e.message); location.reload(); });
    });

    // El aviso del archivo recién cargado sale una sola vez: al recargar la página ya no.
    if (location.search && window.history.replaceState) history.replaceState(null, '', location.pathname);

    function listaPropietarios(lista) {
        if (!lista || !lista.length) return '<p class="text-muted">—</p>';
        return '<ol>' + lista.map(function (p) { return '<li>' + esc(p.nombre) + ' <span class="text-muted">· ' + esc(p.identificacion) + '</span></li>'; }).join('') + '</ol>';
    }

    function valorCampo(c, v) {
        if (v == null || v === '') return '—';
        if (c === 'estado') return Number(v) === 1 ? 'Activo' : 'Anulado';
        if (c === 'avaluo') return pesos(v);
        if (c.indexOf('area') === 0) return num(v);
        return esc(v);
    }

    var PARTES = ['zona','sector','comuna','barrio','manzana','terreno','condicion','edificio_torre','piso','propiedad','id_zona'];
    var VER_CREADO = ['codigo_predio','direccion','destino_economico','area_metros','area_hectareas','area_construida','avaluo','tarifa_actual','ultimo_anio_pago'];
    var editarArchivo = false;   // modo "Corregir datos del archivo" (solo pendientes)

    function filaCambio(plan, c, antes, despues, conAntes) {
        return '<tr><td>' + esc(plan.nombres[c] || c) + '</td><td>' + (conAntes ? '<span class="antes">' + valorCampo(c, antes) + '</span> &rarr; ' : '') +
               '<span class="despues">' + valorCampo(c, despues) + '</span></td></tr>';
    }

    function textoPagoOrigen(v) {
        return v.origen.map(function (o) {
            return 'código ' + esc(o.codigo_predio) + ' (' + (o.factura ? 'factura ' + esc(o.factura) : 'sin factura') + (o.fecha_pago ? ' del ' + fechaCorta(o.fecha_pago) : '') + ')';
        }).join(', ');
    }

    function textoOrigen(o) {
        return 'código ' + esc(o.codigo_predio) + ' (' + esc(o.como) + (o.estado === 0 ? ', anulado' : '') + '): último año pagado ' + esc(o.ultimo_anio_pago == null ? '—' : o.ultimo_anio_pago) +
               (o.pago_registrado ? ', pago registrado hasta ' + esc(o.pago_registrado) : '');
    }

    // Lo que trae el archivo para el predio, tal como se subió (y con lo corregido). En modo corrección, con casillas.
    function pintarArchivo(numero, plan) {
        var a = (plan.archivo || {})[numero];
        if (!a) return '';
        var editable = editarArchivo && PUEDE && plan.resolucion.estado === 'pendiente';
        var campos = plan.campos_registro || {};
        var corregido = (plan.historial || []).some(function (b) { return b.accion === 'archivo' && ((b.detalle || {}).cambios || []).some(function (c) { return c.numero_predial === numero; }); });
        var h = '<details class="igac-bloque"' + (editable ? ' open' : '') + '><summary>Datos del archivo (' + (corregido ? 'con las correcciones guardadas; lo que decía antes está en el historial' : 'tal como se subió') + ')</summary>';
        if (a.r1) {
            h += '<div class="table-responsive"><table class="igac-txt"><thead><tr><th></th><th>#</th><th>Nombre</th><th>Doc.</th><th>Documento</th><th>Dirección</th><th>Destino</th><th>Área terreno</th><th>Área constr.</th><th>Avalúo</th><th>Vigencia</th><th>Anterior</th></tr></thead><tbody>' +
                a.r1.map(function (r) {
                    function celda(c, v) {
                        return editable && campos[c] && r.cancela_inscribe === 'I' ? '<td><input type="text" data-reg="' + r.id + '" data-campo="' + c + '" data-orig="' + esc(v) + '" value="' + esc(v) + '" aria-label="' + esc(campos[c]) + '"></td>' : '<td>' + esc(v) + '</td>';
                    }
                    return '<tr><td>' + (r.cancela_inscribe === 'C' ? 'Cancela' : 'Inscribe') + '</td><td>' + esc(r.orden) + '</td>' + celda('nombre', r.nombre) + '<td>' + esc(r.tipo_documento) + '</td>' +
                        celda('documento', r.documento) + celda('direccion', r.direccion) + celda('destino', r.destino) + celda('area_terreno', r.area_terreno) + celda('area_construida', r.area_construida) +
                        '<td class="igac-num">' + pesos(r.avaluo) + '</td><td class="igac-num">' + esc((r.vigencia || '').substr(0, 10)) + '</td><td class="igac-num">' + esc(r.predial_anterior) + '</td></tr>';
                }).join('') + '</tbody></table></div>';
        }
        if (a.r2) {
            h += '<p style="font-size:12px; margin:6px 0 0;"><b>Registro 2:</b> ' + a.r2.map(function (r) { return (r.cancela_inscribe === 'C' ? 'cancela' : 'inscribe') + ' matrícula ' + esc(r.matricula || '—'); }).join(' · ') + '</p>';
        }
        if (a.r3) {
            h += '<p style="font-size:12px; margin:4px 0 0;"><b>Registro 3:</b> ' + a.r3.map(function (r) { return esc((r.vigencia || '').substr(0, 4)) + ' ' + pesos(r.avaluo) + (r.decretos ? ' (' + esc(r.decretos) + ')' : ''); }).join(' · ') + '</p>';
        }
        return h + '</details>';
    }

    // Años seguidos juntos: 2019, 2022 a 2026.
    function listaAnios(anios) {
        var tramos = [];
        anios.forEach(function (a) {
            var t = tramos[tramos.length - 1];
            if (t && t[1] === a - 1) t[1] = a; else tramos.push([a, a]);
        });
        return tramos.map(function (t) { return t[0] === t[1] ? t[0] : t[0] + (t[1] === t[0] + 1 ? ' y ' : ' a ') + t[1]; }).join(', ');
    }

    // En qué va una vigencia sin pagar.
    function procesoVigencia(v) {
        var x = [];
        if (v.coactivo) x.push('<span class="igac-coactivo">Cobro coactivo</span>');
        if (v.determinacion) x.push('En determinación');
        if (v.acuerdo) x.push('Acuerdo de pago');
        if (v.nota) x.push(esc(v.nota));
        return x.join(', ');
    }

    function textoDeuda(d, pendiente) {
        if (!d) return '<p class="text-muted">—</p>';
        var n = (d.anios || []).length, ac = d.en_acuerdo || [], co = d.en_coactivo || [], sin = d.sin_liquidar || [], filas = d.filas || [];
        var h = '<p>' + (n ? '<b>' + (pendiente ? 'Debe ' : 'Debía ') + n + (n === 1 ? ' vigencia: ' : ' vigencias: ') + esc(listaAnios(d.anios)) + '.</b>'
                           : (sin.length ? 'No tiene vigencias pendientes registradas.' : 'No tiene vigencias pendientes.')) + '</p>';
        if (n && d.en_coactivo) h += '<p>' + (co.length ? '<span class="igac-coactivo">En cobro coactivo: ' + esc(listaAnios(co)) + '.</span>' : 'Ninguna está en cobro coactivo.') + '</p>';
        if (ac.length) h += '<p>En acuerdo de pago: ' + esc(listaAnios(ac)) + '.</p>';
        if (sin.length) h += '<p>Sin liquidar todavía: ' + esc(listaAnios(sin)) + '.</p>';
        if (filas.length) {
            h += '<div class="table-responsive"><table class="igac-vig"><thead><tr><th>Año</th><th>Avalúo</th><th>Valor</th><th>Factura</th><th>En qué va</th></tr></thead><tbody>' + filas.map(function (v) {
                return '<tr><td>' + esc(v.anio) + '</td><td class="igac-num">' + pesos(v.avaluo) + '</td><td class="igac-num">' + pesos(v.valor) + '</td><td>' + esc(v.factura || '—') + '</td><td>' + (procesoVigencia(v) || '—') + '</td></tr>';
            }).join('') + '</tbody></table></div><p class="text-muted">El valor es el de la última liquidación; los intereses pueden haber cambiado.</p>';
        }
        return h;
    }

    // Qué vigencias pasaron a los predios nuevos y cuáles se quedaron (aplicadas desde 2026-12-22).
    function textoTraslado(hecho) {
        var tr = hecho && hecho.traslado;
        if (!tr || !(tr.pasan.length + tr.quedan.length)) return '';
        return (tr.pasan.length ? '<p><b>Pasaron a los predios nuevos: ' + esc(listaAnios(tr.pasan)) + '.</b>' + ((hecho.anuladas || []).length ? ' Quedaron anuladas en este predio.' : '') + '</p>' : '') +
               (tr.quedan.length ? '<p>Se quedaron en este predio: ' + esc(listaAnios(tr.quedan)) + '.</p>' : '');
    }

    // Los años en cobro coactivo que se quedaron en el predio cancelado los factura el Administrador en su pantalla (2026-12-29).
    function enlaceCoactivo(hecho, deuda, plan) {
        if (!ES_ADMIN || !hecho || plan.resolucion.estado !== 'aplicada') return '';
        var quedan = hecho.traslado ? hecho.traslado.quedan : null;
        var co = ((deuda || {}).en_coactivo || []).filter(function (a) { return !quedan || quedan.map(Number).indexOf(Number(a)) >= 0; });
        return co.length ? '<p class="m-t-10"><a class="btn btn-default btn-outline btn-sm" href="/predios_cancelados/coactivo?predio=' + Number(hecho.id_predio) + '">Facturar los años en cobro coactivo</a></p>' : '';
    }

    // El predio que se cancela, con todos sus datos (2026-12-21). De una resolución aplicada, como estaba ese día.
    function pintarFichaCancelado(p, plan, hecho) {
        var f = (hecho && hecho.ficha) || p.ficha;
        // Sin ficha guardada se muestra la de hoy, solo si ese número sigue siendo el mismo predio.
        if (!f || (hecho && !hecho.ficha && Number(hecho.id_predio) !== Number(p.id_predio))) return '';
        var titulo = !hecho ? 'Datos del predio hoy' : (hecho.ficha ? 'Datos del predio cuando se aplicó la resolución' : 'Datos del predio hoy (la resolución se aplicó antes de que el sistema guardara cómo estaba)');
        return '<div class="igac-cols igac-ficha"><div><h6>' + titulo + '</h6><table class="igac-cambios"><tbody>' +
            plan.campos_ficha.map(function (c) { return '<tr><td>' + esc(plan.nombres[c] || c) + '</td><td>' + valorCampo(c, f.campos[c]) + '</td></tr>'; }).join('') +
            '</tbody></table></div><div><h6>Propietarios</h6>' + listaPropietarios(f.propietarios) + '<h6 class="m-t-10">' + (hecho && hecho.ficha ? 'Lo que debía ese día' : 'Lo que debe hoy') + '</h6>' + textoDeuda(f.deuda, !hecho) + textoTraslado(hecho) + enlaceCoactivo(hecho, f.deuda, plan) + '</div></div>';
    }

    // Vigencias que se le pueden crear al predio nuevo: las que debe el que se cancela, para escogerlas una por una (2026-12-22).
    function casillasVigencias(p, vigs, idc) {
        return '<p class="m-t-10" style="margin-bottom:0;"><b>Vigencias que se le crean a este predio</b><br><span class="text-muted" style="font-size:13px;">Lo que marque vale para todos los predios nuevos que salen del mismo predio, y se anula en el que se cancela.</span></p>' +
            '<div class="table-responsive"><table class="igac-vig"><thead><tr><th>Año</th><th>Avalúo de ese año</th><th>En el predio que se cancela</th></tr></thead><tbody>' +
            vigs.map(function (v) {
                var id = idc + '-v' + v.anio;
                var como = v.sin_liquidar ? 'Sin liquidar todavía' + (v.fija ? ': la debe el predio nuevo' : '') : (procesoVigencia(v) || 'Pendiente');
                if (v.acuerdo && !v.fija) como += ': se queda en ese predio';
                if (v.no_deben) como += (v.no_deben === 1 ? '. Otro predio de origen no la debe' : '. Otros ' + v.no_deben + ' predios de origen no la deben');
                return '<tr><td><label for="' + id + '"><input type="checkbox" class="igac-vig-anio" id="' + id + '" value="' + v.anio + '"' + (v.marcada ? ' checked' : '') + (v.fija || v.acuerdo ? ' disabled' : '') + '> ' + v.anio + '</label></td>' +
                    '<td class="igac-num">' + (v.avaluo == null ? '<input type="text" inputmode="numeric" class="form-control igac-vig-avaluo" data-anio="' + v.anio + '" placeholder="Escríbalo" aria-label="Avalúo de ' + v.anio + '">' : pesos(v.avaluo)) + '</td>' +
                    '<td>' + como + '</td></tr>';
            }).join('') + '</tbody></table></div><p class="igac-vig-resumen text-muted" style="font-size:13px; margin:0;"></p>';
    }

    // Debajo de las casillas: con qué queda el predio nuevo según lo marcado.
    function resumirVigencias(div) {
        var out = div.querySelector('.igac-vig-resumen');
        if (!out) return;
        var hoy = anioCurso, cub = div.querySelector('input[name=cubrir_anio]'), si = [], no = [];
        div.querySelectorAll('.igac-vig-anio').forEach(function (c) { (c.checked ? si : no).push(Number(c.value)); });
        if (cub && !cub.checked && si.indexOf(hoy) < 0) si.push(hoy);
        out.textContent = (si.length ? 'El predio nuevo deberá ' + listaAnios(si) + '; último año pagado: ' + (Math.min.apply(null, si) - 1) + '.' : 'El predio nuevo queda al día, sin deuda.') +
            (no.length ? ' Se queda en el predio cancelado: ' + listaAnios(no) + '.' : '');
    }

    var MAX_ORIGENES = 5;

    // De qué predios se muestran los pagos (2026-12-29): el mismo o, si es nuevo, el predio de donde viene.
    function prediosDePago(p, plan, hecho) {
        var nuevo = hecho ? hecho.creado : p.accion === 'nuevo';
        return (nuevo ? ((hecho ? hecho.origen : p.origen) || []) : [{ id_predio: hecho && hecho.id_predio ? hecho.id_predio : p.id_predio }])
            .filter(function (o) { return (plan.pagos || {})[o.id_predio]; })
            .map(function (o) { return { pago: plan.pagos[o.id_predio], origen: nuevo ? o.codigo_predio : null }; });
    }

    // Un año puede quedar pagado en $0: por exención o porque lo pagó el predio de origen.
    function valorPagado(v) {
        return pesos(v.valor) + (Number(v.valor) > 0 ? '' : (v.exento ? ' (exento)' : ' (sin pago en dinero)'));
    }

    // Último año pagado, día y valor del pago. En una ya aplicada, como están hoy.
    function textoPago(p, plan, hecho) {
        var lista = prediosDePago(p, plan, hecho);
        if (!lista.length && (hecho ? hecho.creado : p.accion === 'nuevo')) return '<p class="igac-pago text-muted">No hay registro de qué predio viene: no se pueden mostrar pagos anteriores.</p>';
        if (lista.length > MAX_ORIGENES) return '<p class="igac-pago text-muted">Viene de ' + lista.length + ' predios de esta misma resolución: los pagos se ven en cada uno.</p>';
        function linea(g) {
            if (!g.anio) return '<b>Último año pagado:</b> ' + esc(g.anio_ficha || '—') + ' <span class="text-muted">(sin pagos registrados en el sistema)</span>';
            return '<b>Último año pagado:</b> ' + esc(g.anio) + ' · <b>Día del pago:</b> ' + (g.fecha ? fechaCorta(g.fecha) : 'sin registrar') + ' · <b>Valor pagado:</b> ' + valorPagado(g) + (hecho ? ' <span class="text-muted">(como está hoy)</span>' : '') +
                (g.anio_ficha && g.anio_ficha > g.anio ? ' <span class="text-muted">(la ficha del predio dice ' + esc(g.anio_ficha) + ', sin ese pago registrado)</span>' : '');
        }
        return lista.map(function (x) {
            return '<p class="igac-pago">' + linea(x.pago) + (x.origen ? ' <span class="text-muted">· predio de origen ' + esc(x.origen) + '</span>' : '') + '</p>';
        }).join('');
    }

    // Los últimos 5 años, año por año. Con muchos predios sale cerrado, para que la lista no se haga eterna.
    function textoHistorico(p, plan, hecho) {
        var estados = { debe: 'Sin pagar', prescrito: 'Prescrito', anulada: 'Anulada', sin_registro: 'Sin registro' };
        var lista = prediosDePago(p, plan, hecho);
        return (lista.length > MAX_ORIGENES ? [] : lista).map(function (x) {
            var filas = x.pago.historial;
            return '<details class="igac-bloque"' + (plan.predios.length <= 10 ? ' open' : '') + '><summary>Pagos de los últimos 5 años (' + esc(filas[filas.length - 1].anio) + ' a ' + esc(filas[0].anio) + ')' +
                (x.origen ? ', del predio de origen ' + esc(x.origen) : '') + (hecho ? ', como están hoy' : '') + '</summary><div class="table-responsive"><table class="igac-vig"><thead><tr><th>Año</th><th>Avalúo</th><th>Día del pago</th><th>Valor pagado</th></tr></thead><tbody>' +
                filas.map(function (v) {
                    return '<tr><td>' + esc(v.anio) + '</td><td class="igac-num">' + pesos(v.avaluo) + '</td>' + (v.estado === 'pagado'
                        ? '<td>' + (v.fecha ? fechaCorta(v.fecha) : 'Sin registrar') + '</td><td class="igac-num">' + valorPagado(v) + '</td>'
                        : '<td colspan="2">' + esc(estados[v.estado] || v.estado) + '</td>') + '</tr>';
                }).join('') + '</tbody></table></div></details>';
        }).join('');
    }

    // Avalúos de la lista "VIGENCIA FISCAL" hasta el año en curso. El del encabezado, que rige desde el año siguiente, solo
    // sale si la resolución no trae el del año en curso (Secretaría, 2026-12-28).
    function textoAvaluos(p) {
        var todos = Object.keys(p.avaluos_igac || {}), anios = todos.filter(function (a) { return Number(a) <= anioCurso; });
        if (!todos.length) return '';
        var futuro = todos.indexOf(String(anioCurso)) < 0 ? todos.filter(function (a) { return Number(a) > anioCurso; })[0] : null;
        if (futuro) anios.push(futuro);
        return '<p class="m-t-10" style="font-size:13px;"><b>Avalúos del IGAC:</b> ' + anios.map(function (a) { return a + ': ' + pesos(p.avaluos_igac[a].avaluo); }).join(' · ') +
            (p.avaluo_actual != null ? ' <span class="text-muted">(en el sistema: ' + pesos(p.avaluo_actual) + ')</span>' : '') +
            (futuro ? '<br><span class="text-muted">La resolución no trae el avalúo de ' + anioCurso + ': el de ' + esc(futuro) + ' rige desde el 01/01/' + esc(futuro) + '.</span>' : '') + '</p>';
    }

    function pintarPredio(p, plan, hecho) {
        var acc = hecho && hecho.accion ? hecho.accion : p.accion;
        var etiqueta = { cambio: 'Cambio', nuevo: 'Predio nuevo', cancela: 'Se cancela', informativo: 'Sin cambios' }[acc] || acc;
        var h = '<div class="igac-predio"><h5><span class="igac-accion ' + esc(acc) + '">' + esc(etiqueta) + '</span><span class="igac-num">' + esc(p.numero_predial) + '</span>';
        if (p.no_hallado) h += '<span class="igac-estado pendiente">No est&aacute; en el sistema</span>';
        if (p.predial_anterior && /[1-9]/.test(p.predial_anterior)) h += '<span class="text-muted" style="font-weight:normal;">anterior ' + esc(p.predial_anterior) + '</span>';
        if (p.matricula) h += '<span class="text-muted" style="font-weight:normal;">matrícula ' + esc(p.matricula) + '</span>';
        if (p.id_predio) h += '<span class="text-muted" style="font-weight:normal;">· en el sistema por ' + esc(p.hallado_por || 'código') + '</span>';
        h += '</h5>';

        if (hecho) {
            // Resolución aplicada: lo que había antes y lo que dejó, guardado al aplicar.
            if (hecho.accion === 'informativo') {
                h += '<p class="text-muted" style="font-size:13px;">El archivo solo traía matrícula o avalúos de este predio: no se cambió nada en el sistema.</p>';
            } else {
                if (hecho.accion === 'cancela') {
                    h += pintarFichaCancelado(p, plan, hecho);
                } else {
                    var antesProp = hecho.propietarios_antes ? listaPropietarios(hecho.propietarios_antes) : '<p class="text-muted" style="font-size:13px;">' + (hecho.creado ? 'Predio creado por la resolución.' : 'Sin cambio de propietarios.') + '</p>';
                    h += '<div class="igac-cols"><div><h6>Propietarios antes de aplicar</h6>' + antesProp + '</div><div><h6>Propietarios que dejó la resolución</h6>' + listaPropietarios(p.propietarios_despues) + '</div></div>';
                }
                var claves = Object.keys(hecho.campos_despues || {}).filter(function (c) { return hecho.creado ? VER_CREADO.indexOf(c) >= 0 : PARTES.indexOf(c) < 0; });
                if (claves.length) {
                    h += '<table class="igac-cambios"><tbody>' + claves.map(function (c) {
                        return filaCambio(plan, c, (hecho.campos_antes || {})[c], hecho.campos_despues[c], !hecho.creado);
                    }).join('') + '</tbody></table>';
                } else if (!hecho.creado) {
                    h += '<p class="text-muted m-t-10" style="font-size:13px;">Los datos del predio no cambiaron.</p>';
                }
                if (hecho.creado && hecho.origen && hecho.origen.length) {
                    h += '<div class="igac-origen"><b>Venía de:</b> ' + hecho.origen.map(textoOrigen).join('<br>') + '</div>';
                }
                if (hecho.creado && hecho.vigencia_cubierta) {
                    var vc = hecho.vigencia_cubierta;
                    h += '<div class="igac-origen"><b>' + esc(vc.anio) + ' pagado en el predio de origen:</b> ' + textoPagoOrigen(vc) +
                         '. El predio nuevo quedó con ' + esc(vc.anio) + ' pagado en $0, sin factura' + (vc.reparada ? ' (corregido el ' + fechaCorta(vc.reparada) + ')' : '') + '.</div>';
                }
                if (hecho.creado && hecho.vigencias && (hecho.vigencias.creadas.length || hecho.vigencias.en_cero.length)) {
                    h += '<div class="igac-origen">' + (hecho.vigencias.creadas.length ? '<b>Vigencias que se le crearon</b><table class="igac-vig"><thead><tr><th>Año</th><th>Avalúo</th><th>Valor ese día</th></tr></thead><tbody>' +
                        hecho.vigencias.creadas.map(function (v) { return '<tr><td>' + esc(v.anio) + '</td><td class="igac-num">' + pesos(v.avaluo) + '</td><td class="igac-num">' + pesos(v.valor) + '</td></tr>'; }).join('') + '</tbody></table>' : '') +
                        hecho.vigencias.en_cero.map(function (v) { return '<div>' + esc(v.anio) + ' quedó en $0: ' + esc(v.motivo) + '.</div>'; }).join('') + '</div>';
                }
            }
        } else {
            if (p.accion === 'informativo') {
                h += '<p class="text-muted m-t-10" style="font-size:13px;">El archivo solo trae matrícula o avalúos de este predio: no se cambia nada en el sistema.</p>';
            } else if (p.accion === 'cancela') {
                h += pintarFichaCancelado(p, plan, null);
            } else {
                h += '<div class="igac-cols"><div><h6>Propietarios hoy</h6>' + listaPropietarios(p.propietarios_antes) + '</div>' +
                     '<div><h6>Propietarios según la resolución' + (p.cambia_propietarios ? '' : ' (sin cambio)') + '</h6>' + listaPropietarios(p.propietarios_despues) + '</div></div>';
            }
            var claves2 = Object.keys(p.despues || {}).filter(function (c) { return PARTES.indexOf(c) < 0; });
            if (claves2.length) {
                h += '<table class="igac-cambios"><tbody>' + claves2.map(function (c) {
                    return filaCambio(plan, c, p.antes && c in p.antes ? p.antes[c] : null, p.despues[c], !!p.id_predio);
                }).join('') + '</tbody></table>';
            } else if (p.accion === 'cambio') {
                h += '<p class="text-muted m-t-10" style="font-size:13px;">Los datos del predio no cambian' + (p.cambia_propietarios ? '; solo los propietarios.' : '.') + '</p>';
            }
        }
        h += textoPago(p, plan, hecho);
        h += textoAvaluos(p);
        h += textoHistorico(p, plan, hecho);
        if (p.nota_avaluo && !hecho) h += '<p class="text-muted" style="font-size:13px;"><i class="fa fa-info-circle"></i> ' + esc(p.nota_avaluo) + '</p>';
        if (!hecho) (p.avisos || []).forEach(function (a) { h += '<div class="igac-aviso"><i class="fa fa-exclamation-triangle"></i> ' + esc(a) + '</div>'; });
        if (p.accion === 'nuevo' && !hecho && plan.resolucion.estado === 'pendiente') {
            var vigs = p.vigencias || [];
            if (vigs.length) {
                h += '<div class="igac-origen"><b>Viene de:</b> ' + p.origen.map(textoOrigen).join('<br>') +
                     (p.vigencia_cubierta ? '<br><b>' + esc(p.vigencia_cubierta.anio) + ' ya está pagado en el predio de origen</b>: ' + textoPagoOrigen(p.vigencia_cubierta) + '. El predio nuevo nace con ese año pagado en $0.' : '') + '</div>';
            } else if (p.origen && p.origen.length) {
                var anioHoy = anioCurso;
                h += '<div class="igac-origen"><b>Viene de:</b> ' + p.origen.map(textoOrigen).join('<br>') +
                     (p.vigencia_cubierta
                        ? '<br><b>' + esc(p.vigencia_cubierta.anio) + ' ya está pagado en el predio de origen</b>: ' + textoPagoOrigen(p.vigencia_cubierta) +
                          '. El predio nuevo nace con ' + esc(p.vigencia_cubierta.anio) + ' pagado en $0, sin factura, para que no le salga una deuda que no es.'
                        : '<br>' + (p.vigencia_motivo ? esc(p.vigencia_motivo.charAt(0).toUpperCase() + p.vigencia_motivo.substr(1)) + '.' : (p.origen.length > 1 ? 'No todos los predios de origen tienen ' : 'El predio de origen no tiene ') + anioHoy + ' pagado.') + ' El predio nuevo deberá ' + anioHoy + '.') +
                     '<br><span class="text-muted">' + (p.vigencia_cubierta ? 'Por eso el último año pagado que se propone es ' + esc(p.vigencia_cubierta.anio) + '.'
                        : 'El último año pagado se toma de ahí' + (p.origen.length > 1 ? ' (el más antiguo de ellos)' : '') + ', hasta ' + (anioHoy - 1) + '.') + ' Cámbielo solo si sabe que es otro.</span></div>';
            } else {
                h += '<div class="igac-aviso"><i class="fa fa-exclamation-triangle"></i> No se encontró el predio de donde sale este. Escriba el último año pagado con cuidado: los años posteriores quedan como deuda del predio nuevo.</div>';
            }
            if (PUEDE) {
                var zonas = (plan.zonas || []).map(function (z) { return '<option value="' + z.id + '"' + (Number(z.id) === Number(p.despues.id_zona) ? ' selected' : '') + '>' + esc(z.descripcion) + '</option>'; }).join('');
                var idc = 'igac-n' + String(p.numero_predial).replace(/\D/g, '');
                var sinCubrir = p.origen && p.origen.length ? Math.min(Math.min.apply(null, p.origen.map(function (o) { return Number(o.al_dia) || 0; })), anioCurso - 1) : '';
                h += '<div class="row m-t-10 igac-nuevo" data-numero="' + esc(p.numero_predial) + '" data-origen="' + esc((p.origen || []).map(function (o) { return o.id_predio; }).join(' ')) + '">' +
                     '<div class="col-sm-4"><label class="control-label" for="' + idc + '-t">Tarifa (por mil)</label><input type="text" inputmode="decimal" id="' + idc + '-t" class="form-control" name="tarifa_actual" required></div>' +
                     (vigs.length ? '' : '<div class="col-sm-4"><label class="control-label" for="' + idc + '-a">Último año pagado</label><input type="number" min="1900" max="' + anioCurso + '" id="' + idc + '-a" class="form-control" name="ultimo_anio_pago" value="' + esc(p.ultimo_anio_sugerido == null ? '' : p.ultimo_anio_sugerido) + '" required></div>') +
                     '<div class="col-sm-4"><label class="control-label" for="' + idc + '-z">Zona</label><select id="' + idc + '-z" class="form-control" name="id_zona">' + zonas + '</select></div>' +
                     (p.vigencia_cubierta ? '<div class="col-sm-12"><label style="font-weight:normal;font-size:13px;"><input type="checkbox" name="cubrir_anio" checked data-anio="' + esc(p.vigencia_cubierta.anio) + '" data-sin-cubrir="' + esc(sinCubrir) + '"> Dar ' + esc(p.vigencia_cubierta.anio) +
                        ' por pagado (lo pagó el predio de origen). Desmárquelo solo si el predio nuevo sí debe ese año' + (vigs.length ? '' : ': el último año pagado baja al anterior') + '.</label></div>' : '') +
                     (vigs.length ? '<div class="col-sm-12">' + casillasVigencias(p, vigs, idc) + '</div>' : '') + '</div>';
            }
        }
        if (p.pide_tarifa && p.accion === 'cambio' && !hecho && PUEDE && plan.resolucion.estado === 'pendiente') {
            var idt = 'igac-t' + String(p.numero_predial).replace(/\D/g, ''), tarifaHoy = String(p.antes.tarifa_actual == null ? '' : Number(p.antes.tarifa_actual)).replace('.', ',');
            h += '<div class="m-t-10" style="max-width: 220px;"><label class="control-label" for="' + idt + '">Tarifa (por mil)</label>' +
                 '<input type="text" inputmode="decimal" id="' + idt + '" class="form-control igac-tarifa" data-numero="' + esc(p.numero_predial) + '" data-orig="' + esc(tarifaHoy) + '" value="' + esc(tarifaHoy) + '"></div>';
        }
        h += pintarArchivo(p.numero_predial, plan);
        return h + '</div>';
    }

    function accionHistorial(b, campos) {
        var d = b.detalle || {};
        campos = campos || {};
        if (b.accion === 'datos' || b.accion === 'asunto') {
            var partes = [];
            if (d.antes && d.despues && d.antes.asunto !== d.despues.asunto) partes.push('asunto "' + (d.antes.asunto || 'vacío') + '" → "' + d.despues.asunto + '"');
            if (b.accion === 'asunto') partes.push('asunto "' + (d.antes || 'vacío') + '" → "' + d.despues + '" al aplicar');
            if (d.antes && d.despues && d.antes.fecha !== d.despues.fecha) partes.push('fecha ' + fechaCorta(d.antes.fecha) + ' → ' + fechaCorta(d.despues.fecha));
            return partes.join('; ');
        }
        if (b.accion === 'archivo') {
            return (d.cambios || []).map(function (c) {
                return 'predio ' + c.numero_predial + ': ' + Object.keys(c.despues).map(function (k) {
                    return (campos[k] || k) + ' "' + String(c.antes[k] == null ? '' : c.antes[k]).trim() + '" → "' + String(c.despues[k]).trim() + '"';
                }).join(', ');
            }).join('; ');
        }
        if (b.accion === 'vigencia') {
            return 'predio ' + (d.predio || '') + ': ' + (d.anio || '') + ' dado por pagado en $0 (' + (d.accion === 'reemplazada' ? 'reemplazó la vigencia pendiente que había dejado el cálculo' : 'se creó la vigencia') + '), lo pagó el predio de origen ' + (d.origen || '');
        }
        return b.accion;
    }

    // Después de guardar asunto y fecha de una pendiente: la fila de la tabla muestra lo nuevo sin recargar.
    function fila(id, datos) {
        var tr = document.querySelector('tr[data-id="' + id + '"]');
        if (!tr) return;
        var asunto = datos.asunto.replace(/^POR MEDIO DE LA CUAL (SE )?/i, '');
        tr.cells[1].textContent = fechaCorta(datos.fecha);
        tr.cells[2].textContent = asunto.length > 70 ? asunto.substr(0, 70) + '...' : asunto;
    }

    var abriendo = 0;
    function abrir(id) {
        var mio = ++abriendo;
        document.getElementById('igac-detalle-titulo').textContent = 'Resolución';
        var cuerpo = document.getElementById('igac-detalle-cuerpo');
        var pie = document.getElementById('igac-detalle-pie');
        cuerpo.innerHTML = '<p><i class="fa fa-spinner fa-spin"></i> Revisando...</p>';
        pie.innerHTML = '';
        $('#igac-detalle').modal('show');
        pedir('GET', '/igac/resolucion/' + id).then(function (plan) {
            if (mio !== abriendo) return;
            var r = plan.resolucion;
            anioCurso = Number(plan.anio) || anioCurso;
            var editaDatos = PUEDE && (r.estado === 'pendiente' || r.estado === 'aplicada');
            document.getElementById('igac-detalle-titulo').textContent = 'Resolución ' + r.resolucion;
            var h = '';
            if (editaDatos) {
                h += '<div class="igac-datos-res"><div><label class="control-label" for="igac-asunto">Asunto <span class="text-danger">*</span></label>' +
                     '<textarea id="igac-asunto" class="form-control" rows="2" maxlength="200" required placeholder="Escríbalo tal como dice el PDF">' + esc(r.asunto || '') + '</textarea>' +
                     (r.asunto ? '' : '<small class="igac-sin-asunto">' + (r.pdf ? 'El asunto no se pudo leer del PDF: ábralo abajo y escríbalo.' : 'Sin PDF: escriba el asunto.') + '</small>') + '</div>' +
                     '<div><label class="control-label" for="igac-fecha">Fecha de la resolución <span class="text-danger">*</span></label><input type="date" id="igac-fecha" class="form-control" max="' + hoyLocal() + '" value="' + esc((r.fecha || '').substr(0, 10)) + '"></div></div>';
            } else {
                h += '<p style="margin-bottom:6px;">' + (r.asunto ? esc(r.asunto) : '<span class="igac-sin-asunto">Sin asunto</span>') + '</p>';
            }
            h += '<p class="text-muted" style="font-size:13px;">' + (editaDatos ? '' : 'Fecha ' + fechaCorta(r.fecha) + ' · ') + 'radicación ' + esc(r.radicacion) + ' · ' + plan.predios.length + ' predio(s)' +
                 (r.pdf ? ' · <a href="#" id="igac-ver-pdf">Ver el PDF aquí</a> · <a href="/igac/resolucion/' + r.id + '/pdf" target="_blank" rel="noopener">abrir en otra pestaña</a>' : ' · sin PDF') + '</p>' +
                 '<div id="igac-pdf-caja" style="display:none;"></div>';
            if (r.estado === 'aplicada') h += '<div class="alert alert-success">Aplicada el ' + fechaCorta(r.aplicada_en) + '. Abajo está lo que había antes de aplicarla y lo que dejó en cada predio.</div>';
            if (r.estado === 'eliminada') h += '<div class="alert alert-info">Esta resolución se eliminó: solo se puede consultar.</div>';
            if (editarArchivo && r.estado === 'pendiente') h += '<div class="alert alert-info">Corrija en las casillas los datos que vinieron mal en el archivo y pulse Guardar correcciones. Queda registrado quién lo cambió y qué decía antes.</div>';
            (plan.problemas || []).forEach(function (pr) { h += '<div class="alert alert-warning" style="margin-bottom:8px;">' + esc(pr) + '</div>'; });
            var hechos = {};
            (plan.aplicado || []).forEach(function (x) { hechos[x.numero_predial] = x; });
            h += plan.predios.map(function (p) { return pintarPredio(p, plan, r.estado === 'aplicada' ? (hechos[p.numero_predial] || { accion: p.accion, campos_despues: {} }) : null); }).join('');
            if (plan.historial && plan.historial.length) {
                h += '<details class="igac-bloque"><summary>Historial de cambios (' + plan.historial.length + ')</summary><ul class="igac-historial">' +
                     plan.historial.map(function (b) { return '<li>' + fechaCorta(b.fecha) + ' ' + esc(String(b.fecha).substr(11, 5)) + ' · ' + esc(b.usuario || 'sistema') + ': ' + esc(accionHistorial(b, plan.campos_registro)) + '</li>'; }).join('') + '</ul></details>';
            }
            cuerpo.innerHTML = h;

            var verPdf = document.getElementById('igac-ver-pdf');
            if (verPdf) verPdf.addEventListener('click', function (e) {
                e.preventDefault();
                var caja = document.getElementById('igac-pdf-caja');
                if (!caja.firstChild) caja.innerHTML = '<iframe class="igac-pdf" title="PDF de la resolución" src="/igac/resolucion/' + r.id + '/pdf"></iframe>';
                var visible = caja.style.display !== 'none';
                caja.style.display = visible ? 'none' : '';
                verPdf.textContent = visible ? 'Ver el PDF aquí' : 'Ocultar el PDF';
            });

            var botones = '<button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>';
            if (PUEDE && r.estado === 'pendiente') {
                botones += editarArchivo
                    ? '<button type="button" id="igac-cancelar-correccion" class="btn btn-default">Cancelar corrección</button><button type="button" id="igac-guardar-correccion" class="btn btn-warning"><i class="fa fa-save"></i>&nbsp; Guardar correcciones</button>'
                    : '<button type="button" id="igac-corregir" class="btn btn-default btn-outline"><i class="fa fa-pencil"></i>&nbsp; Corregir datos del archivo</button>' +
                      '<button type="button" id="igac-guardar-datos" class="btn btn-info btn-outline"><i class="fa fa-save"></i>&nbsp; Guardar asunto y fecha</button>' +
                      '<button type="button" id="igac-aplicar" class="btn btn-success"' + (plan.puede_aplicar ? '' : ' disabled') + '><i class="fa fa-check"></i>&nbsp; Aplicar a los predios</button>';
            } else if (PUEDE && r.estado === 'aplicada') {
                botones += '<button type="button" id="igac-guardar-datos" class="btn btn-info btn-outline"><i class="fa fa-save"></i>&nbsp; Guardar asunto y fecha</button>' +
                           '<button type="button" id="igac-deshacer" class="btn btn-danger btn-outline"><i class="fa fa-undo"></i>&nbsp; Deshacer</button>';
            }
            pie.innerHTML = botones;

            function leerDatos() {
                var asunto = document.getElementById('igac-asunto').value.trim();
                var fecha = document.getElementById('igac-fecha').value;
                if (!asunto) { alert('Escriba el asunto de la resolución (está en el PDF).'); document.getElementById('igac-asunto').focus(); return null; }
                if (!fecha) { alert('Escriba la fecha de la resolución.'); document.getElementById('igac-fecha').focus(); return null; }
                if (fecha > hoyLocal()) { alert('La fecha de la resolución no puede ser posterior a hoy.'); document.getElementById('igac-fecha').focus(); return null; }
                return { asunto: asunto, fecha: fecha };
            }

            cuerpo.querySelectorAll('input[name=cubrir_anio]').forEach(function (cb) {
                cb.addEventListener('change', function () {
                    var anio = cb.closest('.igac-nuevo').querySelector('input[name=ultimo_anio_pago]');
                    if (!anio) return;   // con casillas de vigencias, el último año sale de ellas
                    if (!cb.checked && Number(anio.value) >= Number(cb.getAttribute('data-anio'))) anio.value = cb.getAttribute('data-sin-cubrir') || (Number(cb.getAttribute('data-anio')) - 1);
                    if (cb.checked && Number(anio.value) < Number(cb.getAttribute('data-anio'))) anio.value = cb.getAttribute('data-anio');
                });
            });

            cuerpo.querySelectorAll('.igac-nuevo').forEach(function (div) {
                resumirVigencias(div);
                div.addEventListener('change', function (ev) {
                    resumirVigencias(div);
                    if (!ev.target.classList.contains('igac-vig-anio')) return;
                    // La vigencia pasa a todos los que salen del mismo predio, o a ninguno.
                    var origen = div.getAttribute('data-origen').split(' ');
                    cuerpo.querySelectorAll('.igac-nuevo').forEach(function (otro) {
                        var c = otro.querySelector('.igac-vig-anio[value="' + ev.target.value + '"]');
                        if (otro === div || !c || c.disabled || !otro.getAttribute('data-origen').split(' ').some(function (o) { return origen.indexOf(o) >= 0; })) return;
                        c.checked = ev.target.checked;
                        resumirVigencias(otro);
                    });
                });
            });

            var ap = document.getElementById('igac-aplicar');
            if (ap) ap.addEventListener('click', function () {
                var datos = leerDatos();
                if (!datos) return;
                var nuevos = {}, cambios = {}, falta = false, sinAvaluo = null;
                cuerpo.querySelectorAll('.igac-nuevo').forEach(function (div) {
                    var d = {};
                    div.querySelectorAll('input[name],select[name]').forEach(function (el) {
                        d[el.name] = el.type === 'checkbox' ? el.checked : el.value;
                        if (el.required && !el.value) falta = true;
                    });
                    if (div.querySelector('.igac-vig-anio')) {
                        d.vigencias = []; d.avaluos = {};
                        div.querySelectorAll('.igac-vig-anio').forEach(function (c) {
                            if (!c.checked) return;
                            d.vigencias.push(Number(c.value));
                            var av = div.querySelector('.igac-vig-avaluo[data-anio="' + c.value + '"]');
                            if (!av) return;
                            d.avaluos[c.value] = av.value.trim();
                            if (!sinAvaluo && !/^\d{4,13}$/.test(av.value.replace(/[\s$.]/g, ''))) sinAvaluo = { campo: av, anio: c.value, numero: div.getAttribute('data-numero') };
                        });
                    }
                    nuevos[div.getAttribute('data-numero')] = d;
                });
                if (falta) { alert('Escriba la tarifa de los predios nuevos (y el último año pagado, si lo pide).'); return; }
                if (sinAvaluo) { alert('La resolución no trae el avalúo de ' + sinAvaluo.anio + ' del predio ' + sinAvaluo.numero + '. Escríbalo en pesos o desmarque ese año.'); sinAvaluo.campo.focus(); return; }
                var tarifaMala = null;
                cuerpo.querySelectorAll('.igac-tarifa').forEach(function (el) {
                    var v = el.value.trim();
                    if (v === el.getAttribute('data-orig')) return;
                    if (!/^\d+([.,]\d+)?$/.test(v)) { tarifaMala = tarifaMala || el; return; }
                    cambios[el.getAttribute('data-numero')] = { tarifa_actual: v };
                });
                if (tarifaMala) { alert('La tarifa del predio ' + tarifaMala.getAttribute('data-numero') + ' debe ser un número (por mil), por ejemplo 5,5.'); tarifaMala.focus(); return; }
                var malo = Object.keys(nuevos).filter(function (n) { return !/^\d+([.,]\d+)?$/.test(String(nuevos[n].tarifa_actual).trim()); });
                if (malo.length) { alert('La tarifa del predio ' + malo[0] + ' debe ser un número (por mil), por ejemplo 9,5.'); return; }
                var choca = Object.keys(nuevos).filter(function (n) { return nuevos[n].cubrir_anio === false && nuevos[n].ultimo_anio_pago && Number(nuevos[n].ultimo_anio_pago) >= anioCurso; });
                if (choca.length) { alert('El predio ' + choca[0] + ' no queda con ' + anioCurso + ' pagado: su último año pagado debe ser anterior.'); return; }
                if (!confirm('¿Aplicar la resolución ' + r.resolucion + ' a ' + plan.predios.length + ' predio(s)? Se puede deshacer.')) return;
                ap.disabled = true;
                pedir('POST', '/igac/resolucion/' + r.id + '/aplicar', { fecha: datos.fecha, asunto: datos.asunto, nuevos: nuevos, cambios: cambios }).then(function (j) {
                    alert(j.mensaje); location.reload();
                }).catch(function (e) { alert(e.message); ap.disabled = false; });
            });
            var gd = document.getElementById('igac-guardar-datos');
            if (gd) gd.addEventListener('click', function () {
                var datos = leerDatos();
                if (!datos) return;
                gd.disabled = true;
                pedir('POST', '/igac/resolucion/' + r.id + '/datos', datos).then(function (j) {
                    alert(j.mensaje);
                    if (r.estado === 'pendiente') { abrir(id); fila(id, datos); } else location.reload();
                }).catch(function (e) { alert(e.message); gd.disabled = false; });
            });
            var co = document.getElementById('igac-corregir');
            if (co) co.addEventListener('click', function () { editarArchivo = true; abrir(id); });
            var cc = document.getElementById('igac-cancelar-correccion');
            if (cc) cc.addEventListener('click', function () { editarArchivo = false; abrir(id); });
            var gc = document.getElementById('igac-guardar-correccion');
            if (gc) gc.addEventListener('click', function () {
                var cambios = {}, n = 0;
                cuerpo.querySelectorAll('input[data-reg]').forEach(function (el) {
                    if (el.value.trim() !== el.getAttribute('data-orig').trim()) {
                        var reg = el.getAttribute('data-reg');
                        (cambios[reg] = cambios[reg] || {})[el.getAttribute('data-campo')] = el.value.trim();
                        n++;
                    }
                });
                if (!n) { alert('No cambió ningún dato.'); return; }
                if (!confirm('¿Guardar ' + n + ' corrección(es) en los datos del archivo? Todavía no se cambia ningún predio: eso pasa al aplicar.')) return;
                gc.disabled = true;
                pedir('POST', '/igac/resolucion/' + r.id + '/corregir', { cambios: cambios }).then(function (j) {
                    alert(j.mensaje); editarArchivo = false; abrir(id);
                }).catch(function (e) { alert(e.message); gc.disabled = false; });
            });
            var de = document.getElementById('igac-deshacer');
            if (de) de.addEventListener('click', function () {
                if (!confirm('¿Deshacer la resolución ' + r.resolucion + '? Los predios vuelven a como estaban antes de aplicarla.')) return;
                de.disabled = true;
                pedir('POST', '/igac/resolucion/' + r.id + '/deshacer', {}).then(function (j) {
                    alert(j.mensaje); location.reload();
                }).catch(function (e) { alert(e.message); de.disabled = false; });
            });
        }).catch(function (e) { if (mio === abriendo) cuerpo.innerHTML = '<div class="alert alert-danger">' + esc(e.message) + '</div>'; });
    }
    $('#igac-detalle').on('hidden.bs.modal', function () { editarArchivo = false; abriendo++; });

    // Eliminar: solo las que están por revisar (2026-12-29).
    function eliminar(boton, url, pregunta) {
        if (!confirm(pregunta + '\n\nLo que está por revisar no se ha aplicado, así que ningún predio cambia. Queda registrado quién lo eliminó. Si hace falta otra vez, hay que volver a cargar el archivo.')) return;
        boton.disabled = true;
        pedir('POST', url, {}).then(function (j) { alert(j.mensaje); location.reload(); })
            .catch(function (e) { alert(e.message); location.reload(); });
    }
    document.querySelectorAll('.igac-quitar').forEach(function (b) {
        b.addEventListener('click', function () { eliminar(b, '/igac/resolucion/' + b.getAttribute('data-id') + '/eliminar', '¿Eliminar la resolución ' + b.getAttribute('data-resolucion') + '?'); });
    });
    document.querySelectorAll('.igac-quitar-archivo').forEach(function (b) {
        b.addEventListener('click', function () { eliminar(b, '/igac/cargue/' + b.getAttribute('data-id') + '/eliminar', '¿Eliminar las ' + b.getAttribute('data-cuantas') + ' resoluciones por revisar de ' + b.getAttribute('data-archivo') + '?'); });
    });

    // Un solo buscador, en las aplicadas (2026-12-29): número y asunto se buscan en la tabla; el código o la matrícula de
    // un predio, en el servidor, que dice en qué resoluciones está.
    var campoBuscar = document.getElementById('igac-buscar'), buscando = 0, espera = null;
    if (campoBuscar) {
        var filasAplicadas = Array.prototype.slice.call(document.querySelectorAll('#igac-tabla-aplicadas tbody tr'));
        var notaBuscar = document.getElementById('igac-buscar-nota');
        var nota = function (texto) { notaBuscar.textContent = texto || ''; notaBuscar.style.display = texto ? '' : 'none'; };
        var mostrar = function (cual) { return filasAplicadas.filter(function (tr) { var si = cual(tr); tr.style.display = si ? '' : 'none'; return si; }).length; };
        var textoHallado = function (f) {
            var que = { cancela: 'se cancela', nuevo: 'predio nuevo', cambio: 'cambia', informativo: 'sin cambios' }[f.accion] || f.accion;
            var rel = f.relacion.length ? (f.accion === 'nuevo' ? ', sale de ' : (f.relacion.length > 1 ? ', lo reemplazan ' : ', lo reemplaza ')) + f.relacion.slice(0, 3).join(', ') + (f.relacion.length > 3 ? ' y ' + (f.relacion.length - 3) + ' más' : '') : '';
            return 'Predio ' + f.numero_predial + (f.matricula ? ' (matrícula ' + f.matricula + ')' : '') + ': ' + que + rel;
        };
        var buscar = function () {
            var mio = ++buscando, q = campoBuscar.value.trim(), texto = q.toLowerCase(), numero = q.replace(/[\s.\-]/g, '');
            filasAplicadas.forEach(function (tr) { tr.querySelector('.igac-hallado').textContent = ''; });
            nota('');
            var hay = mostrar(function (tr) { return !q || tr.getAttribute('data-texto').indexOf(texto) >= 0; });
            // El número de una resolución tiene hasta 6 cifras seguidas: con 7 o más se busca también como predio.
            var esPredio = /^[0-9A-Za-z]{4,30}$/.test(numero) && /[0-9]{3}/.test(numero) && (!hay || numero.length >= 7);
            if (!esPredio) { if (!hay) nota('Ninguna resolución aplicada coincide con "' + q + '".'); return; }
            nota('Buscando el predio...');
            pedir('GET', '/igac/buscar?q=' + encodeURIComponent(q)).then(function (j) {
                if (mio !== buscando) return;
                var por = {};
                j.filas.forEach(function (f) { (por[f.id] = por[f.id] || []).push(f); });
                hay = mostrar(function (tr) {
                    var suyas = por[tr.getAttribute('data-aplicada')];
                    if (suyas) {
                        tr.querySelector('.igac-hallado').innerHTML = suyas.slice(0, 5).map(function (f) { return '<div>' + esc(textoHallado(f)) + '</div>'; }).join('') +
                            (suyas.length > 5 ? '<div>y ' + (suyas.length - 5) + (suyas.length === 6 ? ' predio' : ' predios') + ' más</div>' : '');
                    }
                    return suyas || tr.getAttribute('data-texto').indexOf(texto) >= 0;
                });
                nota(!hay ? 'Ninguna resolución aplicada tiene el predio, la matrícula o el número "' + q + '".' : (j.hay_mas ? 'Hay más resultados: escriba más números del código.' : ''));
            }).catch(function (e) { if (mio === buscando) nota(e.message); });
        };
        campoBuscar.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(buscar, 300); });
    }
    document.querySelectorAll('.igac-ver').forEach(function (b) { b.addEventListener('click', function () { abrir(b.getAttribute('data-id')); }); });
})();
</script>
@endpush
@endsection

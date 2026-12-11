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
    .igac-cambios { width: 100%; font-size: 13px; margin-top: 8px; }
    .igac-cambios td { padding: 3px 6px; border-top: 1px solid #f0f2f4; }
    .igac-cambios td:first-child { color: #6b7880; width: 30%; }
    .igac-cambios .antes { text-decoration: line-through; color: #a0522d; }
    .igac-cambios .despues { color: #1d6b40; font-weight: 600; }
    .igac-aviso { font-size: 13px; color: #8a5a00; margin-top: 6px; }
    .igac-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    #igac-detalle .modal-dialog { width: 96%; max-width: 1100px; }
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

            <div class="white-box">
                <div style="display:flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap;">
                    <div class="form-group" style="margin:0; min-width: 280px;">
                        <label class="control-label" for="igac-cargue">Archivo cargado</label>
                        <select id="igac-cargue" class="form-control" onchange="location.href='{{ route('igac.archivo') }}?cargue=' + this.value">
                            @forelse($cargues as $c)
                                <option value="{{ $c->id }}" {{ $cargue && $cargue->id == $c->id ? 'selected' : '' }}>{{ $c->archivo }} &middot; {{ \Carbon\Carbon::parse($c->created_at)->format('d/m/Y H:i') }} &middot; {{ $c->resoluciones }} resoluciones</option>
                            @empty
                                <option value="">Todav&iacute;a no se ha cargado ning&uacute;n archivo</option>
                            @endforelse
                        </select>
                    </div>
                    @if($cargue && $puedeAplicar)
                    <div style="display:flex; gap: 8px; flex-wrap: wrap;">
                        <label class="btn btn-default btn-outline" style="margin:0;" for="igac-mas-pdfs"><i class="fa fa-file-pdf-o"></i>&nbsp; Agregar PDF</label>
                        <input type="file" id="igac-mas-pdfs" accept=".pdf,application/pdf" multiple style="display:none;">
                        @if(($resumen['pendiente'] ?? 0) > 0)
                        <button type="button" id="igac-todas" class="btn btn-success"><i class="fa fa-check-square-o"></i>&nbsp; Aplicar las que no necesitan revisi&oacute;n</button>
                        @endif
                    </div>
                    @endif
                </div>

                @if($cargue)
                    <div class="igac-chips m-t-15">
                        <span class="igac-chip">{{ $cargue->lineas }} l&iacute;neas{{ $cargue->lineas_malas ? ' (' . $cargue->lineas_malas . ' sin leer)' : '' }}</span>
                        <span class="igac-chip">{{ $cargue->resoluciones }} resoluciones</span>
                        <span class="igac-chip">{{ $cargue->predios }} predios</span>
                        <span class="igac-chip">{{ $resumen['pendiente'] ?? 0 }} pendientes</span>
                        <span class="igac-chip">{{ $resumen['aplicada'] ?? 0 }} aplicadas</span>
                        @if(!empty($resumen['repetida']))<span class="igac-chip">{{ $resumen['repetida'] }} ya cargadas antes</span>@endif
                        @if(!empty($resumen['reemplazada']))<span class="igac-chip">{{ $resumen['reemplazada'] }} reemplazadas por un archivo m&aacute;s reciente</span>@endif
                        <span class="igac-chip">{{ $resoluciones->whereNull('pdf')->count() }} sin PDF</span>
                    </div>
                    @if($cargue->estado !== 'listo')
                        <div class="alert alert-warning">Este cargue no termin&oacute; de subir. C&aacute;rguelo de nuevo.</div>
                    @endif
                    <input type="search" id="igac-filtro" class="form-control m-b-10" placeholder="Buscar por n&uacute;mero o asunto..." style="max-width: 360px;">
                    <div class="table-responsive">
                        <table class="table table-hover igac-tabla">
                            <thead><tr><th>Resoluci&oacute;n</th><th>Fecha</th><th>Asunto</th><th class="text-right">Predios</th><th>Estado</th><th></th></tr></thead>
                            <tbody>
                            @foreach($resoluciones as $r)
                                <tr data-id="{{ $r->id }}" data-texto="{{ mb_strtolower($r->resolucion . ' ' . $r->asunto) }}">
                                    <td class="igac-num">{{ $r->resolucion }}</td>
                                    <td class="igac-num">{{ $r->fecha ? \Carbon\Carbon::parse($r->fecha)->format('d/m/Y') : '—' }}</td>
                                    <td style="font-size: 13px;">{{ $r->asunto ? \Illuminate\Support\Str::limit(preg_replace('/^POR MEDIO DE LA CUAL (SE )?/i', '', $r->asunto), 70) : ($r->pdf ? 'Asunto no legible en el PDF' : 'Sin PDF') }}</td>
                                    <td class="text-right igac-num">{{ $r->predios }}</td>
                                    <td><span class="igac-estado {{ $r->estado }}">{{ ['pendiente' => 'Pendiente', 'aplicada' => 'Aplicada', 'repetida' => 'Ya cargada', 'reemplazada' => 'Reemplazada'][$r->estado] ?? $r->estado }}</span></td>
                                    <td class="text-right"><button type="button" class="btn btn-sm btn-default btn-outline igac-ver" data-id="{{ $r->id }}">Revisar</button></td>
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
                    <input type="search" id="igac-filtro-aplicadas" class="form-control m-b-10" placeholder="Buscar por n&uacute;mero o asunto..." style="max-width: 360px;">
                    <div class="table-responsive">
                        <table class="table table-hover igac-tabla" id="igac-tabla-aplicadas">
                            <thead><tr><th>Resoluci&oacute;n</th><th>Fecha</th><th>Asunto</th><th class="text-right">Predios</th><th>Aplicada el</th><th>Por</th><th></th></tr></thead>
                            <tbody>
                            @foreach($aplicadas as $a)
                                <tr data-texto="{{ mb_strtolower($a->resolucion . ' ' . $a->asunto) }}">
                                    <td class="igac-num">{{ $a->resolucion }}</td>
                                    <td class="igac-num">{{ $a->fecha ? \Carbon\Carbon::parse($a->fecha)->format('d/m/Y') : '—' }}</td>
                                    <td style="font-size: 13px;">{{ $a->asunto ? \Illuminate\Support\Str::limit(preg_replace('/^POR MEDIO DE LA CUAL (SE )?/i', '', $a->asunto), 70) : '—' }}</td>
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
    var CARGUE = {{ $cargue ? (int) $cargue->id : 'null' }};
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var LOTE = 500;

    // Escapa también comillas: el resultado se usa dentro de atributos (data-numero="...").
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function pesos(v) { return v == null || v === '' ? '—' : '$' + Math.round(Number(v)).toLocaleString('es-CO'); }
    function num(v) { return v == null || v === '' ? '—' : Number(v).toLocaleString('es-CO'); }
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
            return pedir('POST', '/igac/cargue/' + idCargue + '/pdf', f, true)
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
            avance('Listo.' + (r.malos.length ? ' ' + r.malos.length + ' PDF no se pudieron asociar.' : ''), null);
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
        subirPdfs(CARGUE, masPdfs.files).then(function (r) {
            alert(r.hechos + ' PDF asociados.' + (r.malos.length ? '\nSin asociar:\n' + r.malos.slice(0, 15).join('\n') : ''));
            location.reload();
        });
    });

    var botonTodas = document.getElementById('igac-todas');
    if (botonTodas) botonTodas.addEventListener('click', function () {
        if (!confirm('Se aplicarán, en orden de expedición, las resoluciones pendientes que tienen fecha, no crean predios, no tienen avisos y no esperan a otra. Las demás quedan para revisar una a una. ¿Seguir?')) return;
        botonTodas.disabled = true;
        botonTodas.innerHTML = '<i class="fa fa-spinner fa-spin"></i>&nbsp; Aplicando...';
        pedir('POST', '/igac/cargue/' + CARGUE + '/aplicar_todas', {}).then(function (j) {
            alert(j.mensaje); location.reload();
        }).catch(function (e) { alert(e.message); location.reload(); });
    });

    function filtrar(idCampo, selector) {
        var campo = document.getElementById(idCampo);
        if (campo) campo.addEventListener('input', function () {
            var q = campo.value.trim().toLowerCase();
            document.querySelectorAll(selector).forEach(function (tr) {
                tr.style.display = !q || tr.getAttribute('data-texto').indexOf(q) >= 0 ? '' : 'none';
            });
        });
    }
    filtrar('igac-filtro', '.igac-tabla:not(#igac-tabla-aplicadas) tbody tr');
    filtrar('igac-filtro-aplicadas', '#igac-tabla-aplicadas tbody tr');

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

    function pintarPredio(p, plan) {
        var etiqueta = { cambio: 'Cambio', nuevo: 'Predio nuevo', cancela: 'Se cancela', informativo: 'Sin cambios' }[p.accion] || p.accion;
        var h = '<div class="igac-predio"><h5><span class="igac-accion ' + p.accion + '">' + etiqueta + '</span><span class="igac-num">' + esc(p.numero_predial) + '</span>';
        if (p.no_hallado) h += '<span class="igac-estado pendiente">No est&aacute; en el sistema</span>';
        if (p.predial_anterior && /[1-9]/.test(p.predial_anterior)) h += '<span class="text-muted" style="font-weight:normal;">anterior ' + esc(p.predial_anterior) + '</span>';
        if (p.matricula) h += '<span class="text-muted" style="font-weight:normal;">matrícula ' + esc(p.matricula) + '</span>';
        if (p.id_predio) h += '<span class="text-muted" style="font-weight:normal;">· en el sistema por ' + esc(p.hallado_por || 'código') + '</span>';
        h += '</h5>';
        if (p.accion === 'informativo') {
            h += '<p class="text-muted m-t-10" style="font-size:13px;">El archivo solo trae matrícula o avalúos de este predio: no se cambia nada en el sistema.</p>';
        } else if (p.accion !== 'cancela') {
            h += '<div class="igac-cols"><div><h6>Propietarios hoy</h6>' + listaPropietarios(p.propietarios_antes) + '</div>' +
                 '<div><h6>Propietarios según la resolución' + (p.cambia_propietarios ? '' : ' (sin cambio)') + '</h6>' + listaPropietarios(p.propietarios_despues) + '</div></div>';
        }
        var claves = Object.keys(p.despues || {}).filter(function (c) { return ['zona','sector','comuna','barrio','manzana','terreno','condicion','edificio_torre','piso','propiedad','id_zona'].indexOf(c) < 0; });
        if (claves.length) {
            h += '<table class="igac-cambios"><tbody>' + claves.map(function (c) {
                var antes = p.antes && c in p.antes ? p.antes[c] : null;
                return '<tr><td>' + esc(plan.nombres[c] || c) + '</td><td>' + (p.id_predio ? '<span class="antes">' + valorCampo(c, antes) + '</span> &rarr; ' : '') + '<span class="despues">' + valorCampo(c, p.despues[c]) + '</span></td></tr>';
            }).join('') + '</tbody></table>';
        } else if (p.accion === 'cambio') {
            h += '<p class="text-muted m-t-10" style="font-size:13px;">Los datos del predio no cambian' + (p.cambia_propietarios ? '; solo los propietarios.' : '.') + '</p>';
        }
        var anios = Object.keys(p.avaluos_igac || {});
        if (anios.length) {
            h += '<p class="m-t-10" style="font-size:13px;"><b>Avalúos del IGAC:</b> ' + anios.map(function (a) { return a + ': ' + pesos(p.avaluos_igac[a].avaluo); }).join(' · ') +
                 (p.avaluo_actual != null ? ' <span class="text-muted">(en el sistema: ' + pesos(p.avaluo_actual) + ')</span>' : '') + '</p>';
        }
        if (p.nota_avaluo) h += '<p class="text-muted" style="font-size:13px;"><i class="fa fa-info-circle"></i> ' + esc(p.nota_avaluo) + '</p>';
        (p.avisos || []).forEach(function (a) { h += '<div class="igac-aviso"><i class="fa fa-exclamation-triangle"></i> ' + esc(a) + '</div>'; });
        if (p.accion === 'nuevo' && PUEDE && plan.resolucion.estado === 'pendiente') {
            var zonas = (plan.zonas || []).map(function (z) { return '<option value="' + z.id + '"' + (Number(z.id) === Number(p.despues.id_zona) ? ' selected' : '') + '>' + esc(z.descripcion) + '</option>'; }).join('');
            h += '<div class="row m-t-10 igac-nuevo" data-numero="' + esc(p.numero_predial) + '">' +
                 '<div class="col-sm-4"><label class="control-label">Tarifa (por mil)</label><input type="number" step="0.01" min="0" class="form-control" name="tarifa_actual" required></div>' +
                 '<div class="col-sm-4"><label class="control-label">Último año pagado</label><input type="number" min="1990" max="2100" class="form-control" name="ultimo_anio_pago" value="' + (new Date().getFullYear() - 1) + '" required></div>' +
                 '<div class="col-sm-4"><label class="control-label">Zona</label><select class="form-control" name="id_zona">' + zonas + '</select></div></div>';
        }
        return h + '</div>';
    }

    function abrir(id) {
        var cuerpo = document.getElementById('igac-detalle-cuerpo');
        var pie = document.getElementById('igac-detalle-pie');
        cuerpo.innerHTML = '<p><i class="fa fa-spinner fa-spin"></i> Revisando...</p>';
        pie.innerHTML = '';
        $('#igac-detalle').modal('show');
        pedir('GET', '/igac/resolucion/' + id).then(function (plan) {
            var r = plan.resolucion;
            document.getElementById('igac-detalle-titulo').textContent = 'Resolución ' + r.resolucion;
            var h = '<p style="margin-bottom:6px;">' + (r.asunto ? esc(r.asunto) : '<span class="text-muted">' + (r.pdf ? 'El asunto no se pudo leer del PDF (ábralo con Ver PDF).' : 'Sin PDF') + '</span>') + '</p>' +
                    '<p class="text-muted" style="font-size:13px;">Fecha ' + fechaCorta(r.fecha) + ' · radicación ' + esc(r.radicacion) + ' · ' + plan.predios.length + ' predio(s)' +
                    (r.pdf ? ' · <a href="/igac/resolucion/' + r.id + '/pdf" target="_blank" rel="noopener">Ver PDF</a>' : '') + '</p>';
            if (r.estado === 'aplicada') h += '<div class="alert alert-success">Aplicada el ' + fechaCorta(r.aplicada_en) + '. Lo que se ve abajo es cómo están hoy los predios.</div>';
            (plan.problemas || []).forEach(function (pr) { h += '<div class="alert alert-warning" style="margin-bottom:8px;">' + esc(pr) + '</div>'; });
            h += plan.predios.map(function (p) { return pintarPredio(p, plan); }).join('');
            cuerpo.innerHTML = h;

            var botones = '<button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>';
            if (PUEDE && r.estado === 'pendiente') {
                botones = '<div style="display:flex; gap:8px; justify-content:flex-end; align-items:center; flex-wrap:wrap;">' +
                    '<label style="margin:0; font-weight:normal;">Fecha de la resolución <input type="date" id="igac-fecha" class="form-control" style="display:inline-block; width:auto;" value="' + esc((r.fecha || '').substr(0, 10)) + '"></label>' +
                    botones + '<button type="button" id="igac-aplicar" class="btn btn-success"' + (plan.puede_aplicar ? '' : ' disabled') + '><i class="fa fa-check"></i>&nbsp; Aplicar a los predios</button></div>';
            } else if (PUEDE && r.estado === 'aplicada') {
                botones += '<button type="button" id="igac-deshacer" class="btn btn-danger btn-outline"><i class="fa fa-undo"></i>&nbsp; Deshacer</button>';
            }
            pie.innerHTML = botones;

            var ap = document.getElementById('igac-aplicar');
            if (ap) ap.addEventListener('click', function () {
                var nuevos = {}, falta = false;
                cuerpo.querySelectorAll('.igac-nuevo').forEach(function (div) {
                    var d = {};
                    div.querySelectorAll('input,select').forEach(function (el) { d[el.name] = el.value; if (el.required && !el.value) falta = true; });
                    nuevos[div.getAttribute('data-numero')] = d;
                });
                if (falta) { alert('Escriba la tarifa y el último año pagado de los predios nuevos.'); return; }
                var fecha = document.getElementById('igac-fecha').value;
                if (!fecha) { alert('Escriba la fecha de la resolución.'); return; }
                if (!confirm('¿Aplicar la resolución ' + r.resolucion + ' a ' + plan.predios.length + ' predio(s)? Se puede deshacer.')) return;
                ap.disabled = true;
                pedir('POST', '/igac/resolucion/' + r.id + '/aplicar', { fecha: fecha, nuevos: nuevos }).then(function (j) {
                    alert(j.mensaje); location.reload();
                }).catch(function (e) { alert(e.message); ap.disabled = false; });
            });
            var de = document.getElementById('igac-deshacer');
            if (de) de.addEventListener('click', function () {
                if (!confirm('¿Deshacer la resolución ' + r.resolucion + '? Los predios vuelven a como estaban antes de aplicarla.')) return;
                de.disabled = true;
                pedir('POST', '/igac/resolucion/' + r.id + '/deshacer', {}).then(function (j) {
                    alert(j.mensaje); location.reload();
                }).catch(function (e) { alert(e.message); de.disabled = false; });
            });
        }).catch(function (e) { cuerpo.innerHTML = '<div class="alert alert-danger">' + esc(e.message) + '</div>'; });
    }
    document.querySelectorAll('.igac-ver').forEach(function (b) { b.addEventListener('click', function () { abrir(b.getAttribute('data-id')); }); });
})();
</script>
@endpush
@endsection

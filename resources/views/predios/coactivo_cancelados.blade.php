@extends('theme.default')
@section('content')
{{-- Predios > Otras operaciones > Predios cancelados en cobro coactivo (2026-12-29). Solo el Administrador. --}}
@php($n = function ($v) { return '$' . number_format((float) $v, 0, ',', '.'); })
<style>
    .cc-buscar { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
    .cc-buscar .form-group { margin: 0 !important; flex: 1 1 260px; max-width: 460px; }
    .cc-tabla td, .cc-tabla th { vertical-align: middle !important; }
    .cc-num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cc-datos { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px 18px; margin: 12px 0 0; }
    .cc-datos dt { font-size: 12px; font-weight: 600; color: #6b7880; }
    .cc-datos dd { margin: 0; overflow-wrap: anywhere; }
    .cc-coactivo { color: #a94442; font-weight: 600; }
    .cc-tabla label { margin: 0; font-weight: 600; cursor: pointer; }
    .cc-tabla tr.cc-no td { color: #6b7880; }
    .cc-generar { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; margin-top: 16px; }
    .cc-generar .form-group { margin: 0 !important; flex: 0 1 220px; }
    .cc-generar .form-group.cc-dueno { flex-basis: 320px; }
    #cc-aviso { margin: 14px 0 0; }
    @media (max-width: 767px) { .cc-tabla td.cc-ancha { white-space: normal !important; min-width: 180px; } .cc-generar .form-group, .cc-generar .btn { flex: 1 1 100%; } }
</style>
<div class="container-fluid">
    <div class="row bg-title">
        <div class="col-lg-7 col-md-8 col-sm-12 col-xs-12">
            <h4 class="page-title">Predios cancelados en cobro coactivo</h4>
        </div>
        <div class="col-lg-5 col-md-4 col-sm-12 col-xs-12">
            <ol class="breadcrumb">
                @if($idOpcion)<li><a href="/registro_predios/{{ $idOpcion }}" style="color: #fff;">Predios</a></li>@endif
                <li class="active">Cobro coactivo</li>
            </ol>
        </div>
    </div>

    <div class="row">
        <div class="col-sm-12">
        @if(!$instalado)
            <div class="alert alert-warning">Esta base no tiene las etapas de cobro de Gestión Predial, así que no hay años en cobro coactivo para mostrar.</div>
        @elseif($abierto && !$detalle)
            <div class="alert alert-warning">Ese predio no está cancelado. Factúrelo desde la pantalla Predios. <a href="/predios_cancelados/coactivo">Volver a la lista</a></div>
        @elseif($detalle)
            @php($p = $detalle['predio'])
            @php($hay = collect($detalle['bloques'])->whereNull('motivo')->isNotEmpty())
            <div class="white-box">
                <a href="/predios_cancelados/coactivo" class="btn btn-default btn-outline btn-sm pull-right"><i class="fa fa-arrow-left"></i>&nbsp; Volver a la lista</a>
                <h3 class="box-title" style="margin: 0; overflow-wrap: anywhere;">Predio {{ trim($p->codigo_predio) }}</h3>
                <p class="text-muted" style="margin: 4px 0 0;">Predio cancelado. Aquí se facturan solo los años en cobro coactivo que se quedaron en él.</p>
                <dl class="cc-datos">
                    <div><dt>Dirección</dt><dd>{{ trim($p->direccion) ?: '—' }}</dd></div>
                    <div><dt>Matrícula inmobiliaria</dt><dd>{{ $detalle['matricula'] ?: '—' }}</dd></div>
                    <div><dt>Código anterior</dt><dd>{{ trim((string) $p->codigo_predio_anterior) ?: '—' }}</dd></div>
                    <div><dt>Propietarios</dt><dd>@forelse($detalle['propietarios'] as $d){{ $d->nombre }} · {{ $d->identificacion }}@if(!$loop->last)<br>@endif @empty Sin asignar @endforelse</dd></div>
                </dl>
            </div>

            <div class="white-box">
                <h3 class="box-title" style="margin: 0 0 8px;">Lo que debe</h3>
                @if(!$detalle['bloques'])
                    <p class="text-muted">Este predio no tiene años pendientes.</p>
                @else
                @if(!$hay)<p>Ninguno de sus años pendientes se puede facturar aquí.</p>@endif
                <div class="table-responsive">
                    <table class="table cc-tabla" id="cc-anios">
                        <thead><tr><th>Año</th><th class="text-right">Avalúo</th><th class="text-right">Última liquidación</th><th>Factura</th><th>En qué va</th></tr></thead>
                        <tbody>
                        @foreach($detalle['bloques'] as $k => $b)
                            @foreach($b['filas'] as $f)
                            <tr class="{{ $b['motivo'] ? 'cc-no' : '' }}">
                                <td>
                                    @if(!$b['motivo'] && $loop->first)
                                        <label for="cc-b{{ $k }}"><input type="checkbox" class="cc-bloque" id="cc-b{{ $k }}" data-factura="{{ $b['factura'] }}" data-anios="{{ implode(',', $b['anios']) }}"> {{ $f['anio'] }}</label>
                                    @elseif(!$b['motivo'])
                                        <label for="cc-b{{ $k }}" style="padding-left: 21px;">{{ $f['anio'] }}</label>
                                    @else
                                        {{ $f['anio'] }}
                                    @endif
                                </td>
                                <td class="text-right cc-num">{{ $n($f['avaluo']) }}</td>
                                <td class="text-right cc-num">{{ $n($f['valor']) }}</td>
                                <td class="cc-num">{{ $f['factura'] ?: 'Sin factura' }}</td>
                                <td class="cc-ancha">
                                    @if($f['coactivo'])<span class="cc-coactivo">Cobro coactivo</span>@if($b['motivo']). {{ $b['motivo'] }}@endif
                                    @elseif($b['motivo']){{ $b['motivo'] }}{{ $f['determinacion'] ? ': está en determinación' : '' }}
                                    @else Va en la misma factura @endif
                                    @if($f['nota']) · {{ $f['nota'] }}@endif
                                </td>
                            </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($hay)
                <p class="text-muted" style="font-size: 13px;">Al generar la factura el valor se vuelve a liquidar, con los intereses hasta la fecha de pago. Los años que comparten una factura van juntos y conservan su número; si esa factura también tenía años que ya no van, sale con un número nuevo.</p>
                <form id="cc-form" class="cc-generar" data-url="/predios_cancelados/coactivo/{{ $p->id }}/factura">
                    <div class="form-group">
                        <label class="control-label" for="cc-fecha">Fecha de pago</label>
                        <input type="date" id="cc-fecha" class="form-control" min="{{ $fechaMin }}" max="{{ $fechaMax }}" value="{{ $fechaSugerida }}" required>
                    </div>
                    @if(count($detalle['propietarios']) > 1)
                    <div class="form-group cc-dueno">
                        <label class="control-label" for="cc-propietario">A nombre de</label>
                        <select id="cc-propietario" class="form-control">
                            @foreach($detalle['propietarios'] as $d)<option value="{{ $d->id }}"{{ trim($d->jerarquia) === '001' ? ' selected' : '' }}>{{ $d->nombre }}</option>@endforeach
                        </select>
                    </div>
                    @endif
                    <button type="submit" id="cc-generar" class="btn btn-info"><i class="fa fa-file-pdf-o"></i>&nbsp; Generar factura</button>
                </form>
                <div id="cc-aviso" role="status" aria-live="polite"></div>
                @endif
                @endif
            </div>
        @else
            <div class="white-box">
                <p style="margin-bottom: 14px;">Predios cancelados que todavía deben años en cobro coactivo. Solo el Administrador ve esta pantalla.</p>
                <form method="get" action="/predios_cancelados/coactivo" class="cc-buscar">
                    <div class="form-group">
                        <label class="control-label" for="cc-buscar">Código, matrícula, propietario o dirección</label>
                        <input type="text" id="cc-buscar" name="buscar" class="form-control" value="{{ $buscar }}" autocomplete="off">
                    </div>
                    <button type="submit" class="btn btn-info"><i class="fa fa-search"></i>&nbsp; Buscar</button>
                    @if($buscar !== '')<a href="/predios_cancelados/coactivo" class="btn btn-default btn-outline">Ver todos</a>@endif
                </form>
                @if($lista['predios']->isEmpty())
                    <p class="text-muted m-t-20">{{ $buscar !== '' ? 'Ningún predio cancelado con años en cobro coactivo coincide con esa búsqueda.' : 'No hay predios cancelados que deban años en cobro coactivo.' }}</p>
                @else
                <div class="table-responsive m-t-20">
                    <table class="table table-hover cc-tabla">
                        <thead><tr><th>Predio</th><th>Propietario</th><th>Dirección</th><th>Años en coactivo</th><th class="text-right">Última liquidación</th><th></th></tr></thead>
                        <tbody>
                        @foreach($lista['predios'] as $x)
                            <tr>
                                <td class="cc-num">{{ $x->codigo_predio }}</td>
                                <td class="cc-ancha">{{ $x->propietario ?: 'Sin asignar' }}</td>
                                <td class="cc-ancha">{{ $x->direccion }}</td>
                                <td class="cc-num">{{ (int) $x->cuantos === 1 ? $x->desde : $x->cuantos . ', de ' . $x->desde . ' a ' . $x->hasta }}</td>
                                <td class="text-right cc-num">{{ $n($x->valor) }}</td>
                                <td class="text-right"><a class="btn btn-info btn-outline btn-sm" href="/predios_cancelados/coactivo?predio={{ $x->id }}" aria-label="Abrir el predio {{ $x->codigo_predio }}">Abrir</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($lista['mas'])<p class="text-muted">Se muestran los primeros {{ $lista['predios']->count() }}. Busque por código, matrícula o propietario para encontrar los demás.</p>@endif
                @endif
            </div>
        @endif
        </div>
    </div>
</div>
@push('scripts')
<script>
(function () {
    var form = document.getElementById('cc-form');
    if (!form) return;
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var boton = document.getElementById('cc-generar'), aviso = document.getElementById('cc-aviso');
    var casillas = [].slice.call(document.querySelectorAll('.cc-bloque'));
    var CLAVE = 'cc-factura-lista';

    function decir(texto, tipo) {
        aviso.className = texto ? 'alert alert-' + (tipo || 'info') : '';
        aviso.textContent = texto;
    }

    // Una factura a la vez: al marcar años de otra factura se quitan los de la anterior.
    casillas.forEach(function (c) {
        c.addEventListener('change', function () {
            if (c.checked) casillas.forEach(function (o) { if (o.getAttribute('data-factura') !== c.getAttribute('data-factura')) o.checked = false; });
            decir('');
        });
    });

    // La página se recarga después de generar, para mostrar el número y el valor nuevos.
    try {
        var lista = sessionStorage.getItem(CLAVE);
        if (lista) { sessionStorage.removeItem(CLAVE); decir(lista, 'success'); }
    } catch (e) {}

    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var anios = [];
        casillas.forEach(function (c) { if (c.checked) anios = anios.concat(c.getAttribute('data-anios').split(',')); });
        if (!anios.length) { decir('Marque los años que va a facturar.', 'warning'); return; }
        var dueno = document.getElementById('cc-propietario');
        boton.disabled = true;
        decir('Generando la factura...');
        fetch(form.getAttribute('data-url'), {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ anios: anios, fecha_pago: document.getElementById('cc-fecha').value, propietario: dueno ? dueno.value : '-1' })
        }).then(function (r) {
            if (r.ok && (r.headers.get('content-type') || '').indexOf('application/pdf') === 0) {
                var m = /filename="?([^";]+)"?/i.exec(r.headers.get('content-disposition') || '');
                return r.blob().then(function (b) {
                    var a = document.createElement('a'), nombre = m ? m[1] : 'factura.pdf';
                    a.href = URL.createObjectURL(b);
                    a.download = nombre;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    try { sessionStorage.setItem(CLAVE, 'La factura ' + nombre.split('_')[0] + ' se descargó. Búsquela en las descargas del navegador.'); } catch (e) {}
                    setTimeout(function () { URL.revokeObjectURL(a.href); location.reload(); }, 1200);
                });
            }
            return r.json().catch(function () { return {}; }).then(function (j) {
                throw new Error(j.mensaje || (r.status === 419 || r.ok ? 'Su sesión se cerró. Vuelva a entrar y genere la factura otra vez.' : 'El servidor respondió ' + r.status + '. No se generó la factura.'));
            });
        }).catch(function (e) {
            boton.disabled = false;
            decir(e instanceof TypeError ? 'No hay conexión con el servidor. Revise si la factura quedó antes de generarla otra vez.' : e.message, 'danger');
        });
    });
})();
</script>
@endpush
@endsection

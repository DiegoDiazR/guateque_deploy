@extends('theme.default')
@section('content')
{{-- Administración > Roles (2026-12-07): qué ve y qué puede hacer cada rol. --}}
<style>
    .roles-lista { list-style: none; margin: 0; padding: 0; }
    .roles-lista li { margin-bottom: 6px; }
    .roles-lista a { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 9px 12px; border: 1px solid #e4e7ea; border-radius: 4px; color: #313131; }
    .roles-lista a:hover { background: #f7f9fa; text-decoration: none; }
    .roles-lista a.activo { border-color: #2cabe3; background: #eef8fd; font-weight: 600; }
    .roles-lista .roles-cuenta { font-size: 12px; color: #6b7880; font-weight: normal; white-space: nowrap; }
    .roles-grupo { border: 1px solid #e4e7ea; border-radius: 4px; padding: 10px 14px 4px; margin-bottom: 14px; }
    .roles-grupo h5 { margin: 0 0 8px; font-weight: 600; display: flex; justify-content: space-between; align-items: center; }
    .roles-grupo h5 a { font-size: 12px; font-weight: normal; }
    .roles-opciones { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 2px 16px; }
    .roles-opciones label { font-weight: normal; display: flex; gap: 8px; align-items: flex-start; padding: 4px 0; cursor: pointer; margin: 0; }
    .roles-opciones label input { margin-top: 3px; }
    .roles-opciones small { display: block; color: #6b7880; }
    .roles-nota { color: #6b7880; font-size: 13px; }
</style>
<div class="container-fluid">
    <div class="row bg-title">
        <div class="col-lg-5 col-md-8 col-sm-12 col-xs-12">
            <h4 class="page-title">{!! $opcion->descripcion ?? 'Roles' !!}</h4>
        </div>
        <div class="col-lg-7 col-md-4 col-sm-12 col-xs-12">
            <ol class="breadcrumb"><li class="active">{{ Session::get('desc_role') }}</li></ol>
        </div>
    </div>

    @if(Session::get('success'))
        <div class="alert alert-success">{!! Session::get('success') !!}</div>
    @endif
    @if(Session::get('fail'))
        <div class="alert alert-danger">{!! Session::get('fail') !!}</div>
    @endif
    @if(!$hayTabla)
        <div class="alert alert-warning">La base todavía no tiene la tabla de permisos. Se pueden ver los roles, pero para guardar hay que correr primero el script de instalación de Roles.</div>
    @endif

    <div class="row">
        <div class="col-md-4 col-lg-3">
            <div class="white-box">
                <h3 class="box-title m-b-15">Roles</h3>
                <ul class="roles-lista">
                    @foreach($roles as $r)
                        <li>
                            <a href="/registro_roles/{{ $idOpcion }}?rol={{ $r->id }}" class="{{ $rol && $rol->id == $r->id ? 'activo' : '' }}">
                                <span>{{ $r->descripcion }}</span>
                                <span class="roles-cuenta">{{ (int) $r->activos }} {{ (int) $r->activos === 1 ? 'usuario' : 'usuarios' }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                <hr>
                <h3 class="box-title m-b-10">Nuevo rol</h3>
                <form action="{{ route('roles.crear') }}" method="post">
                    @csrf
                    <div class="form-group">
                        <label class="control-label" for="nuevo_rol">Nombre</label>
                        <input type="text" id="nuevo_rol" name="descripcion" class="form-control" maxlength="50" required placeholder="Ej.: Cajero, Catastro">
                    </div>
                    <div class="form-group">
                        <label class="control-label" for="copiar_de">Empezar con los permisos de</label>
                        <select id="copiar_de" name="copiar_de" class="form-control">
                            <option value="0">Ninguno (sin permisos)</option>
                            @foreach($roles as $r)
                                @if($r->id != 1)
                                    <option value="{{ $r->id }}">{{ $r->descripcion }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-info btn-block"{{ $hayTabla ? '' : ' disabled' }}>Crear rol</button>
                </form>
            </div>
        </div>

        <div class="col-md-8 col-lg-9">
            <div class="white-box">
            @if(!$rol)
                <p class="roles-nota">No hay roles.</p>
            @elseif($esAdministrador)
                <h3 class="box-title">{{ $rol->descripcion }}</h3>
                <p>El Administrador ve todas las opciones y puede hacer todas las acciones. Este rol no se modifica.</p>
                <p class="roles-nota">Para dar permisos a otras personas, cree un rol o modifique el Operador y asígneselo en Usuarios.</p>
            @else
                <form action="{{ route('roles.guardar') }}" method="post" id="form-rol">
                    @csrf
                    <input type="hidden" name="id_rol" value="{{ $rol->id }}">
                    <div class="row">
                        <div class="col-sm-8">
                            <div class="form-group">
                                <label class="control-label" for="descripcion_rol">Nombre del rol</label>
                                <input type="text" id="descripcion_rol" name="descripcion" class="form-control" maxlength="50" required value="{{ $rol->descripcion }}">
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <label class="control-label">&nbsp;</label>
                            <p class="roles-nota" style="margin-top: 8px;">{{ (int) $rol->activos }} usuario(s) activo(s) con este rol.</p>
                        </div>
                    </div>

                    <h4 class="m-t-10">Pantallas del menú que ve</h4>
                    @foreach($padres as $padre)
                        @php($lista = $hijos[(string) $padre->id] ?? [])
                        @if(count($lista) > 0)
                            <div class="roles-grupo">
                                <h5><span><i class="{{ $padre->icono }}"></i>&nbsp; {!! $padre->titulo !!}</span><a href="#" class="roles-todas" data-grupo="g{{ $padre->id }}">Marcar todas</a></h5>
                                <div class="roles-opciones">
                                    @foreach($lista as $h)
                                        @if(in_array($h->url, \App\Support\Permisos::SOLO_ADMINISTRADOR, true))
                                        <label style="cursor: default; color: #6b7880;">
                                            <input type="checkbox" disabled>
                                            <span><i class="{{ $h->icono }}"></i>&nbsp; {!! $h->titulo !!}<small>Solo el Administrador</small></span>
                                        </label>
                                        @continue
                                        @endif
                                        <label>
                                            <input type="checkbox" name="opciones[]" value="{{ $h->id }}" class="g{{ $padre->id }}" {{ isset($marcadas[(string) $h->id]) ? 'checked' : '' }}>
                                            <span><i class="{{ $h->icono }}"></i>&nbsp; {!! $h->titulo !!}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach

                    @foreach(\App\Support\Permisos::GRUPOS as $prefijo => $grupo)
                    <h4 class="m-t-20">{{ $grupo[0] }}</h4>
                    <p class="roles-nota">{{ $grupo[2] }}</p>
                    <div class="roles-grupo">
                        <h5><span><i class="{{ $grupo[1] }}"></i>&nbsp; Acciones</span><a href="#" class="roles-todas" data-grupo="ga{{ $prefijo }}">Marcar todas</a></h5>
                        <div class="roles-opciones">
                            @foreach($catalogo as $clave => $info)
                                @if(strpos($clave, $prefijo . '.') === 0)
                                <label>
                                    <input type="checkbox" name="acciones[]" value="{{ $clave }}" class="ga{{ $prefijo }}" {{ !empty($acciones[$clave]) ? 'checked' : '' }}>
                                    <span>{{ $info[0] }}<small>{{ $info[1] }}</small></span>
                                </label>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    @endforeach

                    <div class="m-t-20" style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="submit" class="btn btn-success"{{ $hayTabla ? '' : ' disabled' }}><i class="fa fa-check"></i>&nbsp; Guardar permisos</button>
                    </div>
                </form>
                @if($rol->id != 2)
                    <form action="{{ route('roles.eliminar') }}" method="post" class="m-t-10" onsubmit="return confirm('¿Eliminar el rol {{ addslashes($rol->descripcion) }}? Solo se puede si no tiene usuarios.');">
                        @csrf
                        <input type="hidden" name="id_rol" value="{{ $rol->id }}">
                        <button type="submit" class="btn btn-default btn-outline"{!! (int) $rol->usuarios > 0 ? ' disabled title="Tiene usuarios"' : '' !!}><i class="fa fa-trash-o"></i>&nbsp; Eliminar rol</button>
                    </form>
                @endif
            @endif
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
    $(document).on('click', '.roles-todas', function (e) {
        e.preventDefault();
        var cajas = $('input.' + $(this).data('grupo'));
        var todas = cajas.length === cajas.filter(':checked').length;
        cajas.prop('checked', !todas);
    });
</script>
@endpush
@endsection

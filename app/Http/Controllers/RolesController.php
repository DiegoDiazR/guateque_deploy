<?php

namespace App\Http\Controllers;

use App\Models\Opcion;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pantalla Roles (Administración > Roles, 2026-12-07).
 *
 * El Administrador crea roles y marca, para cada uno, qué opciones del menú ve (Procesos, Parametrización...)
 * y qué acciones puede hacer en Predios. El rol Administrador no se edita: siempre puede todo.
 */
class RolesController extends Controller
{
    public function index(Request $request, $id)
    {
        if (!$request->session()->exists('userid')) {
            return redirect('/');
        }
        $opcion = Opcion::where('id', '=', base64_decode($id))->first();

        $roles = DB::table('tipos_usuarios')
            ->leftJoin('usuarios', 'usuarios.id_tipo_usuario', '=', 'tipos_usuarios.id')
            ->groupBy('tipos_usuarios.id', 'tipos_usuarios.descripcion', 'tipos_usuarios.view')
            ->orderBy('tipos_usuarios.id')
            ->select('tipos_usuarios.id', 'tipos_usuarios.descripcion', 'tipos_usuarios.view',
                DB::raw('count(usuarios.id) as usuarios'),
                DB::raw("sum(case when usuarios.estado = 'A' then 1 else 0 end) as activos"))
            ->get();

        $idRol = (int) $request->query('rol', 0);
        $rol = $roles->firstWhere('id', $idRol) ?: $roles->firstWhere('id', Permisos::TIPO_OPERADOR) ?: $roles->first();

        // Opciones del menú: padres con sus hijos, en el orden en que las ve el Administrador.
        $todas = DB::table('opciones')->where('estado', 'A')->orderBy('id')->get();
        $padres = $todas->whereNull('opcion_padre')->values();
        $hijos = [];
        foreach ($todas as $o) {
            if ($o->opcion_padre !== null) {
                $hijos[(string) $o->opcion_padre][] = $o;
            }
        }

        $marcadas = [];
        $acciones = [];
        if ($rol) {
            foreach (DB::table('opciones_tipos_usuarios')->where('id_tipo_usuario', $rol->id)->pluck('id_opcion') as $idOpcion) {
                $marcadas[(string) $idOpcion] = true;
            }
            foreach (array_keys(Permisos::ACCIONES) as $clave) {
                $acciones[$clave] = Permisos::puede($clave, $rol->id);
            }
        }

        return view('admin.registro_roles', [
            'opcion' => $opcion,
            'idOpcion' => $id,
            'roles' => $roles,
            'rol' => $rol,
            'padres' => $padres,
            'hijos' => $hijos,
            'marcadas' => $marcadas,
            'acciones' => $acciones,
            'catalogo' => Permisos::ACCIONES,
            'hayTabla' => Permisos::hayTabla(),
            'esAdministrador' => $rol && (int) $rol->id === Permisos::TIPO_ADMINISTRADOR,
        ]);
    }

    public function crear(Request $request)
    {
        $nombre = trim((string) $request->input('descripcion'));
        if ($nombre === '' || mb_strlen($nombre) > 50) {
            return back()->with(['fail' => 'Escriba el nombre del rol (máximo 50 caracteres).']);
        }
        if (DB::table('tipos_usuarios')->whereRaw('lower(descripcion) = ?', [mb_strtolower($nombre)])->exists()) {
            return back()->with(['fail' => 'Ya existe un rol con ese nombre.']);
        }
        $copiarDe = (int) $request->input('copiar_de', 0);
        if (!Permisos::hayTabla()) {
            return back()->with(['fail' => 'Falta crear la tabla de permisos en la base (script de instalación de Roles).']);
        }
        if ($copiarDe === Permisos::TIPO_ADMINISTRADOR || ($copiarDe > 0 && !DB::table('tipos_usuarios')->where('id', $copiarDe)->exists())) {
            return back()->with(['fail' => 'Solo se pueden copiar los permisos de un rol que no sea Administrador.']);
        }

        $id = DB::transaction(function () use ($nombre, $copiarDe) {
            // Los roles nuevos entran a la plataforma como el Operador (vista "operator").
            $id = DB::table('tipos_usuarios')->insertGetId([
                'descripcion' => $nombre, 'view' => 'operator', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($copiarDe > 0) {
                $opciones = DB::table('opciones_tipos_usuarios')->where('id_tipo_usuario', $copiarDe)->get();
                $soloAdmin = DB::table('opciones')->whereIn('url', Permisos::SOLO_ADMINISTRADOR)->pluck('id')->map(function ($v) { return (string) $v; })->all();
                foreach ($opciones as $o) {
                    if (in_array((string) $o->id_opcion, $soloAdmin, true)) {
                        continue;
                    }
                    DB::table('opciones_tipos_usuarios')->insert([
                        'id_opcion' => $o->id_opcion, 'id_tipo_usuario' => $id, 'jerarquia' => $o->jerarquia,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                if (Permisos::hayTabla()) {
                    foreach (array_keys(Permisos::ACCIONES) as $clave) {
                        if (Permisos::puede($clave, $copiarDe)) {
                            DB::table(Permisos::TABLA)->insert(['id_tipo_usuario' => $id, 'clave' => $clave, 'created_at' => now()]);
                        }
                    }
                }
            }
            return $id;
        });

        return redirect($this->volver($request, $id))->with(['success' => 'Rol <b>' . e($nombre) . '</b> creado. Marque lo que puede hacer y guarde.']);
    }

    public function guardar(Request $request)
    {
        $idRol = (int) $request->input('id_rol');
        $rol = DB::table('tipos_usuarios')->where('id', $idRol)->first();
        if (!$rol) {
            return back()->with(['fail' => 'El rol no existe.']);
        }
        if ($idRol === Permisos::TIPO_ADMINISTRADOR) {
            return back()->with(['fail' => 'El rol Administrador siempre puede todo; no se modifica.']);
        }
        if (!Permisos::hayTabla()) {
            return back()->with(['fail' => 'Falta crear la tabla de permisos en la base (script de instalación de Roles).']);
        }
        $nombre = trim((string) $request->input('descripcion'));
        if ($nombre === '' || mb_strlen($nombre) > 50) {
            return back()->with(['fail' => 'Escriba el nombre del rol (máximo 50 caracteres).']);
        }
        if (DB::table('tipos_usuarios')->where('id', '<>', $idRol)->whereRaw('lower(descripcion) = ?', [mb_strtolower($nombre)])->exists()) {
            return back()->with(['fail' => 'Ya existe otro rol con ese nombre.']);
        }

        // Opciones del menú: solo hijas activas; el padre se agrega solo para que el menú las agrupe.
        $activas = DB::table('opciones')->where('estado', 'A')->get()->keyBy(function ($o) { return (string) $o->id; });
        $elegidas = [];
        foreach ((array) $request->input('opciones', []) as $idOpcion) {
            $o = $activas->get((string) (int) $idOpcion);
            if ($o && $o->opcion_padre !== null && !in_array($o->url, Permisos::SOLO_ADMINISTRADOR, true)) {
                $elegidas[(string) $o->id] = $o;
                $elegidas[(string) $o->opcion_padre] = $activas->get((string) $o->opcion_padre);
            }
        }
        $elegidas = array_filter($elegidas);
        $claves = array_values(array_intersect(array_keys(Permisos::ACCIONES), (array) $request->input('acciones', [])));

        DB::transaction(function () use ($idRol, $nombre, $elegidas, $claves) {
            DB::table('tipos_usuarios')->where('id', $idRol)->update(['descripcion' => $nombre, 'updated_at' => now()]);

            // Se conserva la jerarquía (orden en el menú) de las opciones que ya tenía; las nuevas usan la del Administrador.
            $antes = DB::table('opciones_tipos_usuarios')->where('id_tipo_usuario', $idRol)->pluck('jerarquia', 'id_opcion');
            $delAdmin = DB::table('opciones_tipos_usuarios')->where('id_tipo_usuario', Permisos::TIPO_ADMINISTRADOR)->pluck('jerarquia', 'id_opcion');
            $jerarquia = function ($idOpcion) use ($antes, $delAdmin) {
                foreach ([$antes, $delAdmin] as $mapa) {
                    foreach ($mapa as $k => $v) {
                        if ((string) $k === (string) $idOpcion) {
                            return (int) $v;
                        }
                    }
                }
                return 99;
            };
            $filas = [];
            foreach ($elegidas as $o) {
                $filas[] = ['id_opcion' => $o->id, 'id_tipo_usuario' => $idRol, 'jerarquia' => $jerarquia($o->id),
                            'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('opciones_tipos_usuarios')->where('id_tipo_usuario', $idRol)->delete();
            foreach ($filas as $f) {
                DB::table('opciones_tipos_usuarios')->insert($f);
            }

            DB::table(Permisos::TABLA)->where('id_tipo_usuario', $idRol)->delete();
            foreach ($claves as $clave) {
                DB::table(Permisos::TABLA)->insert(['id_tipo_usuario' => $idRol, 'clave' => $clave, 'created_at' => now()]);
            }
        });
        Permisos::olvidar();

        return redirect($this->volver($request, $idRol))->with(['success' => 'Permisos del rol <b>' . e($nombre) . '</b> guardados. Los usuarios de ese rol ven el menú nuevo al volver a entrar; las acciones aplican de inmediato.']);
    }

    public function eliminar(Request $request)
    {
        $idRol = (int) $request->input('id_rol');
        if (in_array($idRol, [Permisos::TIPO_ADMINISTRADOR, Permisos::TIPO_OPERADOR], true)) {
            return back()->with(['fail' => 'Los roles Administrador y Operador no se eliminan.']);
        }
        $rol = DB::table('tipos_usuarios')->where('id', $idRol)->first();
        if (!$rol) {
            return back()->with(['fail' => 'El rol no existe.']);
        }
        $usuarios = DB::table('usuarios')->where('id_tipo_usuario', $idRol)->count();
        if ($usuarios > 0) {
            return back()->with(['fail' => 'No se puede eliminar <b>' . e($rol->descripcion) . '</b>: tiene ' . $usuarios . ' usuario(s). Cámbieles el rol en Usuarios primero.']);
        }
        DB::transaction(function () use ($idRol) {
            DB::table('opciones_tipos_usuarios')->where('id_tipo_usuario', $idRol)->delete();
            if (Permisos::hayTabla()) {
                DB::table(Permisos::TABLA)->where('id_tipo_usuario', $idRol)->delete();
            }
            DB::table('tipos_usuarios')->where('id', $idRol)->delete();
        });
        return redirect($this->volver($request, null))->with(['success' => 'Rol <b>' . e($rol->descripcion) . '</b> eliminado.']);
    }

    private function volver(Request $request, $idRol)
    {
        $opcion = DB::table('opciones')->where('url', 'registro_roles')->value('id');
        return '/registro_roles/' . base64_encode((string) $opcion) . ($idRol ? '?rol=' . $idRol : '');
    }
}

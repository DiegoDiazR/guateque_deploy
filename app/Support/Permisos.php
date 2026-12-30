<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Roles con permisos (2026-12-07).
 *
 * Cada rol (tipos_usuarios) tiene dos cosas:
 *  - las opciones del menú que ve (opciones_tipos_usuarios, ya existía), y
 *  - las acciones que puede hacer dentro de la pantalla Predios (permisos_tipos_usuarios, tabla nueva).
 *
 * El Administrador (tipo 1) siempre puede todo. Si la tabla nueva aún no existe en la base, se conserva el
 * comportamiento de antes: el Operador (tipo 2) no puede ninguna de estas acciones y los demás tipos sí.
 */
class Permisos
{
    const TIPO_ADMINISTRADOR = 1;
    const TIPO_OPERADOR = 2;
    const TABLA = 'permisos_tipos_usuarios';

    /** Catálogo: clave => [título, explicación]. El orden es el de la pantalla Roles. */
    const ACCIONES = [
        'predios.crear'        => ['Crear predios', 'Pestaña Nuevo predio.'],
        'predios.editar'       => ['Editar predios', 'Botón Editar predio, datos básicos y datos de cálculo.'],
        'predios.propietarios' => ['Cambiar propietarios', 'Agregar, quitar y ordenar propietarios del predio.'],
        'predios.anular'       => ['Anular predios', 'Botón Anular predio.'],
        'predios.abonos'       => ['Abonos', 'Registrar y modificar abonos del predio.'],
        'predios.procesos'     => ['Procesos e históricos', 'Datos de procesos e históricos del predio.'],
        'predios.consultas'    => ['Consultas del predio', 'Datos de pagos, estado de cuenta y Otras operaciones (reportes).'],
        'igac.aplicar'         => ['Cargar y aplicar resoluciones', 'Subir el archivo del IGAC y aplicar o deshacer sus cambios en los predios.'],
    ];

    /** Grupos de la pantalla Roles: prefijo de la clave => título. */
    const GRUPOS = [
        'predios' => ['Acciones en la pantalla Predios', 'fa fa-puzzle-piece', 'Consultar el predio, generar la factura y el paz y salvo lo puede todo el que tenga la pantalla Predios.'],
        'igac'    => ['Resoluciones IGAC', 'fa fa-file-text', 'Ver lo cargado lo puede todo el que tenga la pantalla Resoluciones IGAC.'],
    ];

    /** Memoria por petición: id_tipo_usuario => [clave => true]. */
    private static $cache = [];
    private static $hayTabla = null;

    /** Pantallas que solo usa el Administrador: con las dos primeras cualquiera podría darse más permisos. */
    const SOLO_ADMINISTRADOR = ['registro_usuarios', 'registro_roles', 'coactivo_cancelados'];

    private static $tipoSesion = [];

    /**
     * Tipo del usuario en sesión, leído de la base en cada petición (no del que quedó al entrar): si el Administrador
     * le cambia el rol o lo desactiva, rige de inmediato. Usuario inactivo o inexistente = 0 (nada).
     */
    public static function tipoActual()
    {
        $request = request();
        if (!$request || !$request->hasSession() || !$request->session()->exists('userid')) {
            return 0;
        }
        // Memoria por petición (la llave lleva el objeto de la petición para no arrastrar el dato a la siguiente).
        $id = spl_object_id($request) . ':' . $request->session()->get('userid');
        if (!array_key_exists($id, self::$tipoSesion)) {
            if (count(self::$tipoSesion) > 50) {
                self::$tipoSesion = [];
            }
            $u = DB::table('usuarios')->where('id', $request->session()->get('userid'))->select('id_tipo_usuario', 'estado')->first();
            self::$tipoSesion[$id] = $u && trim((string) $u->estado) === 'A' ? (int) $u->id_tipo_usuario : 0;
        }
        return self::$tipoSesion[$id];
    }

    public static function hayTabla()
    {
        if (self::$hayTabla === null) {
            try {
                self::$hayTabla = Schema::hasTable(self::TABLA);
            } catch (\Throwable $e) {
                self::$hayTabla = false;
            }
        }
        return self::$hayTabla;
    }

    /** ¿El usuario en sesión (o el tipo dado) puede la acción? */
    public static function puede($clave, $tipo = null)
    {
        $tipo = $tipo === null ? self::tipoActual() : (int) $tipo;
        if ($tipo === self::TIPO_ADMINISTRADOR) {
            return true;
        }
        if ($tipo <= 0) {
            return false;
        }
        if (!self::hayTabla()) {
            return $tipo !== self::TIPO_OPERADOR;
        }
        return isset(self::delTipo($tipo)[$clave]);
    }

    /** Claves concedidas a un tipo (sin contar al Administrador, que tiene todas). */
    public static function delTipo($tipo)
    {
        $tipo = (int) $tipo;
        if (!isset(self::$cache[$tipo])) {
            $claves = [];
            if (self::hayTabla()) {
                foreach (DB::table(self::TABLA)->where('id_tipo_usuario', $tipo)->pluck('clave') as $c) {
                    $claves[trim($c)] = true;
                }
            }
            self::$cache[$tipo] = $claves;
        }
        return self::$cache[$tipo];
    }

    /** Mapa clave corta => 0/1 para la pantalla Predios (lo lee el JavaScript). */
    public static function mapaPredios()
    {
        $mapa = [];
        foreach (array_keys(self::ACCIONES) as $clave) {
            if (strpos($clave, 'predios.') === 0) {
                $mapa[substr($clave, strlen('predios.'))] = self::puede($clave) ? 1 : 0;
            }
        }
        return $mapa;
    }

    /** ¿El tipo tiene la opción del menú con esa url? Con esto se cierran las páginas que no están en su menú. */
    public static function tieneOpcion($url, $tipo = null)
    {
        $tipo = $tipo === null ? self::tipoActual() : (int) $tipo;
        if ($tipo === self::TIPO_ADMINISTRADOR) {
            return true;
        }
        if ($tipo <= 0 || $url === null || $url === '' || in_array($url, self::SOLO_ADMINISTRADOR, true)) {
            return false;
        }
        return DB::table('opciones')
            ->join('opciones_tipos_usuarios', 'opciones.id', '=', 'opciones_tipos_usuarios.id_opcion')
            ->where('opciones_tipos_usuarios.id_tipo_usuario', $tipo)
            ->where('opciones.url', $url)
            ->where('opciones.estado', 'A')
            ->exists();
    }

    public static function olvidar()
    {
        self::$cache = [];
        self::$hayTabla = null;
        self::$tipoSesion = [];
    }
}

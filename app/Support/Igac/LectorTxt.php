<?php

namespace App\Support\Igac;

/**
 * Lee las líneas del archivo plano de resoluciones del IGAC (2026-12-07).
 *
 * Cada línea trae un encabezado común (posiciones 1 a 69) y, según el tipo de registro (posición 63):
 *  1 = propietario y datos del predio, 2 = matrícula, zonas y construcciones, 3 = avalúos por vigencia (decretos).
 *
 * Las posiciones salen del anexo "Estructura Archivos Secuenciales de Catastro y Resoluciones" y se comprobaron
 * contra el archivo de Paipa de diciembre de 2026; en el registro 2 el archivo real difiere del anexo (ver abajo).
 * Las líneas deben llegar en UTF-8 (el IGAC las manda en Latin-1: se convierten antes de llamar a este lector).
 */
class LectorTxt
{
    /** Corta un campo por posición (1 = primera columna), como en el anexo. */
    private static function campo($linea, $desde, $hasta)
    {
        return trim(mb_substr($linea, $desde - 1, $hasta - $desde + 1, 'UTF-8'));
    }

    private static function entero($texto)
    {
        $texto = preg_replace('/[^0-9-]/', '', (string) $texto);
        return $texto === '' || $texto === '-' ? null : (int) $texto;
    }

    /** Número con coma decimal del IGAC ("0000000123,45") o entero. */
    private static function numero($texto)
    {
        $texto = trim((string) $texto);
        if ($texto === '') {
            return null;
        }
        $texto = str_replace(',', '.', preg_replace('/[^0-9,.-]/', '', $texto));
        return is_numeric($texto) ? (float) $texto : null;
    }

    /** DDMMAAAA -> AAAA-MM-DD (o null). */
    private static function fecha($texto)
    {
        if (!preg_match('/^(\d{2})(\d{2})(\d{4})$/', (string) $texto, $m)) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? "$m[3]-$m[2]-$m[1]" : null;
    }

    /** 0000006422026 (departamento 15, municipio 516) -> 15-516-000642-2026, como se llaman los PDF. */
    public static function numeroResolucion($departamento, $municipio, $crudo)
    {
        $crudo = preg_replace('/\D/', '', (string) $crudo);
        if (strlen($crudo) < 5) {
            return $crudo;
        }
        $anio = substr($crudo, -4);
        $numero = (int) substr($crudo, 0, -4);
        return sprintf('%s-%s-%06d-%s', $departamento, $municipio, $numero, $anio);
    }

    /**
     * Lee una línea. Devuelve ['tipo' => 1|2|3, ...campos] o null si la línea está vacía o no se entiende.
     * $numeroLinea es solo para poder ubicarla después en el archivo.
     */
    public static function leer($linea, $numeroLinea = 0)
    {
        $linea = rtrim((string) $linea, "\r\n");
        if (trim($linea) === '' || mb_strlen($linea, 'UTF-8') < 69) {
            return null;
        }
        $tipo = self::campo($linea, 63, 63);
        if (!in_array($tipo, ['1', '2', '3'], true)) {
            return null;
        }
        $departamento = self::campo($linea, 1, 2);
        $municipio = self::campo($linea, 3, 5);
        $r = [
            'tipo' => (int) $tipo,
            'linea' => (int) $numeroLinea,
            'departamento' => $departamento,
            'municipio' => $municipio,
            'resolucion' => self::numeroResolucion($departamento, $municipio, self::campo($linea, 6, 18)),
            'radicacion' => self::campo($linea, 19, 33),
            'tipo_tramite' => self::campo($linea, 34, 35),
            'clase_mutacion' => self::campo($linea, 36, 36),
            'numero_predial' => self::campo($linea, 37, 61),
            'cancela_inscribe' => strtoupper(self::campo($linea, 62, 62)),
            'orden' => self::entero(self::campo($linea, 64, 66)),
            'total' => self::entero(self::campo($linea, 67, 69)),
        ];

        if ($tipo === '1') {
            $r += [
                'nombre' => preg_replace('/\s+/', ' ', self::campo($linea, 70, 169)),
                'estado_civil' => self::campo($linea, 170, 170),
                'tipo_documento' => self::campo($linea, 171, 171),
                'documento' => ltrim(self::campo($linea, 172, 183), '0'),
                'direccion' => preg_replace('/\s+/', ' ', self::campo($linea, 184, 283)),
                'comuna' => self::campo($linea, 284, 284),
                'destino' => self::campo($linea, 285, 285),
                'area_terreno' => self::numero(self::campo($linea, 286, 300)),
                'area_construida' => self::numero(self::campo($linea, 301, 306)),
                'avaluo' => self::numero(self::campo($linea, 307, 321)),
                'vigencia' => self::fecha(self::campo($linea, 322, 329)),
                'predial_anterior' => self::campo($linea, 330, 344),
                'nupre' => self::campo($linea, 345, 357),
            ];
        } elseif ($tipo === '2') {
            // Diferencias con el anexo comprobadas en el archivo real: el código anterior va en 414-428 (no 396-410)
            // y no trae NUPRE.
            $construcciones = [];
            foreach ([229, 289, 349] as $inicio) {
                $bloque = [
                    'habitaciones' => self::entero(self::campo($linea, $inicio, $inicio + 3)),
                    'banos' => self::entero(self::campo($linea, $inicio + 4, $inicio + 7)),
                    'locales' => self::entero(self::campo($linea, $inicio + 8, $inicio + 11)),
                    'pisos' => self::entero(self::campo($linea, $inicio + 12, $inicio + 13)),
                    'tipificacion' => self::campo($linea, $inicio + 14, $inicio + 15),
                    'uso' => self::campo($linea, $inicio + 16, $inicio + 18),
                    'puntaje' => self::entero(self::campo($linea, $inicio + 19, $inicio + 20)),
                    'area' => self::numero(self::campo($linea, $inicio + 21, $inicio + 26)),
                ];
                if ($bloque['area'] || $bloque['uso'] !== '' || $bloque['puntaje']) {
                    $construcciones[] = $bloque;
                }
            }
            $r += [
                'matricula' => self::campo($linea, 70, 87),
                'zona_fisica1' => self::campo($linea, 121, 123),
                'zona_economica1' => self::campo($linea, 124, 126),
                'area1' => self::numero(self::campo($linea, 127, 141)),
                'zona_fisica2' => self::campo($linea, 175, 177),
                'zona_economica2' => self::campo($linea, 178, 180),
                'area2' => self::numero(self::campo($linea, 181, 195)),
                'construcciones' => $construcciones,
                'predial_anterior' => self::campo($linea, 414, 428),
            ];
        } else {
            $decretos = preg_replace('/\s+/', ' ', self::campo($linea, 70, 139));
            $avaluo = null;
            $vigencia = null;
            if (preg_match('/\$\s*([\d,]+(?:\.\d+)?)/', $decretos, $m)) {
                $avaluo = (float) str_replace(',', '', $m[1]);
            }
            if (preg_match('/VIGENCIA\s+FISCAL:?\s*(\d{2})\/(\d{2})\/(\d{4})/i', $decretos, $m)) {
                $vigencia = checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? "$m[3]-$m[2]-$m[1]" : null;
            }
            $r += [
                'decretos' => $decretos,
                'motivacion' => preg_replace('/\s+/', ' ', self::campo($linea, 140, 395)),
                'avaluo' => $avaluo,
                'vigencia' => $vigencia,
            ];
        }
        return $r;
    }

    /**
     * Convierte una línea del IGAC a UTF-8 si hace falta.
     *
     * El IGAC manda el archivo en Latin-1, pero puede llegar también en UTF-8 (por ejemplo, si alguien lo abrió y lo
     * guardó de nuevo). Si un archivo en UTF-8 se leyó como Latin-1, cada Ñ o tilde llega como dos letras ("Ã‘") y
     * todas las columnas siguientes de la línea se corren (cédula, dirección, áreas, avalúo). Eso se repara aquí.
     */
    public static function aUtf8($linea)
    {
        $linea = (string) $linea;
        if (!mb_check_encoding($linea, 'UTF-8')) {
            return mb_convert_encoding($linea, 'UTF-8', 'ISO-8859-1');
        }
        return self::repararDobleCodificacion($linea);
    }

    /** Caracteres de Windows-1252 (lo que usa el navegador al leer "ISO-8859-1") entre 0x80 y 0x9F. */
    const CP1252 = [
        0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84, 0x2026 => 0x85, 0x2020 => 0x86, 0x2021 => 0x87,
        0x02C6 => 0x88, 0x2030 => 0x89, 0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C, 0x017D => 0x8E, 0x2018 => 0x91,
        0x2019 => 0x92, 0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95, 0x2013 => 0x96, 0x2014 => 0x97, 0x02DC => 0x98,
        0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B, 0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
    ];

    /**
     * "IVAÃ‘EZ" -> "IVAÑEZ". Se devuelve cada letra a su byte (Latin-1 / Windows-1252) y, si lo que resulta es UTF-8
     * válido con letras especiales, era una línea leída dos veces. Una línea normal con Ñ no pasa esta prueba
     * (el byte de la Ñ sola no es UTF-8 válido), así que no se toca.
     */
    public static function repararDobleCodificacion($linea)
    {
        if (!preg_match('/[\x{00C2}-\x{00F4}]/u', $linea)) {
            return $linea;
        }
        $bytes = '';
        foreach (preg_split('//u', $linea, -1, PREG_SPLIT_NO_EMPTY) as $letra) {
            $cp = mb_ord($letra, 'UTF-8');
            if ($cp < 0x100) {
                $bytes .= chr($cp);
            } elseif (isset(self::CP1252[$cp])) {
                $bytes .= chr(self::CP1252[$cp]);
            } else {
                return $linea;
            }
        }
        if ($bytes === $linea || !mb_check_encoding($bytes, 'UTF-8') || !preg_match('/[\x80-\xFF]/', $bytes)) {
            return $linea;
        }
        return $bytes;
    }

    /** Fecha de la resolución tomada del PDF del IGAC (texto "(dd/mm/aaaa)Tj" dentro de un flujo comprimido). */
    public static function fechaDelPdf($contenido)
    {
        $datos = ['fecha' => null, 'asunto' => null];
        if (!preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', (string) $contenido, $flujos)) {
            return $datos;
        }
        foreach ($flujos[1] as $flujo) {
            $texto = @gzuncompress($flujo);
            if ($texto === false) {
                continue;
            }
            if ($datos['fecha'] === null && preg_match('/\((\d{2})\/(\d{2})\/(20\d{2})\)Tj/', $texto, $m)
                && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                $datos['fecha'] = "$m[3]-$m[2]-$m[1]";
            }
            if ($datos['asunto'] === null && preg_match('/\((POR MEDIO DE LA CUAL[^)]*)\)Tj/', $texto, $m)) {
                $datos['asunto'] = mb_substr(self::aUtf8($m[1]), 0, 200);
            }
            if ($datos['fecha'] !== null && $datos['asunto'] !== null) {
                break;
            }
        }
        return $datos;
    }
}

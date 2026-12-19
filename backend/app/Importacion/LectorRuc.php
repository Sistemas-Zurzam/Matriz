<?php

namespace App\Importacion;

use Carbon\Carbon;

/**
 * Lee el texto de una ficha o consulta RUC de SUNAT (PDF con texto) y propone valores para el formulario de empresa.
 * Solo devuelve lo que encuentra con certeza; lo demás queda vacío. No se conecta a ningún servicio externo.
 * El usuario siempre revisa y guarda: aquí nunca se registra nada.
 */
final class LectorRuc
{
    /** Etiquetas conocidas del documento; sirven para saber dónde termina el valor de la anterior. */
    private const ETIQUETAS = [
        'ruc' => 'N[uú]mero de RUC',
        'tipo' => 'Tipo(?: de)? Contribuyente',
        'comercial' => 'Nombre Comercial',
        'inscripcion' => 'Fecha de Inscripci[oó]n',
        'inicio' => 'Fecha de Inicio de Actividades',
        'estado' => 'Estado del Contribuyente',
        'condicion' => 'Condici[oó]n del Contribuyente',
        'domicilio' => 'Domicilio Fiscal',
        'actividad' => 'Actividad\(es\) Econ[oó]mica\(s\)',
        'otras' => '(?:Sistema (?:de )?Emisi[oó]n[^:]*|Actividad de Comercio Exterior|Sistema (?:de )?Contabilidad|Comprobantes de Pago[^:]*|Sistema de Emisi[oó]n Electr[oó]nica|Emisor electr[oó]nico desde|Comprobantes Electr[oó]nicos|Afiliado al PLE desde|Padrones|Fecha de Emisi[oó]n[^:]*|Profesi[oó]n u Oficio|Representante\(s\) Legal\(es\)|Cantidad de Trabajadores|Fecha de Baja|Dependencia|Ficha RUC)',
    ];

    public static function texto(string $rutaPdf): string
    {
        $pdf = (new \Smalot\PdfParser\Parser())->parseFile($rutaPdf);

        return $pdf->getText();
    }

    /** @return array{campos: array<string, string>, avisos: string[]} */
    public static function leer(string $texto): array
    {
        $t = preg_replace('/[ \t\x{00A0}]+/u', ' ', $texto);
        $t = preg_replace('/\R+/u', "\n", (string) $t);
        $campos = [];
        $avisos = [];

        // Las etiquetas pueden partirse en dos líneas en el PDF: los espacios admiten saltos de línea.
        $et = array_map(fn ($e) => str_replace(' ', '\s+', $e), self::ETIQUETAS);
        $todas = '(?:'.implode('|', $et).')';
        $valor = function (string $clave) use ($t, $todas, $et): ?string {
            if (! preg_match('/'.$et[$clave].'\s*:?\s*(.+?)(?=\s*'.$todas.'\s*:|\z)/isu', $t, $m)) {
                return null;
            }
            $v = trim(preg_replace('/\s+/u', ' ', $m[1]), " \t\n-:");

            return $v === '' ? null : $v;
        };

        if ($v = $valor('ruc')) {
            if (preg_match('/^(\d{11})\s*-\s*(.+)$/u', $v, $m)) {
                if (self::rucValido($m[1])) {
                    $campos['ruc'] = $m[1];
                } else {
                    $avisos[] = "El RUC {$m[1]} del documento no pasa la verificación; revíselo.";
                    $campos['ruc'] = $m[1];
                }
                $campos['razon_social'] = trim($m[2]);
            } elseif (preg_match('/^(\d{11})/', $v, $m)) {
                $campos['ruc'] = $m[1];
            }
        }
        if (($v = $valor('comercial')) && ! preg_match('/^[-–—]+$/u', $v)) {
            $campos['nombre_comercial'] = $v;
        }
        if ($v = $valor('estado')) {
            $e = self::sinTildes(mb_strtoupper($v));
            $campos['estado_ruc'] = match (true) {
                str_starts_with($e, 'ACTIVO') => 'Activo',
                str_contains($e, 'SUSPENSION') => 'Suspensión temporal',
                str_contains($e, 'BAJA') => 'Baja',
                default => null,
            };
            $campos['estado_ruc'] ?? $avisos[] = "Estado del contribuyente no reconocido: «{$v}».";
        }
        if ($v = $valor('condicion')) {
            $c = self::sinTildes(mb_strtoupper($v));
            $campos['condicion_tributaria'] = match (true) {
                str_starts_with($c, 'NO HABIDO') => 'No habido',
                str_starts_with($c, 'NO HALLADO') => 'No hallado',
                str_starts_with($c, 'HABIDO') => 'Habido',
                default => null,
            };
            $campos['condicion_tributaria'] ?? $avisos[] = "Condición del contribuyente no reconocida: «{$v}».";
        }
        foreach (['inicio', 'inscripcion'] as $k) {
            if (! isset($campos['fecha_constitucion']) && ($v = $valor($k)) && preg_match('/(\d{2})\/(\d{2})\/(\d{4})/', $v, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                $campos['fecha_constitucion'] = Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->format('Y-m-d');
            }
        }
        if ($v = $valor('domicilio')) {
            $campos['domicilio_fiscal'] = mb_substr($v, 0, 255);
        }
        if ($v = $valor('actividad')) {
            // «Principal - 4719 - VENTA AL POR MENOR…»: se toma la principal con su código CIIU.
            if (preg_match('/Principal\s*-\s*(\d{4})\s*-\s*(.+?)(?=\s*(?:Secundaria\s*\d*\s*-|\z))/isu', $v, $m)) {
                $campos['actividad'] = mb_substr(trim($m[2]).' (CIIU '.$m[1].')', 0, 255);
            } else {
                $campos['actividad'] = mb_substr($v, 0, 255);
            }
        }

        return ['campos' => $campos, 'avisos' => $avisos];
    }

    /** Dígito verificador del RUC (módulo 11). */
    public static function rucValido(string $ruc): bool
    {
        if (! preg_match('/^\d{11}$/', $ruc) || ! in_array(substr($ruc, 0, 2), ['10', '15', '16', '17', '20'], true)) {
            return false;
        }
        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        foreach ($pesos as $i => $p) {
            $suma += (int) $ruc[$i] * $p;
        }
        $d = 11 - ($suma % 11);

        return $d % 10 === 0 ? (int) $ruc[10] === ($d === 10 ? 0 : 1) : (int) $ruc[10] === $d % 10;
    }

    private static function sinTildes(string $s): string
    {
        return strtr($s, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    }
}

<?php

namespace App\Registros;

use App\Models\Rol;
use App\Models\User;

/**
 * Qué puede hacer un usuario: el perfil (rol) le da permisos por módulo y acción.
 *   ver · crear · editar · eliminar · aprobar (revisar, observar y aprobar) · validar (validar, cerrar y reabrir) · exportar
 * Gerencia es el perfil del sistema y puede todo. El alcance por empresa (Alcance) es aparte y se suma a esto.
 */
final class Permisos
{
    public const ACCIONES = [
        'ver' => 'Ver', 'crear' => 'Registrar', 'editar' => 'Editar', 'eliminar' => 'Eliminar',
        'aprobar' => 'Revisar y aprobar', 'validar' => 'Validar y reabrir', 'exportar' => 'Exportar a Excel',
    ];

    public const PERFIL_TOTAL = 'gerencia';

    /** Módulos sobre los que se asignan permisos: recursos con pantalla propia más los catálogos de apoyo. */
    public static function modulos(): array
    {
        $m = [];
        foreach (Recursos::recursos() as $nombre => $def) {
            if (isset($def['modulo'])) {
                continue;                       // socios, marcas y personas siguen los permisos de Empresas
            }
            $m[$nombre] = [
                'clave' => $nombre, 'titulo' => Recursos::TITULOS[$nombre],
                'acciones' => array_values(array_filter(array_keys(self::ACCIONES), fn ($a) => self::admite($nombre, $a))),
            ];
        }

        return $m;
    }

    /** «aprobar» y «validar» solo existen donde hay flujo de estados; las alertas se validan aparte (Gerencia cierra). */
    private static function admite(string $recurso, string $accion): bool
    {
        if (! in_array($accion, ['validar', 'aprobar'], true)) {
            return true;
        }

        return match ($recurso) {
            'alertas' => $accion === 'validar',
            'pagos-programados' => $accion === 'aprobar',
            default => ! Recursos::sinValidacion($recurso),
        };
    }

    private static function modulo(string $recurso): string
    {
        return Recursos::get($recurso)['modulo'] ?? $recurso;
    }

    /** @return array<string, string[]> módulo => acciones del perfil (se lee una vez por petición) */
    private static function delPerfil(string $clave): array
    {
        $req = request();
        $k = 'permisos.'.$clave;
        if (! $req->attributes->has($k)) {
            $req->attributes->set($k, Rol::with('permisos')->where('clave', $clave)->first()?->mapaPermisos() ?? []);
        }

        return $req->attributes->get($k);
    }

    public static function esTotal(?User $u): bool
    {
        return $u?->role === self::PERFIL_TOTAL;
    }

    public static function puede(?User $u, string $recurso, string $accion): bool
    {
        if (! $u) {
            return false;
        }

        return self::esTotal($u) || in_array($accion, self::delPerfil($u->role)[self::modulo($recurso)] ?? [], true);
    }

    /** ¿Puede registrar o editar? (adjuntar sustento después de crear, por ejemplo). */
    public static function puedeEscribir(?User $u, string $recurso): bool
    {
        return self::puede($u, $recurso, 'crear') || self::puede($u, $recurso, 'editar');
    }

    /** @return string[] acciones que el usuario tiene sobre un recurso */
    public static function acciones(User $u, string $recurso): array
    {
        return array_values(array_filter(array_keys(self::ACCIONES), fn ($a) => self::admite($recurso, $a) && self::puede($u, $recurso, $a)));
    }

    /** Recursos con pantalla propia que el usuario puede ver (para armar el menú). */
    public static function menu(User $u): array
    {
        return array_keys(array_filter(Recursos::recursos(), fn ($def, $n) => empty($def['oculto']) && self::puede($u, $n, 'ver'), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Deja los permisos de un perfil coherentes: solo módulos y acciones que existen, y quien puede
     * hacer algo en un módulo también puede verlo. Todo perfil necesita ver Empresas y los catálogos para llenar los formularios.
     *
     * @param  array<string, string[]>  $pedidos
     * @return array<string, string[]>
     */
    public static function normalizar(array $pedidos): array
    {
        $validos = self::modulos();
        $salida = [];
        foreach ($pedidos as $modulo => $acciones) {
            if (! isset($validos[$modulo])) {
                continue;
            }
            $a = array_values(array_intersect($validos[$modulo]['acciones'], array_map('strval', (array) $acciones)));
            if ($a) {
                $salida[$modulo] = in_array('ver', $a, true) ? $a : array_merge(['ver'], $a);
            }
        }
        if ($salida) {
            foreach (['empresas', 'catalogos'] as $base) {
                $salida[$base] = array_values(array_unique(array_merge(['ver'], $salida[$base] ?? [])));
            }
        }

        return $salida;
    }
}

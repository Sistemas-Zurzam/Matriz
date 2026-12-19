<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Perfil de usuario. Sus permisos son pares módulo + acción (ver, crear, editar, eliminar, validar, exportar). */
class Rol extends Model
{
    protected $table = 'roles';

    protected $guarded = ['id', 'clave', 'sistema'];

    protected $casts = ['sistema' => 'boolean'];

    public function permisos(): HasMany
    {
        return $this->hasMany(RolPermiso::class, 'rol_id');
    }

    /** @return array<string, string[]> módulo => acciones */
    public function mapaPermisos(): array
    {
        $m = [];
        foreach ($this->permisos as $p) {
            $m[$p->modulo][] = $p->accion;
        }

        return $m;
    }
}

<?php

namespace App\Registros;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Arma la consulta de una tabla: alcance por empresa, filtros (empresa, periodo, estado, corte, tipo) y búsqueda de texto libre. */
final class ConsultaRegistros
{
    public function construir(Request $r, array $def, string $recurso): Builder
    {
        $q = Alcance::aplicar($def['modelo']::query(), $recurso, $r->user())->with(['creador', 'validador'])->latest('id');

        foreach (['empresa_id', 'periodo', 'estado', 'fecha_corte', 'tipo'] as $f) {
            if ($r->filled($f) && array_key_exists($f, $def['reglas'] + ['estado' => 1])) {
                $q->where($f, $r->query($f));
            }
        }
        if ($r->filled('buscar')) {
            $this->buscar($q, $def, '%'.addcslashes(mb_substr((string) $r->query('buscar'), 0, 80), '%_\\').'%');
        }

        return $q;
    }

    private function buscar(Builder $q, array $def, string $t): void
    {
        $virtuales = $def['modelo']::$virtuales;   // campos que no son columna de la tabla
        $textos = array_keys(array_filter(
            $def['reglas'],
            fn ($reglas, $k) => ! in_array($k, $virtuales, true) && in_array(EsquemaFormulario::campo($k, $reglas)['tipo'], ['texto', 'largo', 'select'], true),
            ARRAY_FILTER_USE_BOTH,
        ));
        $q->where(function ($w) use ($textos, $t, $def, $virtuales) {
            foreach ($textos as $c) {
                $w->orWhere($c, 'like', $t);
            }
            if (in_array('marcas', $virtuales, true)) {
                $w->orWhereHas('marcasLista', fn ($m) => $m->where('nombre', 'like', $t));
            }
            if (in_array('socio', $virtuales, true)) {
                $w->orWhereHas('persona', fn ($x) => $x->where('nombre', 'like', $t))->orWhereHas('empresaSocia', fn ($x) => $x->where('razon_social', 'like', $t));
            }
            // Marca, área y centro de costo se buscan por su nombre, no por la clave.
            foreach (['marca_id' => 'marcas', 'area_id' => 'catalogos', 'centro_costo_id' => 'catalogos'] as $campo => $tabla) {
                if (array_key_exists($campo, $def['reglas'])) {
                    $w->orWhereIn($campo, fn ($s) => $s->select('id')->from($tabla)->where('nombre', 'like', $t));
                }
            }
            if (array_key_exists('empresa_id', $def['reglas'])) {
                $w->orWhereHas('empresa', fn ($e) => $e->where('razon_social', 'like', $t)->orWhere('ruc', 'like', $t));
            }
        });
    }
}

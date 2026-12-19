<?php

namespace App\Registros;

use App\Models\Auditoria;
use App\Models\Registro;
use App\Models\Socio;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Socios y accionistas que se registran junto con la ficha de la empresa. */
final class SociosEmpresa
{
    private const CAMPOS = ['socio', 'socio_empresa_id', 'tipo_persona', 'participacion_directa', 'cargo', 'aportes'];

    /**
     * Valida los socios enviados. null = no se enviaron (no se toca nada).
     * La participación directa no puede pasar de 100 %; si queda por debajo, la ficha se marca incompleta.
     */
    public function validar(Request $r, string $recurso, ?int $empresaId = null): ?array
    {
        if ($recurso !== 'empresas' || ! $r->has('socios')) {
            return null;
        }
        $reglas = Recursos::get('socios')['reglas'];
        $v = $r->validate([
            'socios' => ['present', 'array', 'max:40'],
            'socios.*.id' => ['nullable', 'integer'],
            'socios.*.socio' => $reglas['socio'],
            'socios.*.tipo_persona' => $reglas['tipo_persona'],
            'socios.*.participacion_directa' => $reglas['participacion_directa'],
            'socios.*.cargo' => $reglas['cargo'],
            'socios.*.aportes' => $reglas['aportes'],
            'socios.*.socio_empresa_id' => array_merge($reglas['socio_empresa_id'], $empresaId ? [Rule::notIn([$empresaId])] : []),
        ], ['socios.*.socio.required' => 'Cada socio o accionista necesita un nombre.', 'socios.*.socio_empresa_id.not_in' => 'Una empresa no puede ser socia de sí misma.']);

        $nombres = array_map(fn ($f) => ($f['socio_empresa_id'] ?? null) ? 'e'.$f['socio_empresa_id'] : 'p'.mb_strtolower(trim($f['socio'])), $v['socios']);
        if (count($nombres) !== count(array_unique($nombres))) {
            throw ValidationException::withMessages(['socios' => 'Hay un socio repetido en la lista: súmele la participación en una sola fila.']);
        }

        $bloqueados = $empresaId ? Socio::where('empresa_id', $empresaId)->where('estado', 'Validado')->get()->keyBy('id') : collect();
        $total = 0.0;
        foreach ($v['socios'] as $fila) {
            $total += (float) (isset($fila['id'], $bloqueados[$fila['id']]) ? $bloqueados[$fila['id']]->participacion_directa : ($fila['participacion_directa'] ?? 0));
        }
        if (round($total, 2) > 100) {
            throw ValidationException::withMessages(['socios' => 'La participación directa de los socios suma '.round($total, 2).' %. No puede pasar de 100 %.']);
        }

        return $v['socios'];
    }

    /** Deja los socios de la empresa tal como llegan. Los ya validados no se modifican ni se borran. */
    public function sincronizar(Registro $empresa, array $filas, int $userId, Adjuntos $adjuntos): void
    {
        $actuales = Socio::where('empresa_id', $empresa->id)->get()->keyBy('id');
        $conservar = [];
        foreach ($filas as $f) {
            $datos = array_intersect_key($f, array_flip(self::CAMPOS)) + array_fill_keys(self::CAMPOS, null);
            $s = isset($f['id']) ? $actuales->get((int) $f['id']) : null;
            if ($s) {
                $conservar[] = $s->id;
                if (! $s->esValidado()) {
                    $this->actualizar($s, $datos);
                }
            } else {
                $n = new Socio($datos + ['empresa_id' => $empresa->id]);
                $n->creado_por = $userId;
                $n->save();
                $conservar[] = $n->id;
                Auditoria::registrar('crear', 'socios', $n->id);
            }
        }
        foreach ($actuales as $s) {
            if (! in_array($s->id, $conservar, true) && ! $s->esValidado()) {
                $adjuntos->borrar($s);
                $s->delete();
                Auditoria::registrar('eliminar', 'socios', $s->id, $s->only(['socio', 'participacion_directa']));
            }
        }
    }

    private function actualizar(Socio $s, array $datos): void
    {
        $antes = $s->only(['socio', 'tipo_persona']);
        $s->fill($datos);
        $s->save();           // el nombre se resuelve contra `personas` al guardar, aunque no cambie ninguna columna a simple vista
        if ($s->wasChanged() || $antes !== $s->only(['socio', 'tipo_persona'])) {
            $cambios = collect($s->getChanges())->except(['persona_id', 'updated_at'])->map(fn ($n, $k) => ['antes' => $s->getOriginal($k), 'despues' => $n])->all();
            foreach (['socio', 'tipo_persona'] as $k) {
                if ($antes[$k] !== $s->{$k}) {
                    $cambios[$k] = ['antes' => $antes[$k], 'despues' => $s->{$k}];
                }
            }
            if ($cambios) {
                Auditoria::registrar('editar', 'socios', $s->id, $cambios);
            }
        }
    }
}

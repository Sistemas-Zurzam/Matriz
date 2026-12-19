<?php

namespace App\Registros\Reglas;

use App\Models\Marca;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** La marca elegida debe pertenecer a la razón social del registro (una marca solo la administra una empresa). */
final class MarcaDeLaEmpresa implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $empresa = $this->data['empresa_id'] ?? null;
        // Sin empresa en los datos (edición parcial) no hay con qué comparar; la existencia ya la valida `exists`.
        if ($value === null || $empresa === null || ! is_numeric($value)) {
            return;
        }
        if (! Marca::where('id', $value)->where('empresa_id', $empresa)->exists()) {
            $fail('La marca elegida no pertenece a esa empresa.');
        }
    }
}

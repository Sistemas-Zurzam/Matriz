<?php

namespace App\Registros\Reglas;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** RUC peruano de 11 dígitos con dígito verificador correcto (módulo 11 de SUNAT). */
final class RucValido implements ValidationRule
{
    public static function esValido(string $ruc): bool
    {
        if (! preg_match('/^\d{11}$/', $ruc)) {
            return false;
        }
        $pesos = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        foreach ($pesos as $i => $p) {
            $suma += (int) $ruc[$i] * $p;
        }
        $verificador = (11 - $suma % 11) % 10;

        return $verificador === (int) $ruc[10];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match('/^\d{11}$/', $value) && ! self::esValido($value)) {
            $fail('El RUC no es válido: el dígito verificador no coincide.');
        }
    }
}

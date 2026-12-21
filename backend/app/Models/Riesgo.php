<?php

namespace App\Models;

/** Un riesgo de una empresa. El nivel es probabilidad × impacto: 15 o más crítico, 9 a 14 alto, 5 a 8 medio, menos de 5 bajo. */
class Riesgo extends Registro
{
    public const CATEGORIAS = ['Financiero', 'Tributario', 'Laboral', 'Legal', 'Operativo', 'Tecnológico', 'Comercial'];

    public const ESTADOS_RIESGO = ['Abierto', 'En tratamiento', 'Mitigado', 'Aceptado'];

    protected $table = 'riesgos';

    protected $casts = ['fecha_limite' => 'date:Y-m-d'];

    protected $appends = ['tiene_archivo', 'nivel_riesgo'];

    public static function nivelDe(int $probabilidad, int $impacto): string
    {
        $n = $probabilidad * $impacto;

        return $n >= 15 ? 'Crítico' : ($n >= 9 ? 'Alto' : ($n >= 5 ? 'Medio' : 'Bajo'));
    }

    public function getNivelRiesgoAttribute(): ?string
    {
        return ($this->probabilidad_riesgo && $this->impacto_riesgo) ? self::nivelDe((int) $this->probabilidad_riesgo, (int) $this->impacto_riesgo) : null;
    }
}

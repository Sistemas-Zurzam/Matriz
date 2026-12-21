<?php

namespace App\Models;

/** Un expediente o contingencia legal de una empresa. La probabilidad y el impacto los evalúa el profesional. */
class ExpedienteLegal extends Registro
{
    public const TIPOS = ['Denuncia laboral', 'Reclamo de trabajador', 'Demanda', 'Fiscalización SUNAFIL', 'Fiscalización tributaria', 'Notificación', 'Carta notarial', 'Conciliación', 'Multa', 'Procedimiento administrativo', 'Contingencia contractual', 'Riesgo societario'];

    public const ESTADOS_EXPEDIENTE = ['Abierto', 'En trámite', 'En conciliación', 'Cerrado'];

    public const PROBABILIDADES = ['Remota', 'Posible', 'Probable', 'Por evaluar'];

    protected $table = 'expedientes_legales';

    protected $casts = ['fecha' => 'date:Y-m-d', 'plazo' => 'date:Y-m-d'];
}

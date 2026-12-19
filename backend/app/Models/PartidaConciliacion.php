<?php

namespace App\Models;

/** Partida conciliatoria: algo que el banco y los libros registran en fechas distintas. */
class PartidaConciliacion extends Registro
{
    protected $table = 'partidas_conciliacion';
    protected $casts = ['fecha' => 'date:Y-m-d', 'fecha_conciliada' => 'date:Y-m-d'];

    /** Efecto de cada tipo sobre (saldo del extracto − saldo en libros): +1 lo aumenta, −1 lo reduce. */
    public const TIPOS = [
        'Pago emitido aún no cobrado' => 1,
        'Abono del banco no registrado en libros' => 1,
        'Depósito en tránsito' => -1,
        'Cargo del banco no registrado en libros' => -1,
    ];

    public function getEfectoAttribute(): float
    {
        return self::TIPOS[$this->tipo] * (float) $this->importe;
    }
}

<?php

namespace App\Models;

/** Un proceso de una empresa: se levanta, se detectan deficiencias, se propone la mejora y se aprueba antes de implementarse. */
class Proceso extends Registro
{
    public const FRECUENCIAS = ['Diaria', 'Semanal', 'Quincenal', 'Mensual', 'Anual', 'Por evento'];

    protected $table = 'procesos';
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cotización externa equivalente de un servicio interno. Sin cotización el sistema no asume un precio de mercado. */
class CotizacionVinculada extends Model
{
    protected $table = 'cotizaciones_vinculadas';

    protected $guarded = ['id'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CierreContable extends Model
{
    protected $table = 'cierres_contables';

    protected $guarded = ['id'];

    protected $casts = ['cerrado' => 'boolean', 'cerrado_en' => 'datetime', 'reabierto_en' => 'datetime'];

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrado_por')->select(['id', 'name']);
    }

    public function reabiertoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reabierto_por')->select(['id', 'name']);
    }
}

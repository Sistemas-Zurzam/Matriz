<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Importacion extends Model
{
    protected $table = 'importaciones';
    protected $guarded = ['id'];
    protected $casts = ['resumen' => 'array', 'ids' => 'array', 'revertida_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

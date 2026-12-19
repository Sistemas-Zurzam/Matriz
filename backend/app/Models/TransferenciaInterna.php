<?php

namespace App\Models;

class TransferenciaInterna extends Registro
{
    protected $table = 'transferencias_internas';

    public function empresa(): never
    {
        throw new \LogicException('Use empresaOrigen / empresaDestino.');
    }

    public function empresaOrigen() { return $this->belongsTo(Empresa::class, 'empresa_origen_id'); }
    public function empresaDestino() { return $this->belongsTo(Empresa::class, 'empresa_destino_id'); }
}

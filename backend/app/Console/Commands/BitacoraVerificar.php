<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Comprueba que la bitácora no fue alterada. Termina con error si la cadena está rota. */
class BitacoraVerificar extends Command
{
    protected $signature = 'bitacora:verificar';

    protected $description = 'Verifica la cadena de hashes de la bitácora de auditoría.';

    public function handle(): int
    {
        $r = Auditoria::verificar();
        if ($r['integra']) {
            $this->info("Bitácora íntegra: {$r['revisadas']} entradas verificadas.");

            return self::SUCCESS;
        }
        Log::critical("Bitácora alterada en la entrada {$r['rota_en']}: {$r['motivo']}");
        $this->error("Bitácora ALTERADA en la entrada {$r['rota_en']}: {$r['motivo']}. Entradas correctas antes de ese punto: {$r['revisadas']}.");

        return self::FAILURE;
    }
}

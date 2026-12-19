<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Copia de seguridad de la base de datos (mysqldump comprimido) en storage/app/private/respaldos.
 * Conserva solo las últimas N copias. La contraseña se pasa por variable de entorno, no por la línea de comandos.
 */
class RespaldoCrear extends Command
{
    protected $signature = 'respaldo:crear {--conservar=14 : Copias que se guardan}';

    protected $description = 'Crea una copia comprimida de la base de datos y borra las más antiguas.';

    public function handle(): int
    {
        $c = config('database.connections.'.config('database.default'));
        if (($c['driver'] ?? '') !== 'mysql') {
            $this->error('Solo se respalda una base MySQL.');

            return self::FAILURE;
        }
        $dir = storage_path('app/private/respaldos');
        is_dir($dir) || mkdir($dir, 0700, true);
        $archivo = sprintf('%s/%s-%s.sql.gz', $dir, $c['database'], now()->format('Ymd-His'));
        $p = new Process(['bash', '-c', 'set -o pipefail; mysqldump --single-transaction --quick --routines --no-tablespaces -h "$H" -P "$P" -u "$U" "$D" | gzip -9 > "$F"'], null, ['H' => $c['host'], 'P' => $c['port'], 'U' => $c['username'], 'MYSQL_PWD' => $c['password'], 'D' => $c['database'], 'F' => $archivo]);
        $p->setTimeout(3600);
        $p->run();
        if (! $p->isSuccessful() || ! is_file($archivo) || filesize($archivo) < 200) {
            @unlink($archivo);
            $this->error('No se pudo crear la copia: '.trim($p->getErrorOutput()));

            return self::FAILURE;
        }
        chmod($archivo, 0600);
        $viejas = collect(glob($dir.'/'.$c['database'].'-*.sql.gz'))->sort()->slice(0, -max(1, (int) $this->option('conservar')));
        $viejas->each(fn ($f) => unlink($f));
        $this->info(sprintf('Copia creada: %s (%.1f MB). Copias conservadas: %d.', basename($archivo), filesize($archivo) / 1048576, count(glob($dir.'/'.$c['database'].'-*.sql.gz'))));

        return self::SUCCESS;
    }
}

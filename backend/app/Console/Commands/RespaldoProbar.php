<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Prueba de restauración: carga la última copia en una base temporal y compara el número de filas de cada tabla con la base real.
 * Una copia que no se ha probado no es una copia.
 */
class RespaldoProbar extends Command
{
    protected $signature = 'respaldo:probar {--archivo= : Copia a probar (por defecto la más reciente)}';

    protected $description = 'Restaura la última copia en una base temporal y verifica que los datos coinciden.';

    public function handle(): int
    {
        $c = config('database.connections.'.config('database.default'));
        $dir = storage_path('app/private/respaldos');
        $archivo = $this->option('archivo') ?: collect(glob($dir.'/'.$c['database'].'-*.sql.gz'))->sort()->last();
        if (! $archivo || ! is_file($archivo)) {
            $this->error('No hay copias para probar. Cree una con respaldo:crear.');

            return self::FAILURE;
        }
        $temporal = $c['database'].'_restauracion';
        $env = ['H' => $c['host'], 'P' => $c['port'], 'U' => $c['username'], 'MYSQL_PWD' => $c['password'], 'T' => $temporal, 'F' => $archivo];
        $paso = function (string $cmd) use ($env) {
            $p = Process::fromShellCommandline($cmd, null, $env);
            $p->setTimeout(3600);
            $p->run();

            return $p;
        };
        $paso('mysql -h "$H" -P "$P" -u "$U" -e "DROP DATABASE IF EXISTS \\`$T\\`; CREATE DATABASE \\`$T\\`"');
        $r = $paso('gunzip -c "$F" | mysql -h "$H" -P "$P" -u "$U" "$T"');
        if (! $r->isSuccessful()) {
            $this->error('La restauración falló: '.trim($r->getErrorOutput()));

            return self::FAILURE;
        }
        $malas = 0;
        $tablas = collect(DB::select('select table_name as t from information_schema.tables where table_schema = ?', [$c['database']]))->pluck('t');
        foreach ($tablas as $t) {
            $real = DB::table($t)->count();
            $rest = (int) trim($paso('mysql -N -h "$H" -P "$P" -u "$U" "$T" -e "SELECT COUNT(*) FROM \\`'.$t.'\\`"')->getOutput());
            if ($real !== $rest) {
                $malas++;
                $this->warn("$t: real $real, restaurada $rest");
            }
        }
        $paso('mysql -h "$H" -P "$P" -u "$U" -e "DROP DATABASE IF EXISTS \\`$T\\`"');
        $malas === 0 ? $this->info('Restauración verificada: '.count($tablas).' tablas con el mismo número de filas que la base real.') : $this->error("$malas tabla(s) no coinciden.");

        return $malas === 0 ? self::SUCCESS : self::FAILURE;
    }
}

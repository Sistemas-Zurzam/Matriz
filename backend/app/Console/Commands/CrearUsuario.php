<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CrearUsuario extends Command
{
    protected $signature = 'usuarios:crear {email} {nombre} {rol : clave del perfil, p. ej. gerencia|tesoreria|rrhh} {--password= : Si se omite, se pide por pantalla}';

    protected $description = 'Crea un usuario del sistema (no hay registro público)';

    public function handle(): int
    {
        $claves = \App\Models\Rol::pluck('clave')->all();
        if (! in_array($this->argument('rol'), $claves, true)) {
            $this->error('Perfil inválido. Use: '.implode(', ', $claves));

            return self::FAILURE;
        }
        $pass = $this->option('password') ?: $this->secret('Contraseña (mínimo 8 caracteres)');
        if (strlen((string) $pass) < 8) {
            $this->error('La contraseña debe tener al menos 8 caracteres.');

            return self::FAILURE;
        }
        User::updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->argument('nombre'), 'role' => $this->argument('rol'), 'password' => $pass,
        ]);
        $this->info('Usuario listo: '.$this->argument('email').' ('.$this->argument('rol').')');

        return self::SUCCESS;
    }
}

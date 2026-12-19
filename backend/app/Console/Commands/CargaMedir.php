<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Prueba de carga: genera datos sintéticos (marcados «DATOS DE CARGA») y mide los tiempos de las consultas principales.
 * Es para una base de pruebas; nunca debe correr contra la base real.
 */
class CargaMedir extends Command
{
    protected $signature = 'carga:medir {--generar : Crea datos sintéticos} {--filas=500000 : Total aproximado de filas} {--medir : Mide tiempos} {--repeticiones=20} {--borrar : Elimina los datos sintéticos} {--confirmar : Confirma que la base actual es de pruebas}';

    protected $description = 'Prueba de carga con datos sintéticos: genera, mide p50/p95 de listados y panel, y borra. Solo en bases de pruebas.';

    private const MARCA = 'DATOS DE CARGA';

    public function handle(): int
    {
        if (app()->environment('production') || ! $this->option('confirmar')) {
            $this->error('Use --confirmar solo en una base de PRUEBAS (actual: '.DB::connection()->getDatabaseName().'). No corre en producción.');

            return self::FAILURE;
        }
        $this->option('borrar') && $this->borrar();
        $this->option('generar') && $this->generar((int) $this->option('filas'));
        $this->option('medir') && $this->medir((int) $this->option('repeticiones'));

        return self::SUCCESS;
    }

    private function borrar(): void
    {
        $ids = Empresa::where('ruc', 'like', '2099%')->pluck('id');
        foreach (['movimientos_bancarios', 'flujos', 'cobros_pagos', 'dotacion', 'bancos', 'saldos_diarios', 'cuentas'] as $t) {
            DB::table($t)->whereIn('empresa_id', $ids)->delete();
        }
        Empresa::whereIn('id', $ids)->delete();
        DB::table('catalogos')->where('observaciones', self::MARCA)->delete();
        User::where('email', 'carga@prueba.local')->delete();
        $this->info('Datos de carga eliminados.');
    }

    private function generar(int $total): void
    {
        $t0 = microtime(true);
        $emp = [];
        for ($i = 1; $i <= 8; $i++) {
            $emp[] = Empresa::forceCreate(['ruc' => '2099'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'razon_social' => "EMPRESA CARGA $i"])->id;
        }
        $cuentas = [];
        foreach ($emp as $e) {
            for ($k = 1; $k <= 3; $k++) {
                $cuentas[] = [$e, DB::table('cuentas')->insertGetId(['empresa_id' => $e, 'nombre' => "BCP $k", 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true, 'created_at' => now(), 'updated_at' => now()])];
            }
        }
        $areas = [];
        for ($a = 1; $a <= 12; $a++) {
            $areas[] = DB::table('catalogos')->insertGetId(['tipo' => 'area', 'nombre' => "Area carga $a", 'estado' => 'Registrado', 'observaciones' => self::MARCA, 'created_at' => now(), 'updated_at' => now()]);
        }
        $comun = ['estado' => 'Registrado', 'observaciones' => self::MARCA, 'created_at' => now(), 'updated_at' => now()];
        $cats = ['Ventas', 'Servicios', 'Planilla', 'Alquileres', 'Impuestos', 'Logística', 'Marketing', 'Otros egresos'];
        $reparto = ['movimientos_bancarios' => 0.50, 'flujos' => 0.20, 'cobros_pagos' => 0.12, 'dotacion' => 0.08, 'saldos_diarios' => 0.06, 'bancos' => 0.04];
        $periodo = fn () => (2024 + random_int(0, 3)).'-'.str_pad((string) random_int(1, 12), 2, '0', STR_PAD_LEFT);
        $dia = fn () => (2024 + random_int(0, 3)).'-'.str_pad((string) random_int(1, 12), 2, '0', STR_PAD_LEFT).'-'.str_pad((string) random_int(1, 28), 2, '0', STR_PAD_LEFT);

        foreach ($reparto as $tabla => $pct) {
            $n = (int) ($total * $pct);
            $lote = [];
            for ($i = 0; $i < $n; $i++) {
                [$e, $c] = $cuentas[array_rand($cuentas)];
                $lote[] = $comun + match ($tabla) {
                    'movimientos_bancarios' => ['empresa_id' => $e, 'cuenta_id' => $c, 'fecha' => $dia(), 'nro_documento' => (string) random_int(100000, 999999), 'concepto' => 'MOVIMIENTO '.random_int(1, 9999),
                        'importe' => random_int(-500000, 700000) / 100, 'categoria' => random_int(0, 4) ? $cats[array_rand($cats)] : null, 'beneficiario' => random_int(0, 2) ? 'Proveedor '.random_int(1, 400) : null],
                    'flujos' => ['empresa_id' => $e, 'periodo' => $periodo(), 'entrada_salida' => random_int(0, 1) ? 'Entrada' : 'Salida', 'categoria' => $cats[array_rand($cats)], 'detalle' => 'Detalle '.random_int(1, 999), 'vinculada' => false, 'importe' => random_int(10000, 9000000) / 100],
                    'cobros_pagos' => ['empresa_id' => $e, 'tipo' => random_int(0, 1) ? 'Cobrar' : 'Pagar', 'contraparte' => 'Contraparte '.random_int(1, 600), 'vinculada' => false, 'documento' => "F$i-".random_int(1, 999999),
                        'fecha_vencimiento' => $dia(), 'fecha_corte' => $dia(), 'saldo' => random_int(10000, 5000000) / 100],
                    'dotacion' => ['empresa_id' => $e, 'periodo' => $periodo(), 'area_id' => $areas[array_rand($areas)], 'modalidad' => 'Planilla', 'personas' => random_int(1, 60), 'remuneracion' => random_int(100000, 9000000) / 100],
                    'saldos_diarios' => ['empresa_id' => $e, 'cuenta_id' => $c, 'fecha' => $dia(), 'saldo_cierre' => random_int(0, 9000000) / 100],
                    'bancos' => ['empresa_id' => $e, 'fecha_corte' => $dia(), 'banco' => 'BCP', 'ultimos4' => (string) random_int(1000, 9999), 'moneda' => 'PEN', 'saldo_extracto' => random_int(0, 9000000) / 100, 'saldo_libros' => random_int(0, 9000000) / 100],
                };
                if (count($lote) >= 2000) {
                    $this->insertar($tabla, $lote);
                    $lote = [];
                }
            }
            $lote && $this->insertar($tabla, $lote);
            $this->line(sprintf('  %-24s %s filas', $tabla, number_format($n)));
        }
        $this->info(sprintf('Generado en %.1f s.', microtime(true) - $t0));
    }

    private function insertar(string $tabla, array $lote): void
    {
        // saldos_diarios tiene clave única (cuenta, fecha): se ignoran los repetidos al azar
        DB::table($tabla)->insertOrIgnore($lote);
    }

    private function medir(int $n): void
    {
        $u = User::firstOrCreate(['email' => 'carga@prueba.local'], ['name' => 'Carga', 'password' => bcrypt(bin2hex(random_bytes(8)))]);
        $u->forceFill(['role' => 'gerencia', 'activo' => true, 'debe_cambiar_password' => false])->save();
        $token = auth('api')->login($u);
        $e = Empresa::where('ruc', 'like', '2099%')->value('id');
        $cuenta = DB::table('cuentas')->where('empresa_id', $e)->value('id');
        $rutas = [
            'Listado de flujos (filtro empresa+periodo)' => ['/api/flujos?por_pagina=50&empresa_id='.$e.'&periodo=2026-05', 0.5],
            'Listado de movimientos bancarios (pág. 1)' => ['/api/movimientos-bancarios?por_pagina=50', 0.5],
            'Listado de cobros y pagos por empresa' => ['/api/cobros-pagos?por_pagina=50&empresa_id='.$e, 0.5],
            'Listado de dotación por periodo' => ['/api/dotacion?por_pagina=50&periodo=2026-05', 0.5],
            'Panel de inicio' => ['/api/panel', 2.0],
            'Resumen de Tesorería' => ['/api/tesoreria/resumen', 2.0],
            'Flujo de caja diario (mes)' => ['/api/flujo-caja?cuenta_id='.$cuenta.'&periodo=2026-05', 2.0],
            'Pagos observados' => ['/api/pagos-observados', 2.0],
            'Antigüedad de cuentas' => ['/api/tesoreria/antiguedad', 2.0],
            'Calendario de vencimientos' => ['/api/tesoreria/calendario?periodo=2026-05', 2.0],
        ];
        $kernel = app(Kernel::class);
        $this->line(sprintf("\n%-46s %8s %8s %8s  %s", 'Consulta', 'p50 ms', 'p95 ms', 'máx ms', 'Meta p95'));
        foreach ($rutas as $nombre => [$ruta, $meta]) {
            $t = [];
            $estado = 0;
            for ($i = 0; $i < $n; $i++) {
                $req = Request::create($ruta, 'GET', [], [], [], ['HTTP_AUTHORIZATION' => "Bearer $token", 'HTTP_ACCEPT' => 'application/json']);
                $ini = hrtime(true);
                $res = $kernel->handle($req);
                $t[] = (hrtime(true) - $ini) / 1e6;
                $estado = $res->getStatusCode();
                app('auth')->forgetGuards();
            }
            sort($t);
            $p95 = $t[(int) floor(0.95 * (count($t) - 1))];
            $this->line(sprintf('%-46s %8.0f %8.0f %8.0f  %s %s', $nombre, $t[(int) floor(0.5 * (count($t) - 1))], $p95, max($t), $p95 <= $meta * 1000 ? 'OK  ' : 'LENTO', $estado === 200 ? '' : "(HTTP $estado)"));
        }
    }
}

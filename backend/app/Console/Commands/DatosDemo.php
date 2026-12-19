<?php

namespace App\Console\Commands;

use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\Cuenta;
use App\Models\Deuda;
use App\Models\SaldoDiario;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\Flujo;
use App\Models\ItemCatalogo;
use App\Models\Marca;
use App\Models\Socio;
use App\Models\RhObligacion;
use App\Models\TransferenciaInterna;
use App\Registros\Recursos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DatosDemo extends Command
{
    protected $signature = 'datos:demo {--borrar : Elimina los datos de ejemplo}';

    protected $description = 'Carga (o elimina) datos de EJEMPLO para probar pantallas. Todo queda marcado como [DEMO]; no son cifras reales.';

    private const MARCA = 'DATOS DE EJEMPLO';

    public function handle(): int
    {
        return $this->option('borrar') ? $this->borrar() : $this->crear();
    }

    private function borrar(): int
    {
        DB::transaction(function () {
            foreach (array_reverse(array_keys(Recursos::recursos())) as $r) {
                Recursos::get($r)['modelo']::where('observaciones', self::MARCA)->delete();
            }
        });
        $this->info('Datos de ejemplo eliminados.');

        return self::SUCCESS;
    }

    private function crear(): int
    {
        if (Empresa::where('observaciones', self::MARCA)->exists()) {
            $this->warn('Los datos de ejemplo ya existen. Use --borrar para quitarlos.');

            return self::FAILURE;
        }
        $m = ['observaciones' => self::MARCA, 'sustento' => 'demo'];
        DB::transaction(function () use ($m) {
            $e = [];
            foreach ([['20000000011', 'Empresa Demo A [DEMO]'], ['20000000022', 'Empresa Demo B [DEMO]'], ['20000000033', 'Empresa Demo C [DEMO]']] as $i => [$ruc, $rs]) {
                $e[$i] = Empresa::forceCreate($m + ['ruc' => $ruc, 'razon_social' => $rs, 'estado_ruc' => 'Activo', 'regimen_laboral' => 'General', 'clientes' => 'Ambos']);
            }
            // Socios ficticios; la empresa C queda con participación incompleta (60 %) para mostrar el aviso.
            foreach ([[0, 'Socio A (ficticio)', 70], [0, 'Socio B (ficticio)', 30], [1, 'Socio A (ficticio)', 100], [2, 'Socio C (ficticio)', 60]] as [$k, $nom, $pct]) {
                Socio::forceCreate($m + ['empresa_id' => $e[$k]->id, 'socio' => $nom, 'tipo_persona' => 'Natural', 'participacion_directa' => $pct, 'fecha_vigencia' => '2025-01-01', 'aportes' => $pct * 500]);
            }
            foreach ([[0, 'Marca Uno [DEMO]'], [0, 'Marca Dos [DEMO]'], [1, 'Marca Tres [DEMO]']] as [$k, $nom]) {
                Marca::forceCreate($m + ['empresa_id' => $e[$k]->id, 'nombre' => $nom]);
            }
            $items = [];
            foreach ([['departamento', 'Comercial'], ['departamento', 'Operaciones'], ['centro_costo', 'Ventas'], ['centro_costo', 'Administración']] as [$tipo, $nom]) {
                $items[$nom] = ItemCatalogo::forceCreate($m + ['tipo' => $tipo, 'nombre' => $nom.' [DEMO]']);
            }
            foreach ($e as $i => $emp) {
                Banco::forceCreate($m + ['empresa_id' => $emp->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BCP', 'ultimos4' => '1234', 'moneda' => 'PEN', 'saldo_extracto' => 80000 + $i * 15000, 'saldo_libros' => 79000 + $i * 15000, 'fondos_restringidos' => 5000]);
                foreach ([['BCP ····1234', 'BCP', 'PEN', 'Banco', 1], ['Caja chica', null, 'PEN', 'Efectivo', 0.05], ['Ligo', 'Ligo', 'PEN', 'Pasarela', 0.1], ['BBVA ····9876 (USD)', 'BBVA', 'USD', 'Banco', 0.02]] as [$nom, $ent, $mon, $tipo, $f]) {
                    $cta = Cuenta::forceCreate($m + ['empresa_id' => $emp->id, 'nombre' => $nom, 'entidad' => $ent, 'moneda' => $mon, 'tipo_saldo' => $tipo, 'activa' => true]);
                    foreach (range(0, 4) as $dia) {
                        if ($tipo === 'Pasarela' && $dia === 4) {
                            continue;       // el último día queda una cuenta sin saldo, para ver la alerta
                        }
                        SaldoDiario::forceCreate($m + ['empresa_id' => $emp->id, 'cuenta_id' => $cta->id, 'fecha' => date('Y-m-d', strtotime('2026-12-12 +'.$dia.' day')), 'saldo_cierre' => round((80000 + $i * 15000) * $f + $dia * 1350 * $f - ($dia % 2) * 600 * $f, 2)]);
                    }
                }
                Deuda::forceCreate($m + ['empresa_id' => $emp->id, 'acreedor' => 'Banco Demo', 'tipo' => 'Préstamo', 'fecha_corte' => '2026-12-16', 'capital_pendiente' => 120000 - $i * 20000, 'cuota' => 6000, 'tasa' => 18.5, 'estado_deuda' => 'Al día']);
                CobroPago::forceCreate($m + ['empresa_id' => $emp->id, 'tipo' => 'Cobrar', 'contraparte' => 'Cliente Demo', 'documento' => 'F001-'.($i + 1), 'fecha_vencimiento' => '2026-12-01', 'fecha_corte' => '2026-12-16', 'saldo' => 12000, 'estado_pago' => 'Pendiente']);
                foreach (['2026-10', '2026-11', '2026-12'] as $k => $per) {
                    Flujo::forceCreate($m + ['empresa_id' => $emp->id, 'periodo' => $per, 'tipo_corte' => 'Real parcial', 'entrada_salida' => 'Entrada', 'categoria' => 'Ventas', 'importe' => 150000 + $k * 8000 + $i * 20000]);
                    Dotacion::forceCreate($m + ['empresa_id' => $emp->id, 'periodo' => $per, 'tipo_corte' => 'Real parcial', 'area_id' => $items['Operaciones']->id, 'modalidad' => 'Planilla', 'personas' => 8 + $i, 'remuneracion' => 24000 + $i * 3000, 'aportes' => 2200, 'provision' => 4000, 'otros' => 800]);
                }
                RhObligacion::forceCreate($m + ['empresa_id' => $emp->id, 'fecha_corte' => '2026-12-16', 'categoria' => 'CTS', 'caso' => 'CTS noviembre', 'monto' => 18000, 'base_importe' => 'Estimado', 'vencimiento' => '2026-12-15', 'prioridad' => 'Alta', 'estado_caso' => 'Pendiente']);
            }
            TransferenciaInterna::forceCreate($m + ['referencia' => 'DEMO-0001', 'fecha' => '2026-12-10', 'empresa_origen_id' => $e[0]->id, 'empresa_destino_id' => $e[1]->id, 'tipo' => 'Préstamo', 'concepto' => 'Ejemplo', 'importe' => 25000, 'saldo_pendiente' => 25000]);
        });
        $this->info('Datos de ejemplo cargados (3 empresas con RUC ficticio 2000000xxxx). Quítelos con: php artisan datos:demo --borrar');

        return self::SUCCESS;
    }
}

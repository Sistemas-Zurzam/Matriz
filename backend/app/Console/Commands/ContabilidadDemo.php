<?php

namespace App\Console\Commands;

use App\Models\ContabBalance;
use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\Flujo;
use App\Models\Marca;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Datos de EJEMPLO para probar los estados financieros con las siete empresas del prototipo (php artisan db:seed --class=EmpresasSeeder).
 * Todo queda marcado y se elimina con --borrar. No son cifras reales.
 */
class ContabilidadDemo extends Command
{
    protected $signature = 'contabilidad:demo {--borrar : Elimina los datos contables de ejemplo}';

    protected $description = 'Carga (o elimina) resultados y balances de EJEMPLO de enero a noviembre de 2026. No son cifras reales.';

    private const MARCA = 'DATOS DE EJEMPLO CONTABLES';

    public function handle(): int
    {
        if ($this->option('borrar')) {
            ContabResultado::where('observaciones', self::MARCA)->delete();
            ContabBalance::where('observaciones', self::MARCA)->delete();
            Flujo::where('observaciones', self::MARCA)->delete();
            $this->info('Datos contables de ejemplo eliminados.');

            return self::SUCCESS;
        }
        if (ContabResultado::where('observaciones', self::MARCA)->exists()) {
            $this->warn('Los datos contables de ejemplo ya existen. Use --borrar para quitarlos.');

            return self::FAILURE;
        }
        $e = Empresa::whereIn('ruc', ['20900000101', '20900000202', '20900000303', '20900000404'])->get()->keyBy('ruc');
        if ($e->count() < 4) {
            $this->error('Faltan las empresas del prototipo. Ejecute antes: php artisan db:seed --class=EmpresasSeeder');

            return self::FAILURE;
        }
        DB::transaction(function () use ($e) {
            $this->resultados($e['20900000101'], $e['20900000202'], $e['20900000303'], $e['20900000404']);
            $this->balances($e);
            $this->flujos($e);
        });
        $this->info('Listo: resultados de enero a noviembre de 2026 y balances al 31/12/2025 y 30/11/2026. Octubre queda con un descuadre de S/ 1,250 entre vinculadas a propósito.');

        return self::SUCCESS;
    }

    private function resultados(Empresa $livex, Empresa $texajo, Empresa $zazu, Empresa $agento): void
    {
        $marcas = Marca::where('empresa_id', $livex->id)->orderBy('id')->pluck('id')->all();
        foreach (range(1, 11) as $mes) {
            $p = sprintf('2026-%02d', $mes);
            $k = 0.55 + 0.045 * $mes + ($mes % 3) * 0.03;                       // crecimiento con algo de estacionalidad
            $texVinc = round(300000 * $k, 2);
            $zazVinc = round(70000 * $k, 2);
            $agVinc = round(20000 * $k, 2);
            // Octubre: AGENTO registra S/ 1,250 menos de lo que LIVEX registra como gasto (descuadre de ejemplo).
            $agLivex = $mes === 10 ? $agVinc + 1250 : $agVinc;
            $validado = fn (Empresa $x) => ($mes < 11 || in_array($x->ruc, ['20900000101', '20900000303'], true)) ? 'Validado' : 'Registrado';

            // LIVEX: vende al público por dos marcas y compra producción, logística y RR. HH. a las empresas del grupo.
            $ventas = 640000 * $k;
            $lineas = [
                ['7011', 'Ventas de mercaderías', 'Ingreso', 'No aplica', false, $ventas * 0.7, $marcas[0] ?? null],
                ['7011', 'Ventas de mercaderías', 'Ingreso', 'No aplica', false, $ventas * 0.3, $marcas[1] ?? $marcas[0] ?? null],
                ['6011', 'Compra de producción a TEXAJO', 'Costo directo', 'Variable', true, $texVinc, null],
                ['6012', 'Costo de mercaderías vendidas (terceros)', 'Costo directo', 'Variable', false, 88000 * $k, null],
                ['6371', 'Publicidad digital', 'Gasto operativo', 'Variable', false, 52000 * $k, null],
                ['6311', 'Servicio logístico ZAZU', 'Gasto operativo', 'Variable', true, $zazVinc, null],
                ['6321', 'Servicio de RR. HH. AGENTO', 'Gasto operativo', 'Fijo', true, $agLivex, null],
                ['6291', 'Comisiones comerciales', 'Gasto operativo', 'Variable', false, 26000 * $k, null],
                ['6211', 'Remuneraciones y honorarios', 'Gasto operativo', 'Fijo', false, 118000, null],
                ['6761', 'Intereses de préstamos', 'Gasto financiero', 'Fijo', false, 14288, null],
            ];
            $this->lineas($livex, $p, $lineas, $validado($livex), 0.295);

            $this->lineas($texajo, $p, [
                ['7011', 'Ventas de producción a LIVEX', 'Ingreso', 'No aplica', true, $texVinc, null],
                ['7012', 'Ventas de producción a terceros', 'Ingreso', 'No aplica', false, 138000 * $k, null],
                ['6011', 'Insumos y confección', 'Costo directo', 'Variable', false, 205000 * $k, null],
                ['6211', 'Remuneraciones de planta', 'Gasto operativo', 'Fijo', false, 28000, null],
                ['6361', 'Servicios y mantenimiento', 'Gasto operativo', 'Variable', false, 14000 * $k, null],
                ['6761', 'Intereses de préstamos', 'Gasto financiero', 'Fijo', false, 9000, null],
            ], $validado($texajo), 0.295);

            $this->lineas($zazu, $p, [
                ['7041', 'Servicio logístico a LIVEX', 'Ingreso', 'No aplica', true, $zazVinc, null],
                ['7042', 'Servicio logístico a terceros', 'Ingreso', 'No aplica', false, 24000 * $k, null],
                ['6211', 'Remuneraciones y honorarios', 'Gasto operativo', 'Fijo', false, 30000, null],
                ['6361', 'Alquileres y servicios', 'Gasto operativo', 'Fijo', false, 20000 * $k, null],
                ['6761', 'Intereses de préstamos', 'Gasto financiero', 'Fijo', false, 1500, null],
            ], $validado($zazu), 0.10);

            $this->lineas($agento, $p, [
                ['7041', 'Servicio de RR. HH. a LIVEX', 'Ingreso', 'No aplica', true, $agVinc, null],
                ['7042', 'Servicio de RR. HH. a terceros', 'Ingreso', 'No aplica', false, 6000 * $k, null],
                ['6211', 'Remuneraciones', 'Gasto operativo', 'Fijo', false, 26000, null],
                ['6361', 'Servicios y alquileres', 'Gasto operativo', 'Fijo', false, 7000, null],
            ], $validado($agento), 0.0);
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: bool, 5: float, 6: int|null}>  $lineas
     */
    private function lineas(Empresa $e, string $periodo, array $lineas, string $estado, float $tasaRenta): void
    {
        $utilidad = 0.0;
        foreach ($lineas as $l) {
            $utilidad += $l[2] === 'Ingreso' ? $l[5] : -$l[5];
        }
        if ($tasaRenta > 0 && $utilidad > 0) {
            $lineas[] = ['8811', 'Impuesto a la renta', 'Impuesto a la renta', 'No aplica', false, $utilidad * $tasaRenta, null];
        }
        foreach ($lineas as [$cuenta, $concepto, $clasif, $fv, $vinc, $importe, $marca]) {
            (new ContabResultado)->forceFill([
                'empresa_id' => $e->id, 'periodo' => $periodo, 'tipo_corte' => 'Cierre real', 'marca_id' => $marca, 'cuenta_contable' => $cuenta, 'concepto_contable' => $concepto,
                'clasificacion' => $clasif, 'fijo_variable' => $fv, 'vinculada' => $vinc, 'importe_sin_igv' => round($importe, 2), 'estado' => $estado,
                'sustento' => "carpeta-demo/{$e->nombre_comercial}/$periodo/$cuenta.pdf", 'observaciones' => self::MARCA,
            ])->save();
        }
    }

    /** Ingresos y egresos de efectivo de enero a noviembre; las transferencias entre vinculadas se registran en ambas empresas (noviembre queda con S/ 800 de diferencia a propósito). */
    private function flujos(Collection $e): void
    {
        foreach (range(1, 11) as $mes) {
            $p = sprintf('2026-%02d', $mes);
            $k = 0.55 + 0.045 * $mes + ($mes % 3) * 0.03;
            $tex = round(280000 * $k, 2);
            $zaz = round(65000 * $k, 2);
            $estado = $mes < 11 ? 'Validado' : 'Registrado';
            $filas = [
                ['20900000101', 'Entrada', 'Ventas', false, 600000 * $k], ['20900000101', 'Salida', 'Proveedores', false, 140000 * $k], ['20900000101', 'Salida', 'Planilla', false, 118000],
                ['20900000101', 'Salida', 'Tributos', false, 60000 * $k], ['20900000101', 'Salida', 'Préstamos', false, 31000],
                ['20900000101', 'Salida', 'Proveedores', true, $tex], ['20900000101', 'Salida', 'Proveedores', true, $zaz],
                ['20900000202', 'Entrada', 'Ventas', false, 130000 * $k], ['20900000202', 'Entrada', 'Ventas', true, $tex], ['20900000202', 'Salida', 'Proveedores', false, 190000 * $k],
                ['20900000202', 'Salida', 'Planilla', false, 28000], ['20900000202', 'Salida', 'Préstamos', false, 22000],
                ['20900000303', 'Entrada', 'Ventas', true, $zaz + ($mes === 11 ? 800 : 0)], ['20900000303', 'Entrada', 'Ventas', false, 22000 * $k], ['20900000303', 'Salida', 'Planilla', false, 30000],
                ['20900000303', 'Salida', 'Gastos fijos', false, 18000 * $k],
            ];
            if ($mes === 3) {
                $filas[] = ['20900000202', 'Entrada', 'Préstamos', false, 250000];
            }
            foreach ($filas as [$ruc, $es, $cat, $vinc, $importe]) {
                (new Flujo)->forceFill(['empresa_id' => $e[$ruc]->id, 'periodo' => $p, 'tipo_corte' => 'Cierre real', 'entrada_salida' => $es, 'categoria' => $cat, 'vinculada' => $vinc,
                    'detalle' => $vinc ? 'Operación con empresa del grupo' : null, 'importe' => round($importe, 2), 'estado' => $estado, 'sustento' => "carpeta-demo/flujo-$p.pdf", 'observaciones' => self::MARCA])->save();
            }
        }
    }

    /** @param Collection<string, Empresa> $e */
    private function balances($e): void
    {
        $cortes = ['2025-12-31' => 0.85, '2026-11-30' => 1.0];
        $base = [
            '20900000101' => ['efectivo' => 533200, 'cxc' => 104160, 'cxc_rel' => 69440, 'existencias' => 310000, 'activo_fijo' => 95000, 'cxp' => 108360, 'cxp_rel' => 53040, 'deuda' => 315800, 'capital' => 100000],
            '20900000202' => ['efectivo' => 210000, 'cxc' => 380000, 'cxc_rel' => 215000, 'existencias' => 190000, 'activo_fijo' => 208600, 'cxp' => 120000, 'cxp_rel' => 0, 'deuda' => 445200, 'capital' => 120000],
            '20900000303' => ['efectivo' => 60000, 'cxc' => 45000, 'cxc_rel' => 52000, 'existencias' => 0, 'activo_fijo' => 68000, 'cxp' => 38000, 'cxp_rel' => 0, 'deuda' => 80000, 'capital' => 50000],
            '20900000404' => ['efectivo' => 9000, 'cxc' => 7000, 'cxc_rel' => 0, 'existencias' => 0, 'activo_fijo' => 1904, 'cxp' => 21558, 'cxp_rel' => 0, 'deuda' => 33000, 'capital' => 1000],
        ];
        foreach ($base as $ruc => $b) {
            foreach ($cortes as $fecha => $f) {
                $emp = $e[$ruc];
                $cuentas = [
                    ['10', 'Efectivo y equivalentes', 'Activo', 'Deudor', false, null, $b['efectivo'] * $f],
                    ['12', 'Cuentas por cobrar comerciales — terceros', 'Activo', 'Deudor', false, null, $b['cxc'] * $f],
                    ['13', 'Cuentas por cobrar — relacionadas', 'Activo', 'Deudor', true, 'Empresas del grupo', $b['cxc_rel'] * $f],
                    ['20', 'Existencias', 'Activo', 'Deudor', false, null, $b['existencias'] * $f],
                    ['33', 'Inmuebles, maquinaria y equipo (neto)', 'Activo', 'Deudor', false, null, $b['activo_fijo']],
                    ['42', 'Cuentas por pagar comerciales — terceros', 'Pasivo', 'Acreedor', false, null, $b['cxp'] * $f],
                    ['43', 'Cuentas por pagar — relacionadas', 'Pasivo', 'Acreedor', true, 'Empresas del grupo', $b['cxp_rel'] * $f],
                    ['45', 'Obligaciones financieras', 'Pasivo', 'Acreedor', false, null, $b['deuda']],
                    ['50', 'Capital social', 'Patrimonio', 'Acreedor', false, null, $b['capital']],
                ];
                $activo = array_sum(array_map(fn ($c) => $c[2] === 'Activo' ? round($c[6], 2) : 0, $cuentas));
                $pasivo = array_sum(array_map(fn ($c) => $c[2] === 'Pasivo' ? round($c[6], 2) : 0, $cuentas));
                // Los resultados acumulados completan el patrimonio, salvo en AGENTO, que se deja descuadrado a propósito.
                $acumulados = $ruc === '20900000404' ? -36654.0 : $activo - $pasivo - $b['capital'];
                $cuentas[] = ['59', 'Resultados acumulados', 'Patrimonio', 'Acreedor', false, null, $acumulados];
                foreach ($cuentas as [$cta, $concepto, $grupo, $nat, $vinc, $contra, $importe]) {
                    (new ContabBalance)->forceFill([
                        'empresa_id' => $emp->id, 'fecha_corte' => $fecha, 'cuenta_contable' => $cta, 'concepto_contable' => $concepto, 'grupo_contable' => $grupo, 'naturaleza' => $nat,
                        'vinculada' => $vinc, 'contraparte' => $contra, 'importe_saldo' => round($importe, 2), 'estado' => $fecha === '2025-12-31' || $ruc !== '20900000404' ? 'Validado' : 'Registrado',
                        'sustento' => "carpeta-demo/{$emp->nombre_comercial}/balance-$fecha.pdf", 'observaciones' => self::MARCA,
                    ])->save();
                }
            }
        }
    }
}

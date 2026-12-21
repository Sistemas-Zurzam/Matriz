<?php

namespace Tests\Feature;

use App\Models\ContabBalance;
use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\Marca;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** Contabilidad C1: registro de resultados y de balance, con su perfil propio y la carga desde la Matriz Maestra. */
class ContabilidadRegistrosTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function empresa(): Empresa
    {
        return Empresa::first() ?? Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    public function test_registra_resultados_y_balance_y_pasan_por_el_flujo_de_validacion(): void
    {
        $e = $this->empresa();
        $this->como('contabilidad');
        $id = $this->postJson('/api/contab-resultados', ['empresa_id' => $e->id, 'periodo' => '2026-11', 'cuenta_contable' => '7011', 'concepto_contable' => 'Ventas de mercaderías',
            'clasificacion' => 'Ingreso', 'fijo_variable' => 'No aplica', 'vinculada' => false, 'importe_sin_igv' => 454670])->assertCreated()->assertJsonPath('estado', 'Registrado')->json('id');
        $this->postJson('/api/contab-balances', ['empresa_id' => $e->id, 'fecha_corte' => '2026-11-30', 'cuenta_contable' => '10', 'concepto_contable' => 'Efectivo y equivalentes',
            'grupo_contable' => 'Activo', 'naturaleza' => 'Deudor', 'importe_saldo' => 533200])->assertCreated();

        $this->postJson("/api/contab-resultados/$id/enviar")->assertOk()->assertJsonPath('estado', 'En revisión');
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api')->postJson("/api/contab-resultados/$id/aprobar")->assertOk();
        $this->postJson("/api/contab-resultados/$id/validar")->assertOk()->assertJsonPath('estado', 'Validado');
    }

    public function test_rechaza_valores_fuera_de_lista_e_importes_negativos_en_resultados(): void
    {
        $e = $this->empresa();
        $this->como('contabilidad');
        $base = ['empresa_id' => $e->id, 'periodo' => '2026-11', 'cuenta_contable' => '6011', 'concepto_contable' => 'Compras', 'clasificacion' => 'Costo directo', 'importe_sin_igv' => 10];
        $this->postJson('/api/contab-resultados', ['clasificacion' => 'Cualquiera'] + $base)->assertUnprocessable();
        $this->postJson('/api/contab-resultados', ['importe_sin_igv' => -5] + $base)->assertUnprocessable();
        $this->postJson('/api/contab-balances', ['empresa_id' => $e->id, 'fecha_corte' => '2026-11-30', 'cuenta_contable' => '10', 'concepto_contable' => 'X', 'grupo_contable' => 'Ingresos', 'importe_saldo' => 1])->assertUnprocessable();
    }

    public function test_el_perfil_contabilidad_solo_ve_lo_contable(): void
    {
        $this->como('contabilidad');
        $this->getJson('/api/contab-resultados')->assertOk();
        $this->getJson('/api/contab-balances')->assertOk();
        $this->getJson('/api/bancos')->assertForbidden();
        $this->getJson('/api/cobros-pagos')->assertForbidden();
        $this->getJson('/api/pagos-programados')->assertForbidden();
        $this->getJson('/api/auth/me')->assertJsonPath('menu', ['empresas', 'operaciones-vinculadas', 'plan-cuentas', 'contab-resultados', 'contab-balances', 'tributos', 'oportunidades-tributarias', 'reglas-tributarias', 'recomendaciones-tributarias']);
        $this->como('tesoreria')->getJson('/api/contab-resultados')->assertForbidden();
    }

    public function test_marca_de_otra_empresa_no_se_acepta(): void
    {
        $a = $this->empresa();
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'TEXAJO SAC']);
        $marca = Marca::forceCreate(['nombre' => 'Overshark', 'empresa_id' => $b->id]);
        $this->como('contabilidad')->postJson('/api/contab-resultados', ['empresa_id' => $a->id, 'periodo' => '2026-11', 'marca_id' => $marca->id, 'cuenta_contable' => '7011', 'concepto_contable' => 'Ventas',
            'clasificacion' => 'Ingreso', 'importe_sin_igv' => 1])->assertUnprocessable();
    }

    private function excel(array $hojas): UploadedFile
    {
        $x = new Spreadsheet;
        $x->removeSheetByIndex(0);
        foreach ($hojas as $nombre => $filas) {
            $h = $x->createSheet();
            $h->setTitle($nombre);
            $h->setCellValue('B7', 'RUC empresa');
            foreach ($filas as $i => $fila) {
                foreach ($fila as $col => $v) {
                    $h->setCellValue($col.(8 + $i), $v);
                }
            }
        }
        $ruta = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        IOFactory::createWriter($x, 'Xlsx')->save($ruta);

        return new UploadedFile($ruta, 'matriz.xlsx', null, null, true);
    }

    public function test_importa_las_hojas_c_resultados_y_c_balance_de_la_matriz_maestra(): void
    {
        $this->empresa();
        $libro = $this->excel([
            'C_Resultados' => [
                ['B' => '20100000017', 'D' => '2026-11', 'E' => 'Cierre real', 'F' => 'Overshark', 'G' => '7011', 'H' => 'Ventas de mercaderías', 'I' => 'Ingreso', 'J' => 'No aplica', 'K' => 'No', 'L' => 454670],
                ['B' => '20100000017', 'D' => '2026-11', 'E' => 'Cierre real', 'F' => 'Overshark', 'G' => '6011', 'H' => 'Compra de producción a TEXAJO', 'I' => 'Costo directo', 'J' => 'Variable', 'K' => 'Sí', 'L' => 209148],
            ],
            'C_Balance' => [['B' => '20100000017', 'D' => '30/11/2026', 'E' => '10', 'F' => 'Efectivo y equivalentes', 'G' => 'Activo', 'H' => 533200, 'I' => 'Deudor', 'J' => 'No']],
        ]);
        $r = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $libro], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonPath('ok', true)->assertJsonPath('total_creadas', 3);
        $this->assertSame(2, ContabResultado::count());
        $this->assertTrue((bool) ContabResultado::where('cuenta_contable', '6011')->first()->vinculada);
        $this->assertEquals(533200, ContabBalance::first()->importe_saldo);
    }
}

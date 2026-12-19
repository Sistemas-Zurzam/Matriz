<?php

namespace Database\Seeders;

use App\Models\Empresa;
use App\Models\Socio;
use Illuminate\Database\Seeder;

/**
 * Carga la ficha de LIVEX AGENCY S.A.C. tal como aparece en el prototipo (RUC y datos ficticios de demostración).
 * Se puede ejecutar varias veces: no duplica nada.
 *
 *   php artisan db:seed --class=LivexSeeder
 *
 * Con los datos reales, reemplace estos valores o cargue la empresa con la plantilla Excel.
 */
class LivexSeeder extends Seeder
{
    public function run(): void
    {
        $e = Empresa::firstOrNew(['ruc' => '20900000101']);
        $e->fill([
            'razon_social' => 'LIVEX AGENCY S.A.C.',
            'nombre_comercial' => 'LIVEX AGENCY',
            'marcas' => 'Overshark, Overshark Girls, BRAVOS Urban, Box Prime',   // se guardan en la tabla marcas
            'actividad' => 'Venta por ecommerce y servicios comerciales',
            'estado_ruc' => 'Activo',
            'condicion_tributaria' => 'Habido',
            'fecha_constitucion' => '2019-03-11',
            'capital_social' => 50000,
            'regimen_tributario' => 'Régimen General',
            'regimen_laboral' => 'Pequeña empresa (REMYPE)',
            'representante_legal' => 'Representante ficticio LVX',
            'gerente' => 'Gerente ficticio LVX',
            'domicilio_fiscal' => 'Av. Demostración 101, Lima',
            'sedes' => 'Lima',
            'clientes' => 'Externos',
            'servicios_presta' => 'Servicios comerciales, ventas, CRM, marketing y ecommerce',
            'servicios_recibe' => 'Producción (TEXAJO), logística (ZAZU), RR. HH. (AGENTO)',
            'costo_adm_mensual' => 14000,
            'costo_tributario_mensual' => 3800,
            'costo_laboral_mensual' => 6500,
            'licencias_permisos' => 'Licencia de funcionamiento vigente (demo)',
            'contratos_empresariales' => 'CM-001 con TEXAJO; CS-002 con ZAZU',
            'estado_operativo' => 'Operativa',
            'fecha_ultima_revision' => '2026-11-20',
            'sustento' => 'carpeta-demo/LVX/ficha-ruc.pdf',
            'observaciones' => 'DATOS DE EJEMPLO tomados del prototipo; reemplazar por los reales.',
        ])->save();

        foreach ([['Socio A (ficticio)', 70, 'Gerente general', 35000], ['Socio B (ficticio)', 30, 'Apoderado', 15000]] as [$socio, $pct, $cargo, $aporte]) {
            Socio::where('empresa_id', $e->id)->llamado($socio)->exists() || Socio::forceCreate([
                'empresa_id' => $e->id, 'socio' => $socio, 'tipo_persona' => 'Natural', 'participacion_directa' => $pct, 'cargo' => $cargo, 'aportes' => $aporte,
                'fecha_vigencia' => '2025-01-01', 'grupo' => 'Grupo Zurzam', 'sustento' => 'carpeta-demo/LVX/partida.pdf',
            ]);
        }
    }
}

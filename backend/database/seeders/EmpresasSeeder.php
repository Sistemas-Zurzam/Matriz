<?php

namespace Database\Seeders;

use App\Models\Empresa;
use App\Models\Socio;
use Illuminate\Database\Seeder;

/**
 * Las siete razones sociales de la tabla de ejemplo del prototipo (RUC y datos ficticios de demostración),
 * con los socios que aparecen allí. Solo se cargan los datos que el prototipo muestra; lo demás queda vacío.
 * LIVEX se carga completa desde LivexSeeder. Se puede ejecutar varias veces sin duplicar.
 *
 *   php artisan db:seed --class=EmpresasSeeder
 */
class EmpresasSeeder extends Seeder
{
    private const NOTA = 'DATOS DE EJEMPLO tomados del prototipo; reemplazar por los reales.';

    public function run(): void
    {
        $this->call(LivexSeeder::class);
        $livex = Empresa::where('ruc', '20900000101')->firstOrFail();

        $empresas = [
            ['20900000202', 'TEXAJO S.A.C.', 'TEXAJO', 'Producción para las marcas del grupo', 'Confección textil y manufactura', 'Régimen General', 'General', 'Representante ficticio TXJ', 'Ambos'],
            ['20900000303', 'ZAZU S.A.C.', 'ZAZU', 'Servicio logístico', 'Almacenamiento, distribución y entregas', 'Régimen MYPE Tributario', 'Pequeña empresa (REMYPE)', 'Representante ficticio ZZU', 'Ambos'],
            ['20900000404', 'AGENTO S.A.C.', 'AGENTO', 'Servicios de RR. HH.', 'Reclutamiento, selección y servicios de RR. HH.', 'Régimen Especial (RER)', 'Microempresa (REMYPE)', 'Representante ficticio AGT', 'Ambos'],
            ['20900000505', 'OVERSHARK PERU S.A.C.', 'OVERSHARK PERU', null, 'Por levantar', 'Por verificar', 'Por verificar', null, 'Por verificar'],
            ['20900000606', 'IMPORT S.A.C.', 'IMPORT', null, 'Por levantar', 'Por verificar', 'Por verificar', null, 'Por verificar'],
            ['20900000707', 'OUTSOURCING S.A.C.', 'OUTSOURCING', null, 'Por levantar', 'Por verificar', 'Por verificar', null, 'Por verificar'],
        ];
        $ids = [];
        foreach ($empresas as [$ruc, $razon, $comercial, $servicio, $actividad, $trib, $lab, $rep, $clientes]) {
            $e = Empresa::firstOrNew(['ruc' => $ruc]);
            $e->fill([
                'razon_social' => $razon, 'nombre_comercial' => $comercial, 'servicios_presta' => $servicio, 'actividad' => $actividad,
                'estado_ruc' => 'Activo', 'regimen_tributario' => $trib, 'regimen_laboral' => $lab,
                'representante_legal' => $rep, 'clientes' => $clientes, 'observaciones' => self::NOTA,
            ])->save();
            $ids[$comercial] = $e->id;
        }

        // [empresa, socio, % directo, cargo, aporte, sustento, empresa del grupo que es socia]
        $socios = [
            ['TEXAJO', 'Socio A (ficticio)', 60, 'Gerente general', 72000, 'TXJ', null],
            ['TEXAJO', 'Socio C (ficticio)', 40, null, 48000, 'TXJ', null],
            ['ZAZU', 'Socio A (ficticio)', 50, null, 10000, 'ZZU', null],
            ['ZAZU', $livex->razon_social, 50, 'Accionista', 10000, 'ZZU', $livex->id],
            ['AGENTO', 'Socio B (ficticio)', 60, 'Gerente general', 3000, null, null],   // 60 %: ficha incompleta a propósito
        ];
        foreach ($socios as [$emp, $nombre, $pct, $cargo, $aporte, $carpeta, $grupo]) {
            Socio::where('empresa_id', $ids[$emp])->llamado($nombre)->exists() || Socio::forceCreate([
                'empresa_id' => $ids[$emp], 'socio' => $nombre, 'socio_empresa_id' => $grupo, 'tipo_persona' => $grupo ? 'Jurídica' : 'Natural', 'participacion_directa' => $pct, 'cargo' => $cargo,
                'aportes' => $aporte, 'fecha_vigencia' => '2025-01-01', 'grupo' => 'Grupo Zurzam', 'sustento' => $carpeta ? "carpeta-demo/{$carpeta}/partida.pdf" : null,
            ]);
        }
    }
}

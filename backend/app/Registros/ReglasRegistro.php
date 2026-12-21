<?php

namespace App\Registros;

use Illuminate\Validation\Rule;

/** Reglas de validación de un recurso: las del catálogo más las claves únicas; en edición todas pasan a «sometimes». */
final class ReglasRegistro
{
    public function para(array $def, string $recurso, ?int $id = null, bool $parcial = false): array
    {
        $reglas = $def['reglas'];
        $unico = ['empresas' => 'ruc', 'transferencias-internas' => 'referencia', 'marcas' => 'nombre', 'legal' => 'codigo_expediente'][$recurso] ?? null;
        if ($recurso === 'catalogos') {
            $reglas['nombre'][] = Rule::unique('catalogos', 'nombre')->where('tipo', request()->input('tipo'))->ignore($id);
        }
        if ($recurso === 'plan-cuentas') {
            $reglas['codigo'][] = Rule::unique('plan_cuentas', 'codigo')->ignore($id);
        }
        if ($recurso === 'cuentas') {
            $reglas['nombre'][] = Rule::unique('cuentas', 'nombre')->where('empresa_id', request()->input('empresa_id'))->ignore($id);
        }
        if ($recurso === 'saldos-diarios') {
            $reglas['fecha'][] = Rule::unique('saldos_diarios', 'fecha')->where('cuenta_id', request()->input('cuenta_id'))->ignore($id);
        }
        if ($recurso === 'dotacion') {
            $reglas['modalidad'][] = Rule::unique('dotacion', 'modalidad')->where(fn ($q) => $q->where('empresa_id', request()->input('empresa_id'))->where('periodo', request()->input('periodo'))
                ->where('area_id', request()->input('area_id'))->where('tipo_corte', request()->input('tipo_corte'))->where('marca_id', request()->input('marca_id')))->ignore($id);
        }
        if ($recurso === 'cobros-pagos') {
            $reglas['documento'][] = Rule::unique('cobros_pagos', 'documento')->where(fn ($q) => $q->where('empresa_id', request()->input('empresa_id'))->where('tipo', request()->input('tipo')))->ignore($id);
        }
        if ($recurso === 'procesos') {
            $reglas['proceso'][] = Rule::unique('procesos', 'proceso')->where('empresa_id', request()->input('empresa_id'))->ignore($id);
        }
        if ($recurso === 'rh-indicadores') {
            $reglas['periodo'][] = Rule::unique('rh_indicadores', 'periodo')->where('empresa_id', request()->input('empresa_id'))->ignore($id);
        }
        if ($recurso === 'presupuestos') {
            $reglas['periodo'][] = Rule::unique('presupuestos', 'periodo')->where('empresa_id', request()->input('empresa_id'))->ignore($id);
        }
        if ($recurso === 'reglas-categoria') {
            $reglas['texto'][] = Rule::unique('reglas_categoria', 'texto')->ignore($id);
        }
        if ($recurso === 'personas') {
            $reglas['documento_identidad'][] = Rule::unique('personas', 'documento_identidad')->ignore($id);
        }
        if ($unico) {
            $reglas[$unico][] = Rule::unique((new $def['modelo'])->getTable(), $unico)->ignore($id);
        }

        return $parcial ? array_map(fn ($r) => array_merge(['sometimes'], $r), $reglas) : $reglas;
    }
}

<?php

namespace App\Registros;

use App\Models\Alerta;
use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\ContabBalance;
use App\Models\ContabResultado;
use App\Models\Cuenta;
use App\Models\Deuda;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\ExpedienteLegal;
use App\Models\Flujo;
use App\Models\ItemCatalogo;
use App\Models\Marca;
use App\Models\MovimientoBancario;
use App\Models\NtvLinea;
use App\Models\OperacionVinculada;
use App\Models\OportunidadTributaria;
use App\Models\PagoProgramado;
use App\Models\PartidaConciliacion;
use App\Models\Persona;
use App\Models\PlanCuenta;
use App\Models\Presupuesto;
use App\Models\Proceso;
use App\Models\RecomendacionTributaria;
use App\Models\ReglaCategoria;
use App\Models\ReglaTributaria;
use App\Models\RhIndicador;
use App\Models\RhObligacion;
use App\Models\Riesgo;
use App\Models\SaldoDiario;
use App\Models\Socio;
use App\Models\TransferenciaInterna;
use App\Models\Tributo;
use App\Registros\Reglas\CuentaDeLaEmpresa;
use App\Registros\Reglas\MarcaDeLaEmpresa;
use App\Registros\Reglas\RucValido;
use Illuminate\Validation\Rule;

/**
 * Qué recursos existen y cómo se validan. Quién puede hacer qué sobre ellos lo decide Permisos (perfiles y permisos por módulo).
 * `modulo` indica que el recurso sigue los permisos de otro (socios, marcas y personas siguen los de Empresas).
 * Cómo se muestran (etiquetas, secciones) está en Presentacion; cómo se arma el formulario, en EsquemaFormulario.
 */
final class Recursos
{
    public const TITULOS = [
        'empresas' => 'Empresas', 'bancos' => 'Bancos y caja', 'deudas' => 'Préstamos', 'cobros-pagos' => 'Por cobrar y pagar',
        'flujos' => 'Ingresos y egresos', 'transferencias-internas' => 'Transferencias internas',
        'dotacion' => 'Dotación y costo de personal', 'rh-obligaciones' => 'Obligaciones laborales', 'rh-indicadores' => 'Ausentismo y rotación', 'tributos' => 'Obligaciones tributarias', 'legal' => 'Expedientes y contingencias', 'presupuestos' => 'Presupuestos por empresa y periodo', 'riesgos' => 'Matriz de riesgos', 'procesos' => 'Catálogo de procesos', 'operaciones-vinculadas' => 'Operaciones vinculadas', 'oportunidades-tributarias' => 'Oportunidades de ahorro legal', 'reglas-tributarias' => 'Reglas tributarias', 'recomendaciones-tributarias' => 'Recomendaciones del contador',
        'cuentas' => 'Cuentas', 'contab-resultados' => 'Registro de resultados', 'contab-balances' => 'Registro de balance', 'alertas' => 'Alertas y planes de acción', 'ntv-lineas' => 'Conciliación de ventas (NTV)', 'pagos-programados' => 'Programación de pagos', 'partidas-conciliacion' => 'Conciliación bancaria', 'movimientos-bancarios' => 'Movimientos bancarios', 'reglas-categoria' => 'Reglas de categoría', 'saldos-diarios' => 'Cierre de caja diario', 'socios' => 'Socios', 'personas' => 'Personas', 'marcas' => 'Marcas', 'catalogos' => 'Catálogos', 'plan-cuentas' => 'Plan de cuentas',
    ];

    /** @return array<string, array{modelo: class-string, reglas: array, modulo?: string, oculto?: bool, sin_validacion?: bool}> */
    public static function recursos(): array
    {
        $emp = ['required', 'integer', 'exists:empresas,id'];
        $per = ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'];
        $corte = ['nullable', Rule::in(['Cierre real', 'Real parcial', 'Proyección'])];
        $si = ['nullable', 'boolean'];
        $imp = ['nullable', 'numeric', 'between:-999999999999,999999999999'];
        $comunes = ['sustento' => ['nullable', 'string', 'max:255'], 'observaciones' => ['nullable', 'string', 'max:2000']];

        return [
            'empresas' => ['modelo' => Empresa::class, 'reglas' => [
                'ruc' => ['required', 'digits:11', new RucValido],
                'razon_social' => ['required', 'string', 'max:255'],
                'nombre_comercial' => ['nullable', 'string', 'max:255'], 'marcas' => ['nullable', 'string', 'max:255'],
                'actividad' => ['nullable', 'string', 'max:255'],
                'estado_ruc' => ['nullable', Rule::in(['Activo', 'Suspensión temporal', 'Baja', 'Por verificar'])],
                'condicion_tributaria' => ['nullable', Rule::in(['Habido', 'No habido', 'No hallado', 'Por verificar'])],
                'fecha_constitucion' => ['nullable', 'date', 'before_or_equal:today'], 'capital_social' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'regimen_tributario' => ['nullable', 'string', 'max:40'], 'regimen_laboral' => ['nullable', 'string', 'max:40'],
                'representante_legal' => ['nullable', 'string', 'max:255'], 'gerente' => ['nullable', 'string', 'max:255'],
                'domicilio_fiscal' => ['nullable', 'string', 'max:255'], 'sedes' => ['nullable', 'string', 'max:255'],
                'clientes' => ['nullable', Rule::in(['Internos', 'Externos', 'Ambos', 'Por verificar'])],
                'servicios_presta' => ['nullable', 'string', 'max:1000'], 'servicios_recibe' => ['nullable', 'string', 'max:1000'],
                'costo_adm_mensual' => $imp, 'costo_tributario_mensual' => $imp, 'costo_laboral_mensual' => $imp,
                'licencias_permisos' => ['nullable', 'string', 'max:1000'], 'licencias_vence' => ['nullable', 'date'], 'contratos_empresariales' => ['nullable', 'string', 'max:1000'],
                'estado_operativo' => ['nullable', Rule::in(['Operativa', 'En implementación', 'Inactiva', 'Por verificar'])],
                'fecha_ultima_revision' => ['nullable', 'date'],
            ] + $comunes],

            'personas' => ['modulo' => 'empresas', 'modelo' => Persona::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'nombre' => ['required', 'string', 'max:255'],
                'tipo_persona' => ['nullable', Rule::in(['Natural', 'Jurídica'])],
                'documento_identidad' => ['nullable', 'string', 'max:20'],
            ] + $comunes],

            'socios' => ['modulo' => 'empresas', 'modelo' => Socio::class, 'oculto' => true, 'reglas' => [
                'empresa_id' => $emp, 'socio' => ['required', 'string', 'max:255'],
                'tipo_persona' => ['nullable', Rule::in(['Natural', 'Jurídica'])],
                'participacion_directa' => ['nullable', 'numeric', 'between:0,100'], 'participacion_indirecta' => ['nullable', 'numeric', 'between:0,100'],
                'grupo' => ['nullable', 'string', 'max:255'], 'cargo' => ['nullable', 'string', 'max:255'],
                'fecha_vigencia' => ['nullable', 'date'], 'aportes' => $imp,
                'socio_empresa_id' => ['nullable', 'integer', 'exists:empresas,id'],
            ] + $comunes],

            'marcas' => ['modulo' => 'empresas', 'modelo' => Marca::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'nombre' => ['required', 'string', 'max:255'], 'empresa_id' => $emp,
            ] + $comunes],

            'catalogos' => ['modelo' => ItemCatalogo::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'tipo' => ['required', Rule::in(['departamento', 'centro_costo'])], 'nombre' => ['required', 'string', 'max:255'],
            ] + $comunes],

            'bancos' => ['modelo' => Banco::class, 'reglas' => [
                'empresa_id' => $emp, 'fecha_corte' => ['required', 'date'], 'banco' => ['required', 'string', 'max:100'],
                'ultimos4' => ['nullable', 'digits:4'], 'moneda' => ['nullable', Rule::in(['PEN', 'USD'])],
                'tipo_cambio' => ['nullable', 'numeric', 'min:0', 'required_if:moneda,USD'],
                'saldo_extracto' => $imp, 'saldo_libros' => $imp, 'fondos_restringidos' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            ] + $comunes],

            'cuentas' => ['modelo' => Cuenta::class, 'sin_validacion' => true, 'reglas' => [
                'empresa_id' => $emp, 'nombre' => ['required', 'string', 'max:100'], 'entidad' => ['nullable', 'string', 'max:100'],
                'ultimos4' => ['nullable', 'digits:4'], 'moneda' => ['required', Rule::in(['PEN', 'USD'])],
                'tipo_saldo' => ['required', Rule::in(Cuenta::TIPOS)], 'activa' => ['nullable', 'boolean'],
            ] + $comunes],

            'alertas' => ['modelo' => Alerta::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'tipo' => ['required', 'string', 'max:20'],
                'titulo' => ['required', 'string', 'max:200'], 'descripcion' => ['nullable', 'string', 'max:2000'],
                'ntv' => ['nullable', 'string', 'max:40'], 'importe' => $imp, 'prioridad' => ['nullable', Rule::in(Alerta::PRIORIDADES)],
                'responsable_id' => ['nullable', 'integer', 'exists:users,id'], 'fecha_limite' => ['nullable', 'date'],
            ] + $comunes],

            'ntv-lineas' => ['modelo' => NtvLinea::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'fuente' => ['required', Rule::in(array_keys(NtvLinea::FUENTES))], 'ntv' => ['required', 'string', 'max:40'],
                'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'fecha' => ['nullable', 'date'], 'importe' => $imp,
            ] + $comunes],

            'pagos-programados' => ['modelo' => PagoProgramado::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'empresa_id' => $emp, 'cobro_pago_id' => ['nullable', 'integer', 'exists:cobros_pagos,id'], 'beneficiario' => ['required', 'string', 'max:255'],
                'concepto' => ['required', 'string', 'max:255'], 'importe' => ['required', 'numeric', 'gt:0', 'max:999999999999'], 'moneda' => ['nullable', Rule::in(['PEN', 'USD'])],
                'fecha_programada' => ['required', 'date'],
            ] + $comunes],

            'saldos-diarios' => ['modelo' => SaldoDiario::class, 'oculto' => true, 'reglas' => [
                'empresa_id' => $emp, 'cuenta_id' => ['required', 'integer', 'exists:cuentas,id', new CuentaDeLaEmpresa],
                'fecha' => ['required', 'date', 'before_or_equal:today'], 'saldo_cierre' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            ] + $comunes],

            'movimientos-bancarios' => ['modelo' => MovimientoBancario::class, 'oculto' => true, 'reglas' => [
                'empresa_id' => $emp, 'cuenta_id' => ['required', 'integer', 'exists:cuentas,id', new CuentaDeLaEmpresa],
                'fecha' => ['required', 'date', 'before_or_equal:today'], 'nro_documento' => ['nullable', 'string', 'max:60'], 'codigo' => ['nullable', 'string', 'max:30'],
                'concepto' => ['required', 'string', 'max:255'], 'importe' => ['required', 'numeric', 'not_in:0', 'between:-999999999999,999999999999'],
                'categoria' => ['nullable', 'string', 'max:80'], 'beneficiario' => ['nullable', 'string', 'max:255'],
            ] + $comunes],

            'reglas-categoria' => ['modulo' => 'movimientos-bancarios', 'modelo' => ReglaCategoria::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'texto' => ['required', 'string', 'max:120'], 'categoria' => ['required', 'string', 'max:80'],
                'prioridad' => ['nullable', 'integer', 'between:-100,100'], 'activa' => ['nullable', 'boolean'],
            ] + $comunes],

            'partidas-conciliacion' => ['modelo' => PartidaConciliacion::class, 'oculto' => true, 'sin_validacion' => true, 'reglas' => [
                'empresa_id' => $emp, 'cuenta_id' => ['required', 'integer', 'exists:cuentas,id', new CuentaDeLaEmpresa],
                'fecha' => ['required', 'date'], 'tipo' => ['required', Rule::in(array_keys(PartidaConciliacion::TIPOS))],
                'concepto' => ['required', 'string', 'max:255'], 'importe' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
                'estado_partida' => ['nullable', Rule::in(['Pendiente', 'Conciliada'])], 'fecha_conciliada' => ['nullable', 'date'],
            ] + $comunes],

            'deudas' => ['modelo' => Deuda::class, 'reglas' => [
                'empresa_id' => $emp, 'acreedor' => ['required', 'string', 'max:255'], 'tipo' => ['nullable', 'string', 'max:40'],
                'moneda' => ['nullable', Rule::in(['PEN', 'USD'])], 'fecha_corte' => ['nullable', 'date'],
                'monto_original' => $imp, 'capital_pendiente' => ['required', 'numeric', 'min:0'], 'cuota' => $imp,
                'tasa' => ['nullable', 'numeric', 'min:0', 'max:100'], 'proximo_vencimiento' => ['nullable', 'date'],
                'cuotas_pendientes' => ['nullable', 'integer', 'min:0'], 'garantia' => ['nullable', 'string', 'max:255'],
                'estado_deuda' => ['nullable', Rule::in(['Al día', 'Atrasado', 'Refinanciado', 'Cancelado'])],
            ] + $comunes],

            'cobros-pagos' => ['modelo' => CobroPago::class, 'reglas' => [
                'empresa_id' => $emp, 'tipo' => ['required', Rule::in(['Cobrar', 'Pagar'])],
                'contraparte' => ['required', 'string', 'max:255'], 'ruc_contraparte' => ['nullable', 'digits:11', new RucValido],
                'vinculada' => $si, 'documento' => ['required', 'string', 'max:255'],
                'fecha_emision' => ['nullable', 'date'], 'fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:fecha_emision'], 'fecha_corte' => ['nullable', 'date'],
                'saldo' => ['required', 'numeric'], 'estado_pago' => ['nullable', Rule::in(['Pendiente', 'Parcial', 'En disputa'])],
            ] + $comunes],

            'flujos' => ['modelo' => Flujo::class, 'reglas' => [
                'empresa_id' => $emp, 'periodo' => $per, 'tipo_corte' => $corte,
                'marca_id' => ['nullable', 'integer', 'exists:marcas,id', new MarcaDeLaEmpresa], 'centro_costo_id' => ['nullable', 'integer', 'exists:catalogos,id,tipo,centro_costo'],
                'entrada_salida' => ['required', Rule::in(['Entrada', 'Salida'])],
                'categoria' => ['required', Rule::in(['Ventas', 'Proveedores', 'Planilla', 'Honorarios', 'Tributos', 'Préstamos', 'Transferencias internas', 'Gastos fijos', 'Gastos variables', 'Otros'])],
                'detalle' => ['nullable', 'string', 'max:255'], 'vinculada' => $si,
                'importe' => ['required', 'numeric', 'min:0'], 'fecha_corte' => ['nullable', 'date'],
            ] + $comunes],

            'transferencias-internas' => ['modelo' => TransferenciaInterna::class, 'reglas' => [
                'referencia' => ['required', 'string', 'max:255'], 'fecha' => ['required', 'date'],
                'empresa_origen_id' => ['nullable', 'integer', 'exists:empresas,id'], 'origen' => ['nullable', 'string', 'max:255'],
                'empresa_destino_id' => ['nullable', 'integer', 'exists:empresas,id', 'different:empresa_origen_id'], 'destino' => ['nullable', 'string', 'max:255'],
                'tipo' => ['required', Rule::in(['Pago de servicio', 'Préstamo', 'Devolución préstamo', 'Aporte', 'Distribución', 'Transferencia por aclarar', 'Otro'])],
                'concepto' => ['nullable', 'string', 'max:255'], 'importe' => ['required', 'numeric', 'min:0'],
                'documento' => ['nullable', 'string', 'max:255'], 'saldo_pendiente' => $imp,
            ] + $comunes],

            'operaciones-vinculadas' => ['modelo' => OperacionVinculada::class, 'reglas' => [
                'periodo' => $per, 'fecha_documento' => ['nullable', 'date'],
                'empresa_origen_id' => ['required', 'integer', 'exists:empresas,id'],
                'empresa_destino_id' => ['required', 'integer', 'exists:empresas,id', 'different:empresa_origen_id'],
                'tipo' => ['required', Rule::in(OperacionVinculada::TIPOS)], 'servicio' => ['required', 'string', 'max:255'],
                'comprobante' => ['nullable', 'string', 'max:60'], 'contrato' => ['nullable', 'string', 'max:255'],
                'costo_real' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'base_imponible' => ['required', 'numeric', 'min:0', 'max:999999999999'],
                'igv' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'sustento_servicio' => ['nullable', 'string', 'max:255'], 'criterio_precio' => ['nullable', 'string', 'max:255'], 'referencia' => ['nullable', 'string', 'max:255'],
                'estado_pago' => ['required', Rule::in(OperacionVinculada::ESTADOS_PAGO)],
                'importe_registrado_receptora' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            ] + $comunes],

            'presupuestos' => ['modelo' => Presupuesto::class, 'reglas' => [
                'empresa_id' => $emp, 'periodo' => $per,
                'ingresos_presupuestados' => ['required', 'numeric', 'min:0', 'max:999999999999'],
                'costos_presupuestados' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'gastos_presupuestados' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            ] + $comunes],

            'riesgos' => ['modelo' => Riesgo::class, 'reglas' => [
                'empresa_id' => $emp, 'riesgo_identificado' => ['required', 'string', 'max:255'], 'departamento' => ['nullable', 'string', 'max:120'],
                'categoria' => ['required', Rule::in(Riesgo::CATEGORIAS)], 'causa' => ['nullable', 'string', 'max:255'],
                'probabilidad_riesgo' => ['required', 'integer', 'between:1,5'], 'impacto_riesgo' => ['required', 'integer', 'between:1,5'],
                'evidencia' => ['nullable', 'string', 'max:255'], 'control_existente' => ['nullable', 'string', 'max:255'], 'accion_correctiva' => ['nullable', 'string', 'max:255'],
                'responsable' => ['nullable', 'string', 'max:120'], 'fecha_limite' => ['nullable', 'date'],
                'estado_riesgo' => ['required', Rule::in(Riesgo::ESTADOS_RIESGO)], 'validacion_cumplimiento' => ['required', Rule::in(['Pendiente', 'Verificado'])],
            ] + $comunes],

            'procesos' => ['modelo' => Proceso::class, 'reglas' => [
                'empresa_id' => $emp, 'departamento' => ['required', 'string', 'max:120'], 'proceso' => ['required', 'string', 'max:255'],
                'objetivo' => ['nullable', 'string', 'max:255'], 'responsable' => ['nullable', 'string', 'max:120'], 'participantes' => ['nullable', 'string', 'max:255'],
                'entradas' => ['nullable', 'string', 'max:255'], 'actividades' => ['nullable', 'string', 'max:2000'], 'resultados' => ['nullable', 'string', 'max:255'],
                'documentacion' => ['nullable', 'string', 'max:255'], 'controles' => ['nullable', 'string', 'max:255'], 'indicadores' => ['nullable', 'string', 'max:255'],
                'frecuencia' => ['nullable', Rule::in(Proceso::FRECUENCIAS)], 'riesgos_asociados' => ['nullable', 'string', 'max:255'],
                'tiempo_esperado' => ['nullable', 'string', 'max:60'], 'version' => ['nullable', 'string', 'max:20'], 'deficiencias' => ['nullable', 'string', 'max:2000'],
            ] + $comunes],

            'dotacion' => ['modelo' => Dotacion::class, 'reglas' => [
                'empresa_id' => $emp, 'periodo' => $per, 'tipo_corte' => $corte, 'area_id' => ['required', 'integer', 'exists:catalogos,id,tipo,departamento'],
                'marca_id' => ['nullable', 'integer', 'exists:marcas,id', new MarcaDeLaEmpresa],
                'modalidad' => ['required', Rule::in(['Planilla', 'Honorarios', 'Practicante', 'Tercero', 'Otra', 'Por verificar'])],
                'personas' => ['required', 'integer', 'min:1'],
                'remuneracion' => $imp, 'aportes' => $imp, 'provision' => $imp, 'otros' => $imp,
                'jornada' => ['nullable', 'string', 'max:255'],
            ] + $comunes],

            'plan-cuentas' => ['modelo' => PlanCuenta::class, 'sin_validacion' => true, 'reglas' => [
                'codigo' => ['required', 'string', 'max:20', 'regex:/^[0-9]+$/'], 'nombre' => ['required', 'string', 'max:255'],
                'ambito' => ['required', Rule::in(['Balance', 'Resultados'])],
                'grupo_contable' => ['nullable', Rule::in(ContabBalance::GRUPOS), 'required_if:ambito,Balance', 'prohibited_if:ambito,Resultados'],
                'clasificacion' => ['nullable', Rule::in(ContabResultado::CLASIFICACIONES), 'required_if:ambito,Resultados', 'prohibited_if:ambito,Balance'],
                'naturaleza' => ['nullable', Rule::in(['Deudor', 'Acreedor'])], 'activa' => $si,
            ] + $comunes],

            'contab-resultados' => ['modelo' => ContabResultado::class, 'reglas' => [
                'empresa_id' => $emp, 'periodo' => $per, 'tipo_corte' => $corte,
                'marca_id' => ['nullable', 'integer', 'exists:marcas,id', new MarcaDeLaEmpresa], 'centro_costo_id' => ['nullable', 'integer', 'exists:catalogos,id,tipo,centro_costo'],
                'cuenta_contable' => ['required', 'string', 'max:20'], 'concepto_contable' => ['required', 'string', 'max:255'],
                'clasificacion' => ['required', Rule::in(ContabResultado::CLASIFICACIONES)], 'fijo_variable' => ['nullable', Rule::in(['Fijo', 'Variable', 'No aplica'])],
                'vinculada' => $si, 'importe_sin_igv' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            ] + $comunes],

            'contab-balances' => ['modelo' => ContabBalance::class, 'reglas' => [
                'empresa_id' => $emp, 'fecha_corte' => ['required', 'date'],
                'cuenta_contable' => ['required', 'string', 'max:20'], 'concepto_contable' => ['required', 'string', 'max:255'],
                'grupo_contable' => ['required', Rule::in(ContabBalance::GRUPOS)], 'naturaleza' => ['nullable', Rule::in(['Deudor', 'Acreedor'])],
                'vinculada' => $si, 'contraparte' => ['nullable', 'string', 'max:255'], 'importe_saldo' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            ] + $comunes],

            'tributos' => ['modelo' => Tributo::class, 'reglas' => [
                'empresa_id' => $emp, 'periodo' => $per, 'tipo_corte' => $corte,
                'tributo' => ['required', Rule::in(Tributo::TRIBUTOS)],
                'estado_declaracion' => ['required', Rule::in(Tributo::ESTADOS_DECLARACION)],
                'base_imponible' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'determinado' => ['required', 'numeric', 'min:0', 'max:999999999999'],
                'credito_fiscal' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'pagado' => ['required', 'numeric', 'min:0', 'max:999999999999'],
                'multas_intereses' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'fraccionamiento' => $si,
                'fecha_vencimiento' => ['nullable', 'date'], 'fecha_presentacion' => ['nullable', 'date'],
            ] + $comunes],

            'oportunidades-tributarias' => ['modelo' => OportunidadTributaria::class, 'reglas' => [
                'empresa_id' => $emp, 'situacion' => ['required', 'string', 'max:255'], 'alternativa' => ['nullable', 'string', 'max:2000'],
                'sustento_normativo' => ['nullable', 'string', 'max:255'], 'requisitos' => ['nullable', 'string', 'max:255'],
                'ahorro_estimado' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'riesgo' => ['required', Rule::in(['Bajo', 'Medio', 'Alto', 'Por evaluar'])],
                'responsable' => ['nullable', 'string', 'max:120'], 'fecha_implementacion' => ['nullable', 'date'],
                'validacion_contador' => ['required', Rule::in(['Pendiente', 'Validado', 'Rechazado'])],
                'aprobacion_gerencial' => ['required', Rule::in(['Pendiente', 'Aprobado', 'Rechazado'])],
            ] + $comunes],

            'reglas-tributarias' => ['modelo' => ReglaTributaria::class, 'reglas' => [
                'nombre' => ['required', 'string', 'max:120'], 'aplica_a' => ['required', Rule::in(ReglaTributaria::APLICA_A)],
                'tasa' => ['nullable', 'numeric', 'min:0', 'max:100'], 'base' => ['nullable', 'string', 'max:255'],
                'sustento_normativo' => ['nullable', 'string', 'max:255'],
                'vigente_desde' => ['nullable', 'date'], 'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde'],
                'validacion_contador' => ['required', Rule::in(['Pendiente', 'Validado', 'Rechazado'])],
            ] + $comunes],

            'recomendaciones-tributarias' => ['modelo' => RecomendacionTributaria::class, 'reglas' => [
                'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'titulo' => ['required', 'string', 'max:255'],
                'detalle' => ['nullable', 'string', 'max:2000'], 'prioridad' => ['required', Rule::in(['Alta', 'Media', 'Baja'])],
                'estado_recomendacion' => ['required', Rule::in(['Pendiente', 'En curso', 'Atendida'])], 'fecha_limite' => ['nullable', 'date'],
            ] + $comunes],

            'legal' => ['modelo' => ExpedienteLegal::class, 'reglas' => [
                'codigo_expediente' => ['required', 'string', 'max:40'], 'empresa_id' => $emp,
                'tipo_caso' => ['required', Rule::in(ExpedienteLegal::TIPOS)], 'fecha' => ['nullable', 'date'],
                'estado_expediente' => ['required', Rule::in(ExpedienteLegal::ESTADOS_EXPEDIENTE)],
                'responsable' => ['nullable', 'string', 'max:120'], 'abogado' => ['nullable', 'string', 'max:120'],
                'plazo' => ['nullable', 'date'], 'actuacion' => ['nullable', 'string', 'max:255'], 'estrategia' => ['nullable', 'string', 'max:255'],
                'probabilidad' => ['required', Rule::in(ExpedienteLegal::PROBABILIDADES)],
                'impacto' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'provision_contable' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'medidas' => ['nullable', 'string', 'max:255'], 'resultado' => ['nullable', 'string', 'max:255'],
            ] + $comunes],

            'rh-indicadores' => ['modelo' => RhIndicador::class, 'reglas' => [
                'empresa_id' => $emp, 'periodo' => $per,
                'ausentismo' => ['nullable', 'required_without:rotacion', 'numeric', 'between:0,100'], 'rotacion' => ['nullable', 'required_without:ausentismo', 'numeric', 'between:0,100'],
            ] + $comunes],

            'rh-obligaciones' => ['modelo' => RhObligacion::class, 'reglas' => [
                'empresa_id' => $emp, 'fecha_corte' => ['nullable', 'date'],
                'categoria' => ['required', Rule::in(['CTS', 'Gratificación', 'Vacaciones', 'Planilla', 'Aportes', 'Contratos', 'Honorarios', 'Liquidaciones', 'Reclamo / inspección', 'Terceros', 'Otro'])],
                'caso' => ['required', 'string', 'max:255'], 'descripcion' => ['nullable', 'string', 'max:2000'],
                'personas' => ['nullable', 'integer', 'min:0'], 'monto' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
                'base_importe' => ['nullable', Rule::in(['Confirmado', 'Estimado', 'Por determinar'])],
                'vencimiento' => ['nullable', 'date'], 'prioridad' => ['nullable', Rule::in(['Crítica', 'Alta', 'Media', 'Baja'])],
                'estado_caso' => ['nullable', Rule::in(['Pendiente', 'En revisión', 'En proceso', 'Atendido'])],
                'accion' => ['nullable', 'string', 'max:255'],
            ] + $comunes],
        ];
    }

    public static function get(string $recurso): ?array
    {
        return self::recursos()[$recurso] ?? null;
    }

    /** Recursos que no pasan por el flujo Registrado → Validado (catálogos de apoyo). */
    public static function sinValidacion(string $recurso): bool
    {
        return ! empty(self::get($recurso)['sin_validacion']);
    }
}

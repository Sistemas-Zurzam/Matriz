<?php

namespace App\Registros;

/** Cómo se presentan los campos: etiquetas, columnas calculadas y secciones del formulario y la ficha. */
final class Presentacion
{
    private const ETIQUETAS = [
        'ruc' => 'RUC', 'razon_social' => 'Razón social', 'nombre_comercial' => 'Nombre comercial', 'marcas' => 'Marcas',
        'actividad' => 'Actividad real', 'estado_ruc' => 'Estado RUC', 'fecha_constitucion' => 'Fecha de constitución',
        'capital_social' => 'Capital social (S/)', 'regimen_tributario' => 'Régimen tributario', 'regimen_laboral' => 'Régimen laboral',
        'representante_legal' => 'Representante legal', 'domicilio_fiscal' => 'Domicilio fiscal', 'clientes' => 'Clientes',
        'costo_adm_mensual' => 'Costo adm. mensual (S/)', 'condicion_tributaria' => 'Condición tributaria', 'gerente' => 'Gerente', 'sedes' => 'Sedes',
        'servicios_presta' => 'Servicios que presta', 'servicios_recibe' => 'Servicios que recibe',
        'costo_tributario_mensual' => 'Costo tributario y contable mensual (S/)', 'costo_laboral_mensual' => 'Costo laboral de estructura mensual (S/)',
        'licencias_permisos' => 'Licencias y permisos', 'licencias_vence' => 'Vencimiento de licencias', 'socio_empresa_id' => 'Empresa del grupo que es socia', 'contratos_empresariales' => 'Contratos empresariales',
        'estado_operativo' => 'Estado operativo', 'fecha_ultima_revision' => 'Fecha de última revisión', 'sustento' => 'Referencia del sustento (carpeta, enlace o nº de documento)', 'observaciones' => 'Observaciones',
        'empresa_id' => 'Empresa', 'fecha_corte' => 'Fecha de corte', 'banco' => 'Banco / caja / pasarela', 'ultimos4' => 'Últimos 4 dígitos',
        'moneda' => 'Moneda original', 'tipo_cambio' => 'Tipo de cambio a S/', 'saldo_extracto' => 'Saldo extracto (S/)',
        'saldo_libros' => 'Saldo en libros (S/)', 'fondos_restringidos' => 'Fondos restringidos (S/)', 'acreedor' => 'Acreedor / banco',
        'tipo' => 'Tipo', 'monto_original' => 'Monto original (S/)', 'capital_pendiente' => 'Capital pendiente (S/)', 'cuota' => 'Cuota vigente (S/)',
        'tasa' => 'Tasa / TCEA (%)', 'proximo_vencimiento' => 'Próximo vencimiento', 'cuotas_pendientes' => 'Cuotas pendientes',
        'garantia' => 'Garantía / aval', 'estado_deuda' => 'Estado', 'contraparte' => 'Contraparte', 'ruc_contraparte' => 'RUC contraparte',
        'vinculada' => 'Vinculada', 'documento' => 'Documento / concepto', 'fecha_emision' => 'Fecha emisión',
        'fecha_vencimiento' => 'Fecha vencimiento', 'saldo' => 'Saldo pendiente (S/)', 'estado_pago' => 'Estado de pago',
        'periodo' => 'Periodo (AAAA-MM)', 'tipo_corte' => 'Tipo de corte', 'marca_id' => 'Marca', 'centro_costo_id' => 'Centro de costo', 'area_id' => 'Área / departamento',
        'entrada_salida' => 'Entrada / salida', 'categoria' => 'Categoría', 'detalle' => 'Contraparte / detalle', 'importe' => 'Importe (S/)',
        'referencia' => 'ID / referencia bancaria', 'fecha' => 'Fecha', 'empresa_origen_id' => 'Empresa origen', 'origen' => 'Origen / titular',
        'empresa_destino_id' => 'Empresa destino', 'destino' => 'Destino / titular', 'concepto' => 'Concepto / motivo',
        'saldo_pendiente' => 'Saldo pendiente (S/)', 'modalidad' => 'Modalidad contractual',
        'personas' => 'Personas', 'remuneracion' => 'Remuneración / honorarios (S/)', 'aportes' => 'Aportes empleador (S/)',
        'provision' => 'Provisión beneficios (S/)', 'otros' => 'Otros costos (S/)', 'jornada' => 'Horario / jornada',
        'caso' => 'Área / código de caso', 'descripcion' => 'Descripción / pendiente', 'monto' => 'Monto pendiente / estimado (S/)',
        'base_importe' => 'Base del importe', 'socio' => 'Socio / accionista', 'tipo_persona' => 'Tipo de persona',
        'participacion_directa' => 'Participación directa (%)', 'participacion_indirecta' => 'Participación indirecta (%)',
        'grupo' => 'Empresa vinculada / grupo', 'fecha_vigencia' => 'Fecha de vigencia', 'aportes' => 'Aportes / capital (S/)', 'nombre' => 'Nombre', 'documento_identidad' => 'Documento de identidad (DNI, CE o RUC)', 'cuenta_id' => 'Cuenta', 'tipo_saldo' => 'Tipo de saldo', 'entidad' => 'Entidad', 'activa' => 'Activa', 'saldo_cierre' => 'Saldo al cierre', 'nro_documento' => 'N.º de documento / operación', 'estado_partida' => 'Estado de la partida', 'fecha_conciliada' => 'Fecha en que se conciliró', 'codigo' => 'Código', 'ambito' => 'Se usa en', 'beneficiario' => 'Beneficiario', 'texto' => 'Si el concepto contiene', 'prioridad' => 'Prioridad', 'estado_caso' => 'Estado', 'accion' => 'Acción / responsable',
        'cuenta_contable' => 'Cuenta / código', 'concepto_contable' => 'Concepto / descripción', 'clasificacion' => 'Clasificación', 'fijo_variable' => 'Fijo / variable',
        'situacion' => 'Situación identificada', 'alternativa' => 'Alternativa propuesta', 'sustento_normativo' => 'Sustento normativo', 'requisitos' => 'Requisitos',
        'ahorro_estimado' => 'Ahorro estimado (S/)', 'riesgo' => 'Riesgo', 'responsable' => 'Responsable', 'fecha_implementacion' => 'Fecha de implementación',
        'validacion_contador' => 'Validación del contador', 'aprobacion_gerencial' => 'Aprobación gerencial', 'aplica_a' => 'Aplica a', 'base' => 'Base de cálculo',
        'vigente_desde' => 'Vigente desde', 'vigente_hasta' => 'Vigente hasta', 'titulo' => 'Recomendación', 'estado_recomendacion' => 'Estado de la recomendación', 'fecha_limite' => 'Fecha límite',
        'codigo_expediente' => 'Código de expediente', 'tipo_caso' => 'Tipo de caso', 'estado_expediente' => 'Estado del expediente', 'abogado' => 'Abogado asignado',
        'plazo' => 'Próximo plazo legal', 'actuacion' => 'Próxima actuación', 'estrategia' => 'Estrategia autorizada', 'probabilidad' => 'Probabilidad (evaluada por el profesional)',
        'impacto' => 'Impacto económico estimado (S/)', 'provision_contable' => 'Provisión contable (S/)', 'medidas' => 'Medidas correctivas', 'resultado' => 'Resultado final',
        'fecha_documento' => 'Fecha del documento', 'comprobante' => 'Comprobante', 'contrato' => 'Documento / contrato', 'costo_real' => 'Costo real del servicio (S/)', 'igv' => 'IGV (S/)',
        'sustento_servicio' => 'Sustento del servicio', 'criterio_precio' => 'Criterio de precio / beneficio', 'importe_registrado_receptora' => 'Importe registrado por la receptora (S/)', 'servicio' => 'Servicio / concepto',
        'ingresos_presupuestados' => 'Ingresos presupuestados (S/)', 'costos_presupuestados' => 'Costos directos presupuestados (S/)', 'gastos_presupuestados' => 'Gastos operativos presupuestados (S/)',
        'riesgo_identificado' => 'Riesgo identificado', 'departamento' => 'Departamento', 'causa' => 'Causa', 'probabilidad_riesgo' => 'Probabilidad (1-5)', 'impacto_riesgo' => 'Impacto (1-5)',
        'evidencia' => 'Evidencia', 'control_existente' => 'Control existente', 'accion_correctiva' => 'Acción correctiva', 'estado_riesgo' => 'Estado del riesgo', 'validacion_cumplimiento' => 'Validación de cumplimiento',
        'ausentismo' => 'Ausentismo del mes (%)', 'rotacion' => 'Rotación del mes (%)',
        'proceso' => 'Proceso', 'objetivo' => 'Objetivo', 'participantes' => 'Participantes', 'entradas' => 'Entradas', 'actividades' => 'Flujo y actividades', 'resultados' => 'Resultados',
        'documentacion' => 'Documentación', 'controles' => 'Controles', 'indicadores' => 'Indicadores', 'frecuencia' => 'Frecuencia', 'riesgos_asociados' => 'Riesgos asociados',
        'tiempo_esperado' => 'Tiempo esperado', 'version' => 'Versión', 'deficiencias' => 'Deficiencias detectadas',
        'tributo' => 'Tributo', 'estado_declaracion' => 'Estado de la declaración', 'base_imponible' => 'Base imponible (S/)', 'determinado' => 'Determinado (S/)', 'credito_fiscal' => 'Crédito fiscal (S/)', 'pagado' => 'Pagado (S/)', 'multas_intereses' => 'Multas e intereses (S/)', 'fraccionamiento' => 'Con fraccionamiento', 'fecha_presentacion' => 'Fecha de presentación',
        'importe_sin_igv' => 'Importe sin IGV recuperable (S/)', 'grupo_contable' => 'Grupo contable', 'naturaleza' => 'Naturaleza (deudor / acreedor)', 'importe_saldo' => 'Importe saldo (S/)',
    ];

    /** Columnas calculadas por el servidor (solo lectura). */
    private const CALCULADOS = [
        'bancos' => ['disponible' => 'Disponible (S/)', 'diferencia_por_conciliar' => 'Dif. por conciliar (S/)'],
        'deudas' => ['interes_mensual' => 'Interés mensual (S/)'],
        'cobros-pagos' => ['dias_atraso' => 'Días de atraso'],
        'tributos' => ['saldo_por_pagar' => 'Saldo por pagar (S/)'],
        'riesgos' => ['nivel_riesgo' => 'Nivel de riesgo'],
        'operaciones-vinculadas' => ['total' => 'Total (S/)', 'margen' => 'Margen (S/)'],
        'dotacion' => ['costo_total' => 'Costo total (S/)', 'costo_por_persona' => 'Costo por persona (S/)'],
    ];

    /** Agrupación de campos en el formulario y la ficha. Lo no listado va en «Datos»; sustento y observaciones siempre al final. */
    private const SECCIONES = [
        'empresas' => [
            'Identificación' => ['ruc', 'razon_social', 'nombre_comercial', 'marcas', 'actividad', 'fecha_constitucion', 'capital_social'],
            'Situación tributaria y laboral' => ['estado_ruc', 'condicion_tributaria', 'regimen_tributario', 'regimen_laboral'],
            'Representación y domicilio' => ['representante_legal', 'gerente', 'domicilio_fiscal', 'sedes'],
            'Operación del grupo' => ['clientes', 'servicios_presta', 'servicios_recibe', 'estado_operativo', 'licencias_permisos', 'licencias_vence', 'contratos_empresariales'],
            'Costos de estructura (mensual)' => ['costo_adm_mensual', 'costo_tributario_mensual', 'costo_laboral_mensual'],
            'Revisión' => ['fecha_ultima_revision'],
        ],
        'socios' => ['Socio' => ['empresa_id', 'socio', 'socio_empresa_id', 'tipo_persona', 'cargo', 'grupo'], 'Participación' => ['participacion_directa', 'participacion_indirecta', 'aportes', 'fecha_vigencia']],
        'cuentas' => ['Cuenta' => ['empresa_id', 'nombre', 'entidad', 'ultimos4', 'moneda', 'tipo_saldo', 'activa']],
        'saldos-diarios' => ['Saldo' => ['empresa_id', 'cuenta_id', 'fecha', 'saldo_cierre']],
        'bancos' => ['Cuenta' => ['empresa_id', 'fecha_corte', 'banco', 'ultimos4', 'moneda', 'tipo_cambio'], 'Saldos' => ['saldo_extracto', 'saldo_libros', 'fondos_restringidos']],
        'deudas' => ['Obligación' => ['empresa_id', 'acreedor', 'tipo', 'moneda', 'fecha_corte', 'garantia', 'estado_deuda'], 'Importes y plazos' => ['monto_original', 'capital_pendiente', 'cuota', 'tasa', 'proximo_vencimiento', 'cuotas_pendientes']],
        'cobros-pagos' => ['Documento' => ['empresa_id', 'tipo', 'contraparte', 'ruc_contraparte', 'vinculada', 'documento'], 'Fechas e importe' => ['fecha_emision', 'fecha_vencimiento', 'fecha_corte', 'saldo', 'estado_pago']],
        'flujos' => ['Movimiento' => ['empresa_id', 'periodo', 'tipo_corte', 'marca_id', 'centro_costo_id', 'entrada_salida', 'categoria', 'detalle', 'vinculada'], 'Importe' => ['importe', 'fecha_corte']],
        'transferencias-internas' => ['Movimiento' => ['referencia', 'fecha', 'tipo', 'concepto', 'documento'], 'Origen y destino' => ['empresa_origen_id', 'origen', 'empresa_destino_id', 'destino'], 'Importes' => ['importe', 'saldo_pendiente']],
        'dotacion' => ['Dotación' => ['empresa_id', 'periodo', 'tipo_corte', 'area_id', 'marca_id', 'modalidad', 'personas', 'jornada'], 'Costo mensual (S/)' => ['remuneracion', 'aportes', 'provision', 'otros']],
        'plan-cuentas' => ['Cuenta' => ['codigo', 'nombre', 'ambito', 'grupo_contable', 'clasificacion', 'naturaleza', 'activa']],
        'contab-resultados' => ['Registro' => ['empresa_id', 'periodo', 'tipo_corte', 'marca_id', 'centro_costo_id'], 'Cuenta' => ['cuenta_contable', 'concepto_contable', 'clasificacion', 'fijo_variable', 'vinculada'], 'Importe' => ['importe_sin_igv']],
        'contab-balances' => ['Cuenta' => ['empresa_id', 'fecha_corte', 'cuenta_contable', 'concepto_contable', 'grupo_contable', 'naturaleza', 'vinculada', 'contraparte'], 'Saldo' => ['importe_saldo']],
        'tributos' => ['Obligación' => ['empresa_id', 'periodo', 'tipo_corte', 'tributo', 'estado_declaracion'], 'Importes (S/)' => ['base_imponible', 'determinado', 'credito_fiscal', 'pagado', 'multas_intereses', 'fraccionamiento'], 'Fechas' => ['fecha_vencimiento', 'fecha_presentacion']],
        'oportunidades-tributarias' => ['Oportunidad' => ['empresa_id', 'situacion', 'alternativa', 'sustento_normativo', 'requisitos'], 'Evaluación' => ['ahorro_estimado', 'riesgo', 'responsable', 'fecha_implementacion'], 'Aprobaciones' => ['validacion_contador', 'aprobacion_gerencial']],
        'reglas-tributarias' => ['Regla' => ['nombre', 'aplica_a', 'tasa', 'base', 'sustento_normativo'], 'Vigencia' => ['vigente_desde', 'vigente_hasta', 'validacion_contador']],
        'recomendaciones-tributarias' => ['Recomendación' => ['empresa_id', 'titulo', 'detalle', 'prioridad', 'estado_recomendacion', 'fecha_limite']],
        'legal' => ['Expediente' => ['codigo_expediente', 'empresa_id', 'tipo_caso', 'fecha', 'estado_expediente', 'responsable', 'abogado'], 'Seguimiento' => ['plazo', 'actuacion', 'estrategia'], 'Evaluación (profesional)' => ['probabilidad', 'impacto', 'provision_contable'], 'Cierre' => ['medidas', 'resultado']],
        'operaciones-vinculadas' => ['Operación' => ['periodo', 'fecha_documento', 'tipo', 'servicio', 'comprobante', 'contrato'], 'Empresas' => ['empresa_origen_id', 'empresa_destino_id'], 'Importes (S/)' => ['costo_real', 'base_imponible', 'igv', 'importe_registrado_receptora'], 'Control' => ['sustento_servicio', 'criterio_precio', 'referencia', 'estado_pago']],
        'rh-indicadores' => ['Indicadores del mes (%)' => ['empresa_id', 'periodo', 'ausentismo', 'rotacion']],
        'presupuestos' => ['Presupuesto' => ['empresa_id', 'periodo', 'ingresos_presupuestados', 'costos_presupuestados', 'gastos_presupuestados']],
        'riesgos' => ['Riesgo' => ['empresa_id', 'riesgo_identificado', 'departamento', 'categoria', 'causa'], 'Evaluación' => ['probabilidad_riesgo', 'impacto_riesgo', 'evidencia'], 'Tratamiento' => ['control_existente', 'accion_correctiva', 'responsable', 'fecha_limite', 'estado_riesgo', 'validacion_cumplimiento']],
        'procesos' => ['Proceso' => ['empresa_id', 'departamento', 'proceso', 'objetivo', 'responsable', 'participantes'], 'Flujo' => ['entradas', 'actividades', 'resultados', 'documentacion'], 'Control y mejora' => ['controles', 'indicadores', 'frecuencia', 'riesgos_asociados', 'tiempo_esperado', 'version', 'deficiencias']],
        'rh-obligaciones' => ['Caso' => ['empresa_id', 'fecha_corte', 'categoria', 'caso', 'descripcion', 'personas'], 'Importe y seguimiento' => ['monto', 'base_importe', 'vencimiento', 'prioridad', 'estado_caso', 'accion']],
    ];

    public static function seccion(string $recurso, string $clave): string
    {
        if (in_array($clave, ['sustento', 'observaciones'], true)) {
            return 'Sustento y observaciones';
        }
        foreach (self::SECCIONES[$recurso] ?? [] as $nombre => $claves) {
            if (in_array($clave, $claves, true)) {
                return $nombre;
            }
        }

        return 'Datos';
    }

    /** @return array<string, string> clave de campo => etiqueta (también la usan los mensajes de validación) */
    public static function etiquetas(): array
    {
        return self::ETIQUETAS;
    }

    public static function etiqueta(string $clave): string
    {
        return self::ETIQUETAS[$clave] ?? ucfirst(str_replace('_', ' ', $clave));
    }

    /** @return array<string, string> */
    public static function calculados(string $recurso): array
    {
        return self::CALCULADOS[$recurso] ?? [];
    }

    /** Orden de las secciones de un recurso, con «Datos» y «Sustento y observaciones» al final. */
    public static function ordenSecciones(string $recurso): array
    {
        return array_merge(array_keys(self::SECCIONES[$recurso] ?? []), ['Datos', 'Sustento y observaciones']);
    }
}

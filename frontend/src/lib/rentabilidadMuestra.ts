/**
 * DATOS DE MUESTRA del diseño "Zurzam — Identidad de marca" (pantallas 01 Inicio y 02 Rentabilidad).
 * No vienen del sistema ni de ninguna integración: son las cifras del diseño, en soles, noviembre 2026.
 * Cuando exista el backend de rentabilidad, estas pantallas deben leer de la API y este archivo se elimina.
 */

export type Tono = 'exito' | 'alerta' | 'error' | 'neutro'

const entero = new Intl.NumberFormat('es-PE', { maximumFractionDigits: 0 })
const decimal = new Intl.NumberFormat('es-PE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

/** Importe entero con "−" tipográfico para negativos, como el diseño. */
export const monto = (v: number) => (v < 0 ? '−' : '') + entero.format(Math.abs(v))
export const soles = (v: number) => `S/ ${monto(v)}`
export const miles = (v: number) => `S/ ${Math.round(v / 1000)}k`
export const porcentaje = (v: number) => (v < 0 ? '−' : '') + decimal.format(Math.abs(v)) + '%'
export const variacion = (v: number) => (v < 0 ? '−' : '+') + decimal.format(Math.abs(v)) + '%'
export const tonoVariacion = (v: number): Tono => (v < 0 ? 'error' : 'exito')

export interface EmpresaResumen {
  slug: string
  sigla: string
  nombre: string
  detalle: string
  ingresos: number
  costos: number
  /** null = falta el costo de personal: no se suma como cero y la utilidad queda incompleta. */
  personal: number | null
  utilidad: number | null
  margen: number | null
  vsMes: number | null
  vsAnio: number | null
}

export const GRUPO = {
  periodo: 'noviembre 2026',
  utilidad: 237800,
  vsMes: 8.4,
  vsAnio: 21.6,
  margen: 18.9,
  nota: 'No incluye Outsourcing Zurzam porque le falta el costo de personal.',
  ingresos: { monto: 1284500, vs: 5.1 },
  costos: { monto: 846200, vs: 3.8 },
  personal: { monto: 214800, vs: 1.2 },
  total: { ingresos: 1284500, costos: 846200, personal: 214800, utilidad: 237800, margen: 18.9, vsMes: 8.4, vsAnio: 21.6 },
}

export const EMPRESAS: EmpresaResumen[] = [
  { slug: 'livex-agency', sigla: 'LA', nombre: 'LIVEX AGENCY', detalle: 'Ecommerce · 4 marcas', ingresos: 612400, costos: 401300, personal: 78200, utilidad: 132900, margen: 21.7, vsMes: 6.2, vsAnio: 18.0 },
  { slug: 'overshark', sigla: 'OS', nombre: 'Overshark', detalle: 'Overshark Peru S.A.C.', ingresos: 284600, costos: 182100, personal: 31400, utilidad: 71100, margen: 25.0, vsMes: 9.8, vsAnio: 31.2 },
  { slug: 'bravos', sigla: 'BR', nombre: 'BRAVOS', detalle: 'Import Textl Maso E.I.R.L.', ingresos: 142300, costos: 98700, personal: 18900, utilidad: 24700, margen: 17.4, vsMes: -3.1, vsAnio: 4.5 },
  { slug: 'box-prime', sigla: 'BP', nombre: 'Box Prime', detalle: 'Importaciones Electrónicas del Perú S.A.C.', ingresos: 96800, costos: 71200, personal: 12600, utilidad: 13000, margen: 13.4, vsMes: 2.4, vsAnio: 9.0 },
  { slug: 'zazu', sigla: 'ZZ', nombre: 'ZAZU', detalle: 'Logística', ingresos: 118900, costos: 64500, personal: 58300, utilidad: -3900, margen: -3.3, vsMes: -12.5, vsAnio: -20.1 },
  { slug: 'outsourcing-zurzam', sigla: 'OZ', nombre: 'Outsourcing Zurzam', detalle: 'Outsourcing Zurzam SAC', ingresos: 29500, costos: 28400, personal: null, utilidad: null, margen: null, vsMes: null, vsAnio: null },
]

const ETIQUETA_GRAFICO: Record<string, string> = { 'LIVEX AGENCY': 'LIVEX', 'Outsourcing Zurzam': 'Outsourcing' }

/** Barras del gráfico "Ingresos vs. costos por empresa": nombre corto, ingresos y costos + personal. */
export const GRAFICO_EMPRESAS = EMPRESAS.map((e) => ({ nombre: ETIQUETA_GRAFICO[e.nombre] ?? e.nombre, ingresos: e.ingresos, costos: e.costos + (e.personal ?? 0), incompleto: e.personal === null }))

export interface AreaResumen {
  sigla: string
  nombre: string
  detalle: string
  ingresos: number | null
  costos: number | null
  personal: number
  gastos: number
  utilidad: number
  /** null en las áreas de soporte, que no generan ingresos propios. */
  margen: number | null
  vsMes: number
}

export interface EmpresaDetalle {
  slug: string
  nombre: string
  comparar: string
  kpis: { ingresos: KpiMuestra; costos: KpiMuestra; personal: KpiMuestra; utilidad: KpiMuestra & { margen: number } }
  areas: AreaResumen[]
  total: { ingresos: number; costos: number; personal: number; gastos: number; utilidad: number; margen: number; vsMes: number }
  utilidadMensual: { mes: string; valor: number; elegido?: boolean; comparacion?: boolean }[]
  composicion: { total: number; costos: number; personal: number; gastos: number }
  aviso: string
}

interface KpiMuestra { monto: number; vs: number; tono: Tono }

export const DETALLES: Record<string, EmpresaDetalle> = {
  'livex-agency': {
    slug: 'livex-agency',
    nombre: 'LIVEX AGENCY',
    comparar: 'octubre 2026',
    kpis: {
      ingresos: { monto: 612400, vs: 6.2, tono: 'exito' },
      costos: { monto: 334800, vs: 4.1, tono: 'alerta' },
      personal: { monto: 78200, vs: 0.8, tono: 'neutro' },
      utilidad: { monto: 132900, vs: 11.5, tono: 'exito', margen: 21.7 },
    },
    areas: [
      { sigla: 'VE', nombre: 'Ventas', detalle: 'Ecommerce de las 4 marcas', ingresos: 448200, costos: 236500, personal: 32100, gastos: 18400, utilidad: 161200, margen: 36.0, vsMes: 7.9 },
      { sigla: 'MK', nombre: 'Marketplace', detalle: 'Plataformas externas', ingresos: 164200, costos: 98300, personal: 9800, gastos: 6900, utilidad: 49200, margen: 30.0, vsMes: 12.3 },
      { sigla: 'MA', nombre: 'Marketing', detalle: 'Pauta en Meta Ads', ingresos: null, costos: null, personal: 14600, gastos: 32800, utilidad: -47400, margen: null, vsMes: -4.2 },
      { sigla: 'AC', nombre: 'Atención al cliente', detalle: 'Postventa y devoluciones', ingresos: null, costos: null, personal: 12300, gastos: 2100, utilidad: -14400, margen: null, vsMes: 1.0 },
      { sigla: 'AD', nombre: 'Administración', detalle: 'Oficina y servicios', ingresos: null, costos: null, personal: 9400, gastos: 6300, utilidad: -15700, margen: null, vsMes: -0.5 },
    ],
    total: { ingresos: 612400, costos: 334800, personal: 78200, gastos: 66500, utilidad: 132900, margen: 21.7, vsMes: 11.5 },
    utilidadMensual: [
      { mes: 'Jun', valor: 98000 },
      { mes: 'Jul', valor: 104000 },
      { mes: 'Ago', valor: 111000 },
      { mes: 'Set', valor: 108000 },
      { mes: 'Oct', valor: 119000, comparacion: true },
      { mes: 'Nov', valor: 133000, elegido: true },
    ],
    composicion: { total: 479500, costos: 334800, personal: 78200, gastos: 66500 },
    aviso: 'Marketing es el área de soporte que más cuesta: 41% de los gastos.',
  },
}

import { useEffect, useState } from 'react'
import { api } from '@/lib/api'

const entero = new Intl.NumberFormat('es-PE', { maximumFractionDigits: 0 })
const decimal = new Intl.NumberFormat('es-PE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

export type Tono = 'exito' | 'alerta' | 'error' | 'neutro'

/** Importe entero con "−" tipográfico para negativos, como el diseño. */
/** Un valor que no se puede calcular (null) se muestra como «—», nunca como cero. */
export const monto = (v: number | null) => (v === null ? '—' : (v < 0 ? '−' : '') + entero.format(Math.abs(v)))
export const soles = (v: number | null) => (v === null ? '—' : `S/ ${monto(v)}`)
export const miles = (v: number | null) => v === null ? '' : `${v < 0 ? '−' : ''}S/ ${Math.abs(Math.round(v / 1000))}k`
export const porcentaje = (v: number) => (v < 0 ? '−' : '') + decimal.format(Math.abs(v)) + '%'
export const variacion = (v: number) => (v < 0 ? '−' : '+') + decimal.format(Math.abs(v)) + '%'
export const tonoVariacion = (v: number): Tono => (v < 0 ? 'error' : 'exito')

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']
/** «2026-11» → «Noviembre 2026» (o «noviembre 2026» en minúsculas). */
export function etiquetaPeriodo(p: string, minusculas = false) {
  const [a, m] = p.split('-')
  const t = `${MESES[Number(m) - 1] ?? m} ${a}`
  return minusculas ? t : t.charAt(0).toUpperCase() + t.slice(1)
}
export const mesCorto = (p: string) => (MESES[Number(p.split('-')[1]) - 1] ?? '').slice(0, 3).replace(/^./, (c) => c.toUpperCase())

/** Iniciales de dos letras para el recuadro de una empresa o un área. */
export const siglas = (nombre: string) => nombre.split(/\s+/).filter(Boolean).slice(0, 2).map((x) => x[0]).join('').toUpperCase()

export interface Opciones { empresas: { id: number; nombre: string }[]; areas: { id: number; nombre: string }[]; periodos: string[] }
export type EstadoDatos = 'Sin datos' | 'Preliminar' | 'Revisado' | 'Cerrado'

export interface FilaEmpresa {
  id: number; nombre: string; detalle: string | null; estado: EstadoDatos; incompleto: boolean
  ingresos: number; costos: number; personal: number; utilidad: number | null; margen: number | null; vs_mes: number | null; vs_anio: number | null
}
export interface RentabilidadGrupoDatos {
  periodo: string; periodo_mes: string; periodo_anio: string; hay_datos: boolean; estado: EstadoDatos
  utilidad: { valor: number | null; vs_mes: number | null; vs_anio: number | null }; margen: number | null; incompletas: string[]
  ingresos: { valor: number; vs_mes: number | null }; costos: { valor: number; vs_mes: number | null }; personal: { valor: number; vs_mes: number | null }
  eliminaciones: { ingresos: number; costos: number }
  empresas: FilaEmpresa[]
  sin_datos: string[]
  total: { ingresos: number; costos: number; personal: number | null; utilidad: number | null; margen: number | null; vs_mes: number | null; vs_anio: number | null }
  opciones: Opciones
}

export interface FilaArea {
  id: number | null; nombre: string; soporte: boolean
  ingresos: number; costos_directos: number; personal: number; gastos: number; costos: number; utilidad: number; margen: number | null; vs: number | null
}
export interface RentabilidadEmpresaDatos {
  empresa: { id: number; nombre: string; detalle: string | null }; periodo: string; comparar: string; estado: EstadoDatos; hay_datos: boolean; incompleto: boolean
  kpis: { ingresos: Kpi; costos_directos: Kpi; personal: Kpi; utilidad: Kpi & { margen: number | null } }
  areas: FilaArea[]
  total: { ingresos: number; costos_directos: number; personal: number; gastos: number; utilidad: number | null; margen: number | null; vs: number | null }
  serie: { periodo: string; utilidad: number | null; rol: 'elegido' | 'comparacion' | 'otro' }[]
  composicion: { total: number; costos_directos: Parte; personal: Parte; gastos: Parte }
  opciones: Opciones
}
interface Kpi { valor: number | null; vs: number | null }
interface Parte { monto: number; porcentaje: number | null }

/** Descarga una tabla como CSV (con BOM para que Excel respete los acentos). */
export function descargarCsv(nombre: string, filas: (string | number | null)[][]) {
  const celda = (v: string | number | null) => `"${String(v ?? '').replace(/"/g, '""')}"`
  const blob = new Blob(['\uFEFF' + filas.map((f) => f.map(celda).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `${nombre}.csv`
  a.click()
  URL.revokeObjectURL(url)
}

/** Carga una ruta de la API y vuelve a pedirla cuando cambia. Conserva lo anterior mientras llega lo nuevo. */
export function useCarga<T>(ruta: string) {
  const [datos, setDatos] = useState<T | null>(null)
  const [error, setError] = useState('')
  const [cargando, setCargando] = useState(true)
  useEffect(() => {
    let vigente = true
    setCargando(true)
    api<T>(ruta)
      .then((d) => { if (vigente) { setDatos(d); setError('') } })
      .catch((e: Error) => { if (vigente) setError(e.message) })
      .finally(() => { if (vigente) setCargando(false) })
    return () => { vigente = false }
  }, [ruta])
  return { datos, error, cargando }
}

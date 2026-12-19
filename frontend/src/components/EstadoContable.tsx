import { cn } from '@/lib/utils'

export type EstadoContable = 'Revisado' | 'Preliminar' | 'Cerrado' | 'Sin datos'

const COLOR: Record<EstadoContable, string> = { Revisado: 'bg-emerald-100 text-emerald-800', Preliminar: 'bg-amber-100 text-amber-800', Cerrado: 'bg-blue-100 text-blue-800', 'Sin datos': 'bg-slate-100 text-slate-600' }
const num = new Intl.NumberFormat('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** Importe en soles con el signo delante: –S/ 1,200.00. */
export const soles = (v: number) => `${v < 0 ? '–' : ''}S/ ${num.format(Math.abs(v))}`

/** Qué tan firme es la información de una columna: sin datos, preliminar (hay registros sin validar), revisado o cerrado. */
export function EtiquetaEstado({ e }: { e: EstadoContable }) {
  return <span className={cn('mt-1 inline-block rounded-full px-2 py-0.5 text-[11px] font-medium normal-case', COLOR[e])}>{e}</span>
}

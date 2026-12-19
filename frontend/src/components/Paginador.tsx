import { Boton } from '@/components/ui'

/** Pie de paginación de los listados: el servidor entrega 15 por página y aquí solo se navega. */
export function Paginador({ actual, ultima, total, desde, hasta, cargando, onCambio }: { actual: number; ultima: number; total: number; desde: number | null; hasta: number | null; cargando?: boolean; onCambio: (p: number) => void }) {
  if (ultima <= 1) return null
  return (
    <div className="no-print flex items-center justify-end gap-2 text-xs">
      <span className="mr-auto text-slate-400">Mostrando {desde}–{hasta} de {total}</span>
      <Boton variante="borde" className="px-3 py-1.5 text-xs" disabled={actual <= 1 || cargando} onClick={() => onCambio(actual - 1)}>Anterior</Boton>
      <span className="rounded-lg bg-marino-950 px-2.5 py-1.5 font-semibold text-white">{actual}</span><span className="text-slate-400">de {ultima}</span>
      <Boton variante="borde" className="px-3 py-1.5 text-xs" disabled={actual >= ultima || cargando} onClick={() => onCambio(actual + 1)}>Siguiente</Boton>
    </div>
  )
}

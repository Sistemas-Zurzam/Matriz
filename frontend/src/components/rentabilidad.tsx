import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'
import type { Tono } from '@/lib/rentabilidad'
import iconoChevronAbajo from '@/assets/icons/chevron-abajo.svg'
import puntoExito from '@/assets/icons/punto-exito.svg'
import puntoAlerta from '@/assets/icons/punto-alerta.svg'
import puntoError from '@/assets/icons/punto-error.svg'
import puntoNeutro from '@/assets/icons/punto-neutro.svg'

const TONOS: Record<Tono, string> = {
  exito: 'bg-exito/12 text-exito',
  alerta: 'bg-alerta/12 text-alerta',
  error: 'bg-error/12 text-error',
  neutro: 'bg-slate-600/12 text-slate-600',
}
const PUNTOS: Record<Tono, string> = { exito: puntoExito, alerta: puntoAlerta, error: puntoError, neutro: puntoNeutro }

/** Etiqueta en píldora del diseño (variación, estado). */
export function Insignia({ tono = 'exito', punto = false, children, className }: { tono?: Tono; punto?: boolean; children: ReactNode; className?: string }) {
  return (
    <span className={cn('inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs leading-4 font-semibold whitespace-nowrap', TONOS[tono], className)}>
      {punto && <img src={PUNTOS[tono]} alt="" className="size-1.5" />}
      {children}
    </span>
  )
}

/** Filtro en píldora: ícono, etiqueta pequeña, valor y flecha. */
export function Filtro({ icono, etiqueta, valor, opciones, onChange }: { icono: string | ReactNode; etiqueta: string; valor: string; opciones: { valor: string; texto: string }[]; onChange: (v: string) => void }) {
  const actual = opciones.find((o) => o.valor === valor)?.texto ?? valor
  return (
    <label className="relative flex shrink-0 cursor-pointer items-center gap-2.5 rounded-full border border-slate-200 bg-white px-3.5 py-2 text-left max-md:px-3 max-md:py-2.5 transition focus-within:border-azul-600 hover:border-slate-400">
      <span className="max-md:hidden">{typeof icono === 'string' ? <img src={icono} alt="" className="size-[18px]" /> : icono}</span>
      <span className="flex flex-col">
        <span className="text-[11px] leading-4 font-semibold tracking-[0.08em] text-slate-400 uppercase max-md:hidden">{etiqueta}</span>
        <span className="max-w-48 truncate text-sm leading-5 font-semibold text-marino-950">{actual}</span>
      </span>
      <img src={iconoChevronAbajo} alt="" className="size-4" />
      <select aria-label={etiqueta} value={valor} onChange={(e) => onChange(e.target.value)} className="absolute inset-0 size-full cursor-pointer opacity-0">
        {opciones.map((o) => <option key={o.valor} value={o.valor}>{o.texto}</option>)}
      </select>
    </label>
  )
}

/** Tarjeta blanca con cabecera (título, subtítulo y algo a la derecha). */
export function Tarjeta({ titulo, subtitulo, derecha, children, className }: { titulo: string; subtitulo?: string; derecha?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section aria-label={titulo} className={cn('flex flex-col gap-5 rounded-[20px] border border-slate-100 bg-white p-6', className)}>
      <div className="flex items-center gap-3">
        <div className="mr-auto min-w-0">
          <h2 className="text-lg leading-7">{titulo}</h2>
          {subtitulo && <p className="text-[13px] leading-5 text-slate-400">{subtitulo}</p>}
        </div>
        {derecha}
      </div>
      {children}
    </section>
  )
}

export function Avatar({ sigla, tono }: { sigla: string; tono?: 'alerta' }) {
  return (
    <span className={cn('grid size-[34px] shrink-0 place-items-center rounded-[10px] text-[11px] leading-4 font-bold', tono === 'alerta' ? 'bg-slate-100 text-alerta' : 'bg-azul-50 text-azul-600')} aria-hidden>
      {sigla}
    </span>
  )
}

/** Nombre y detalle de una fila (empresa o área). */
export function Nombre({ titulo, detalle }: { titulo: string; detalle?: string }) {
  return (
    <span className="min-w-0 flex-1">
      <span className="block truncate text-[13px] leading-5 font-semibold text-marino-950">{titulo}</span>
      {detalle && <span className="block truncate text-[11px] leading-4 text-slate-400">{detalle}</span>}
    </span>
  )
}

/** Cabecera de columna: fila gris suave, 11 px en mayúsculas. */
export function Cabecera({ columnas, plantilla }: { columnas: string[]; plantilla: string }) {
  return (
    <div role="row" className="grid items-center gap-4 rounded-[10px] bg-slate-50 px-4 py-2.5" style={{ gridTemplateColumns: plantilla }}>
      {columnas.map((c, i) => (
        <div key={i} role="columnheader" className={cn('text-[11px] leading-4 font-semibold tracking-[0.04em] text-slate-400 uppercase', i > 0 && 'text-right')}>{c || <span className="sr-only">Acciones</span>}</div>
      ))}
    </div>
  )
}

export function Fila({ plantilla, children, total }: { plantilla: string; children: ReactNode; total?: boolean }) {
  return (
    <div role="row" className={cn('grid items-center gap-4 border-b border-slate-100 px-4 py-3', total && 'rounded-[10px] bg-azul-50')} style={{ gridTemplateColumns: plantilla }}>
      {children}
    </div>
  )
}

/** Celda numérica alineada a la derecha. */
export function Celda({ children, fuerte, tono, className }: { children: ReactNode; fuerte?: boolean; tono?: 'error' | 'alerta' | 'suave'; className?: string }) {
  return (
    <div role="cell" className={cn('flex justify-end text-[13px] leading-5 whitespace-nowrap tabular-nums', fuerte ? 'font-semibold text-marino-950' : 'text-slate-800', tono === 'error' && 'text-error', tono === 'alerta' && 'text-alerta', tono === 'suave' && 'text-slate-400', className)}>
      {children}
    </div>
  )
}

/** Tarjeta KPI del diseño: chip con ícono, título, valor grande y un pie (variación o nota). Si recibe `onClick` es un botón. */
export function TarjetaKpi({ icono, titulo, valor, pie, nota, aviso, onClick, activo, tonoValor, className }: {
  icono: ReactNode; titulo: string; valor: string; pie?: ReactNode; nota?: string; aviso?: string
  onClick?: () => void; activo?: boolean; tonoValor?: 'error'; className?: string
}) {
  const cuerpo = (
    <>
      <div className="flex w-full items-center gap-2.5">
        <span className="grid size-[34px] shrink-0 place-items-center rounded-[10px] bg-azul-50">{icono}</span>
        <span className="text-sm leading-5 font-medium text-slate-600">{titulo}</span>
      </div>
      <div className={cn('text-[22px] leading-8 font-semibold tracking-[-0.01em] whitespace-nowrap tabular-nums md:text-[28px] md:leading-10', tonoValor === 'error' ? 'text-error' : 'text-marino-950')}>{valor}</div>
      {(pie || nota || aviso) && (
        <div className="flex flex-col gap-1">
          {pie}
          {nota && <div className="text-xs leading-4 text-slate-400">{nota}</div>}
          {aviso && <div className="text-xs leading-4 text-amber-700">{aviso}</div>}
        </div>
      )}
    </>
  )
  const base = cn('flex min-w-0 flex-col items-start gap-3 rounded-[20px] border border-slate-100 bg-white p-5 text-left', className)
  return onClick
    ? <button type="button" onClick={onClick} aria-pressed={activo} className={cn(base, 'transition hover:border-azul-600/40', activo && 'border-azul-600 ring-2 ring-azul-600/15')}>{cuerpo}</button>
    : <div className={base}>{cuerpo}</div>
}

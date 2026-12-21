import { MoreHorizontal } from 'lucide-react'
import { useEffect, useRef, useState, type ButtonHTMLAttributes, type InputHTMLAttributes, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { cn } from '@/lib/utils'

export function Boton({ variante = 'primario', className, ...p }: ButtonHTMLAttributes<HTMLButtonElement> & { variante?: 'primario' | 'borde' | 'peligro' }) {
  return (
    <button
      {...p}
      className={cn(
        'rounded-full px-4 py-2.5 text-sm leading-5 font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed',
        variante === 'primario' && 'border border-transparent bg-azul-600 text-white hover:bg-[#0e4d8c]',
        variante === 'borde' && 'border border-slate-200 bg-white text-marino-950 hover:border-slate-400 hover:bg-slate-50',
        variante === 'peligro' && 'border border-slate-200 bg-white text-error hover:border-error hover:bg-red-50',
        className,
      )}
    />
  )
}

/** Encabezado de página del diseño: etiqueta azul, título, subtítulo y acciones a la derecha. */
export function EncabezadoPagina({ eyebrow, titulo, subtitulo, children }: { eyebrow: string; titulo: string; subtitulo?: string; children?: ReactNode }) {
  return (
    <header className="flex flex-wrap items-end gap-4">
      <div className="mr-auto flex min-w-0 flex-col gap-1.5">
        <div className="text-xs leading-4 font-semibold tracking-[0.06em] text-azul-600 uppercase">{eyebrow}</div>
        <h1>{titulo}</h1>
        {subtitulo && <p className="text-sm leading-5 text-slate-600">{subtitulo}</p>}
      </div>
      {children && <div className="acciones-pagina flex w-full flex-wrap items-center gap-2.5 md:w-auto">{children}</div>}
    </header>
  )
}

/** Pestañas en píldora (control segmentado). */
export function Pestanas<T extends string>({ valor, opciones, onChange, etiqueta }: { valor: T; opciones: [T, string][]; onChange: (v: T) => void; etiqueta: string }) {
  return (
    <div role="tablist" aria-label={etiqueta} className="no-print flex w-full max-w-full gap-1 overflow-x-auto rounded-full bg-slate-100 p-1 md:inline-flex md:w-auto">
      {opciones.map(([k, t]) => (
        <button key={k} type="button" role="tab" aria-selected={valor === k} onClick={() => onChange(k)}
          className={cn('max-md:flex-1 shrink-0 rounded-full px-3.5 py-1.5 text-[13px] leading-5 whitespace-nowrap transition', valor === k ? 'bg-white font-semibold text-marino-950' : 'font-medium text-slate-600 hover:text-marino-950')}>{t}</button>
      ))}
    </div>
  )
}

export function Campo({ etiqueta, id, ...p }: InputHTMLAttributes<HTMLInputElement> & { etiqueta: string; id: string }) {
  return (
    <label htmlFor={id} className="block text-sm">
      <span className="mb-1 block font-medium text-slate-600">{etiqueta}</span>
      <input id={id} {...p} className="w-full rounded-[10px] border border-slate-200 px-3 py-2 outline-none focus:border-azul-600 focus:ring-1 focus:ring-azul-600" />
    </label>
  )
}

export function Aviso({ tipo = 'error', children }: { tipo?: 'error' | 'ok' | 'info'; children: ReactNode }) {
  const c = { error: 'border-red-300 bg-red-50 text-red-800', ok: 'border-emerald-300 bg-emerald-50 text-emerald-800', info: 'border-blue-300 bg-blue-50 text-blue-800' }[tipo]
  return <div role={tipo === 'error' ? 'alert' : 'status'} className={cn('rounded-md border px-3 py-2 text-sm', c)}>{children}</div>
}


/**
 * Menú de acciones «⋯» de una fila. Se abre con clic, Enter o Espacio; flechas para moverse, Esc para cerrar.
 * Se dibuja fuera de la tabla (posición fija) para que el desplazamiento horizontal no lo corte.
 */
export function MenuAcciones({ etiqueta, children }: { etiqueta: string; children: ReactNode }) {
  const [pos, setPos] = useState<{ top: number; right: number } | null>(null)
  const boton = useRef<HTMLButtonElement>(null)
  const menu = useRef<HTMLDivElement>(null)
  const abierto = pos !== null
  const cerrar = (foco = true) => { setPos(null); if (foco) boton.current?.focus() }
  useEffect(() => {
    if (!abierto) return
    const fuera = (e: MouseEvent) => { if (!menu.current?.contains(e.target as Node) && !boton.current?.contains(e.target as Node)) setPos(null) }
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { e.stopPropagation(); cerrar() }
      if (e.key === 'Tab') setPos(null)
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault()
        const items = [...(menu.current?.querySelectorAll<HTMLElement>('[role=menuitem]') ?? [])]
        const i = items.indexOf(document.activeElement as HTMLElement)
        items[e.key === 'ArrowDown' ? (i + 1) % items.length : (i - 1 + items.length) % items.length]?.focus()
      }
    }
    // Si la página o la tabla se desplazan, el menú sigue al botón en vez de cerrarse.
    const mover = () => { const r = boton.current?.getBoundingClientRect(); if (r) setPos({ top: r.bottom + 6, right: window.innerWidth - r.right }) }
    document.addEventListener('mousedown', fuera); document.addEventListener('keydown', tecla); window.addEventListener('resize', mover); window.addEventListener('scroll', mover, true)
    requestAnimationFrame(() => menu.current?.querySelector<HTMLElement>('[role=menuitem]')?.focus())
    return () => { document.removeEventListener('mousedown', fuera); document.removeEventListener('keydown', tecla); window.removeEventListener('resize', mover); window.removeEventListener('scroll', mover, true) }
  }, [abierto])
  const abrir = () => { const r = boton.current?.getBoundingClientRect(); if (r) setPos({ top: r.bottom + 6, right: window.innerWidth - r.right }) }
  return (
    <>
      <button ref={boton} type="button" aria-haspopup="menu" aria-expanded={abierto} aria-label={etiqueta} title={etiqueta} onClick={() => (pos ? cerrar(false) : abrir())}
        className="grid size-11 place-items-center rounded-full border-[1.5px] border-borde-campo bg-white text-marino-950 transition hover:bg-slate-50">
        <MoreHorizontal size={20} aria-hidden />
      </button>
      {pos && createPortal(
        <div ref={menu} role="menu" aria-label={etiqueta} style={{ top: pos.top, right: pos.right }} onClick={(e) => { if ((e.target as HTMLElement).closest('[role=menuitem]')) cerrar() }}
          className="fixed z-[70] min-w-60 rounded-[14px] border border-slate-200 bg-white p-1.5 shadow-[0_12px_32px_rgba(3,18,36,0.18)]">
          {children}
        </div>, document.body)}
    </>
  )
}

/** Opción del menú de acciones. */
export function ItemMenu({ onClick, peligro, icono, children }: { onClick: () => void; peligro?: boolean; icono?: ReactNode; children: ReactNode }) {
  return (
    <button type="button" role="menuitem" onClick={onClick}
      className={cn('flex min-h-11 w-full items-center gap-2.5 rounded-[10px] px-3 text-left text-sm font-medium transition hover:bg-slate-50 focus-visible:bg-slate-50', peligro ? 'text-error' : 'text-marino-950')}>
      {icono}{children}
    </button>
  )
}

/** Estado vacío: dice qué pasa, qué hacer y ofrece el botón para hacerlo. Nunca una tabla en blanco. */
export function EstadoVacio({ icono, titulo, texto, children }: { icono: ReactNode; titulo: string; texto: string; children?: ReactNode }) {
  return (
    <div role="status" className="mx-auto flex max-w-xl flex-col items-center gap-3 px-4 py-10 text-center">
      <span className="grid size-16 place-items-center rounded-full bg-azul-50 text-azul-600" aria-hidden>{icono}</span>
      <p className="font-titulo text-xl leading-7 font-bold text-marino-950">{titulo}</p>
      <p className="text-base leading-6 text-slate-600">{texto}</p>
      {children && <div className="mt-2 flex flex-wrap justify-center gap-3">{children}</div>}
    </div>
  )
}

export const RECURSOS: Record<string, string> = {
  empresas: 'Empresas',
  cuentas: 'Cuentas',
  bancos: 'Bancos y caja',
  deudas: 'Préstamos',
  'cobros-pagos': 'Por cobrar y pagar',
  flujos: 'Ingresos y egresos',
  'transferencias-internas': 'Transferencias internas',
  dotacion: 'Dotación y costo de personal',
  'rh-obligaciones': 'Obligaciones laborales',
  'rh-indicadores': 'Ausentismo y rotación',
  'contab-resultados': 'Registro de resultados',
  'contab-balances': 'Registro de balance',
  'plan-cuentas': 'Plan de cuentas',
  tributos: 'Obligaciones tributarias', legal: 'Expedientes y contingencias', riesgos: 'Matriz de riesgos', procesos: 'Catálogo de procesos', presupuestos: 'Presupuestos por empresa y periodo', 'operaciones-vinculadas': 'Operaciones vinculadas', 'oportunidades-tributarias': 'Oportunidades de ahorro legal', 'reglas-tributarias': 'Reglas tributarias', 'recomendaciones-tributarias': 'Recomendaciones del contador',
}

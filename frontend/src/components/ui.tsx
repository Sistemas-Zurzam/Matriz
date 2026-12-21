import type { ButtonHTMLAttributes, InputHTMLAttributes, ReactNode } from 'react'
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
  'contab-resultados': 'Registro de resultados',
  'contab-balances': 'Registro de balance',
  'plan-cuentas': 'Plan de cuentas',
  tributos: 'Obligaciones tributarias', legal: 'Expedientes y contingencias', riesgos: 'Matriz de riesgos', procesos: 'Catálogo de procesos', presupuestos: 'Presupuestos por empresa y periodo', 'operaciones-vinculadas': 'Operaciones vinculadas', 'oportunidades-tributarias': 'Oportunidades de ahorro legal', 'reglas-tributarias': 'Reglas tributarias', 'recomendaciones-tributarias': 'Recomendaciones del contador',
}

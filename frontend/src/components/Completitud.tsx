import { Check, Circle } from 'lucide-react'
import { completitud, nivel } from '@/lib/completitud'
import type { Fila } from '@/lib/api'

/** Barra compacta para las tarjetas. */
export function BarraCompletitud({ empresa, socios }: { empresa: Fila; socios: Fila[] }) {
  const c = completitud(empresa, socios)
  const n = nivel(c.porcentaje)
  return (
    <div title={c.faltan.length ? `Falta: ${c.faltan.map((x) => x.etiqueta).join('; ')}` : 'Ficha completa'}>
      <div className="mb-1 flex items-center justify-between text-xs">
        <span className="text-slate-500">Ficha completa al</span>
        <span className={`font-semibold tabular-nums ${n.texto}`}>{c.porcentaje} %</span>
      </div>
      <div className="h-1.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={c.porcentaje} aria-valuemin={0} aria-valuemax={100} aria-label="Completitud de la ficha">
        <div className={`h-full rounded-full ${n.barra}`} style={{ width: `${c.porcentaje}%` }} />
      </div>
      <div className="mt-1 text-xs text-slate-500">{c.faltan.length ? `Falta ${c.faltan.length}: ${c.faltan.slice(0, 2).map((x) => x.etiqueta.replace(/ \(.*/, '')).join(', ')}${c.faltan.length > 2 ? '…' : ''}` : 'Sin pendientes'}</div>
    </div>
  )
}

/** Detalle con la lista de criterios, para la ficha completa. */
export function PanelCompletitud({ empresa, socios }: { empresa: Fila; socios: Fila[] }) {
  const c = completitud(empresa, socios)
  const n = nivel(c.porcentaje)
  return (
    <div className="rounded-lg border border-slate-200 p-4">
      <div className="mb-3 flex items-center gap-3">
        <span className={`text-2xl font-semibold tabular-nums ${n.texto}`}>{c.porcentaje} %</span>
        <div className="flex-1"><div className="h-2 overflow-hidden rounded-full bg-slate-100"><div className={`h-full rounded-full ${n.barra}`} style={{ width: `${c.porcentaje}%` }} /></div></div>
      </div>
      <ul className="grid gap-x-6 gap-y-1.5 text-sm sm:grid-cols-2">
        {c.criterios.map((x) => (
          <li key={x.clave} className={`flex items-start gap-2 ${x.ok ? 'text-slate-600' : 'font-medium text-slate-900'}`}>
            {x.ok ? <Check size={15} className="mt-0.5 shrink-0 text-emerald-600" /> : <Circle size={15} className="mt-0.5 shrink-0 text-amber-500" />}
            {x.etiqueta}
          </li>
        ))}
      </ul>
    </div>
  )
}

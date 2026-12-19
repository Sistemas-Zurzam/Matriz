import { Check } from 'lucide-react'
import { cn } from '@/lib/utils'

const ETAPAS = ['Registrado', 'En revisión', 'Aprobado', 'Validado', 'Cerrado']

/** Avance del registro: lo registra el área, otra persona lo revisa y aprueba, Gerencia lo valida y se cierra. «Observado» vuelve a quien registró. */
export function Etapas({ estado }: { estado: string }) {
  const observado = estado === 'Observado'
  const actual = observado ? 0 : Math.max(0, ETAPAS.indexOf(estado))
  return (
    <ol className="flex flex-wrap items-center gap-x-5 gap-y-1 text-xs" aria-label="Etapas del registro">
      {ETAPAS.map((e, i) => {
        const hecha = i < actual || (i === actual && e === 'Cerrado')
        return (
          <li key={e} className={cn('flex items-center gap-1.5', i === actual ? 'font-semibold text-slate-900' : hecha ? 'text-emerald-700' : 'text-slate-400')} aria-current={i === actual ? 'step' : undefined}>
            <span className={cn('grid h-[18px] w-[18px] place-items-center rounded-full border text-[10px]', hecha ? 'border-emerald-600 bg-emerald-50 text-emerald-700' : i === actual ? 'border-corp bg-corp text-white' : 'border-slate-200')}>
              {hecha ? <Check size={11} strokeWidth={3} /> : i + 1}
            </span>
            {e}
          </li>
        )
      })}
      {observado && <li className="rounded-full bg-red-100 px-2.5 py-0.5 font-semibold text-red-800">Observado: debe corregirse</li>}
    </ol>
  )
}

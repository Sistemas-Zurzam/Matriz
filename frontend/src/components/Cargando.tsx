import { useSyncExternalStore } from 'react'
import { peticionesEnCurso, suscribirCarga } from '@/lib/api'
import { cn } from '@/lib/utils'

/** Giro de carga para listados y paneles que aún no tienen datos. */
export function Spinner({ texto = 'Cargando…', className }: { texto?: string; className?: string }) {
  return (
    <div role="status" className={cn('flex items-center justify-center gap-3 p-8 text-sm text-slate-500', className)}>
      <svg className="size-5 animate-spin text-corp" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="3" className="opacity-20" /><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" strokeWidth="3" strokeLinecap="round" /></svg>
      {texto}
    </div>
  )
}

/** Barra fina en la parte superior que aparece mientras haya cualquier consulta al servidor en curso. */
export function BarraCarga() {
  const n = useSyncExternalStore(suscribirCarga, peticionesEnCurso)
  if (n === 0) return null
  return (
    <div role="progressbar" aria-label="Cargando datos" className="fixed inset-x-0 top-0 z-50 h-1 overflow-hidden bg-corp/15">
      <div className="barra-carga h-full w-1/3 rounded-full bg-corp" />
    </div>
  )
}

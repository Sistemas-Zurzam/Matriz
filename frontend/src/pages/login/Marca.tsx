import { cn } from '@/lib/utils'
import logoZurzam from '@/assets/logo-zurzam-negativo.svg'

export function Marca({ claro = false }: { claro?: boolean }) {
  return (
    <div className={cn('flex flex-col gap-1', claro ? 'text-white' : 'text-marino-900')}>
      <img src={logoZurzam} alt="Zurzam" width={108} height={74} className={cn('h-[74px] w-[108px]', !claro && 'invert')} />
      <div className={cn('text-xs', claro ? 'text-azul-200' : 'text-slate-500')}>Gestión y Control Corporativo</div>
    </div>
  )
}

export const AVISO = 'Acceso restringido. Toda la actividad queda registrada.'

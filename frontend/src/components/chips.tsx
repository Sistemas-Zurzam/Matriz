import { cn } from '@/lib/utils'

const VERDE = ['Activo', 'Validado', 'Al día', 'Atendido', 'Confirmado', 'Cierre real', 'Natural', 'Habido', 'Operativa']
const AMBAR = ['Por verificar', 'Registrado', 'Pendiente', 'Parcial', 'Estimado', 'En revisión', 'En proceso', 'Real parcial', 'Media', 'Por determinar', 'Alta', 'Refinanciado', 'En implementación', 'Subsanado']
const AZUL = ['Aprobado', 'Cerrado', 'Con evidencia', 'Cerrada', 'En ejecución']
const ROJO = ['Observado', 'Abierta', 'Baja', 'Atrasado', 'En disputa', 'Crítica', 'Suspensión temporal', 'No habido', 'No hallado', 'Inactiva', 'Vencido']

/** Etiqueta de color para valores de estado; lo desconocido va en gris, nunca en verde. */
export function Chip({ valor, etiqueta }: { valor: string; etiqueta?: string }) {
  const c = VERDE.includes(valor) ? 'bg-exito/12 text-exito' : AZUL.includes(valor) ? 'bg-azul-600/10 text-azul-600' : AMBAR.includes(valor) ? 'bg-alerta/12 text-amber-700' : ROJO.includes(valor) ? 'bg-error/12 text-error' : 'bg-slate-600/12 text-slate-600'
  return <span className={cn('inline-block rounded-full px-2.5 py-1 text-xs leading-4 font-semibold whitespace-nowrap', c)}>{etiqueta ?? valor}</span>
}

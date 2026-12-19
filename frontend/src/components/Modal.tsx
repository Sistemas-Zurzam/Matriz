import { X } from 'lucide-react'
import { useEffect, useId, useRef, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { cn } from '@/lib/utils'

/**
 * Ventana corporativa: franja azul, cabecera con título y subtítulo, cuerpo con desplazamiento
 * y pie fijo para las acciones. Se cierra con la X o con Esc (si se permite).
 */
export function Modal({ eyebrow, titulo, subtitulo, onClose, cerrarConEsc = true, pie, ancho = 'max-w-4xl', children }: {
  eyebrow?: string; titulo: string; subtitulo?: ReactNode; onClose: () => void; cerrarConEsc?: boolean; pie?: ReactNode; ancho?: string; children: ReactNode
}) {
  const id = useId()
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    ref.current?.focus()
    const alto = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const tecla = (e: KeyboardEvent) => { if (e.key === 'Escape' && cerrarConEsc) onClose() }
    window.addEventListener('keydown', tecla)
    return () => { window.removeEventListener('keydown', tecla); document.body.style.overflow = alto }
  }, [cerrarConEsc, onClose])

  return createPortal(
    <div className="modal-raiz fixed inset-0 z-20 flex items-center justify-center bg-marino-950/60 p-4 backdrop-blur-[2px]">
      <div ref={ref} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby={id} className={cn('modal-panel flex max-h-[calc(100vh-2rem)] w-full flex-col overflow-hidden rounded-[20px] bg-white shadow-2xl outline-none', ancho)}>
        <header className="modal-cabecera flex shrink-0 items-start gap-4 border-b border-slate-100 px-6 py-5">
          <div className="min-w-0 flex-1">
            {eyebrow && <div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">{eyebrow}</div>}
            <h2 id={id} className="truncate text-lg leading-7 font-semibold text-marino-950">{titulo}</h2>
            {subtitulo && <div className="mt-0.5 text-sm text-slate-500">{subtitulo}</div>}
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar" className="no-print grid h-8 w-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700"><X size={18} /></button>
        </header>
        <div className="modal-cuerpo min-h-0 flex-1 overflow-y-auto px-6 py-5">{children}</div>
        {pie && <footer className="no-print flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">{pie}</footer>}
      </div>
    </div>,
    document.body,
  )
}

/** Título de sección dentro de un formulario o ficha. */
export function Seccion({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section className="mb-6 last:mb-0">
      <h3 className="mb-3 flex items-center gap-3 text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase after:h-px after:flex-1 after:bg-slate-200">{titulo}</h3>
      {children}
    </section>
  )
}

import { useEffect, useId, useRef, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { cn } from '@/lib/utils'
import iconoCerrar from '@/assets/icons/cerrar.svg'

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
    const previo = document.activeElement as HTMLElement | null
    ref.current?.focus()
    const alto = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && cerrarConEsc) { onClose(); return }
      // El foco no sale de la ventana: Tab y Mayús+Tab dan la vuelta entre sus controles.
      if (e.key !== 'Tab' || !ref.current) return
      const f = [...ref.current.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')].filter((x) => x.offsetParent !== null || x === document.activeElement)
      if (!f.length) { e.preventDefault(); return }
      const primero = f[0], ultimo = f[f.length - 1]
      if (e.shiftKey && (document.activeElement === primero || document.activeElement === ref.current)) { e.preventDefault(); ultimo.focus() }
      else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primero.focus() }
      else if (!ref.current.contains(document.activeElement)) { e.preventDefault(); primero.focus() }
    }
    window.addEventListener('keydown', tecla)
    return () => { window.removeEventListener('keydown', tecla); document.body.style.overflow = alto; previo?.focus?.() }
  }, [cerrarConEsc, onClose])

  return createPortal(
    <div className="modal-raiz fixed inset-0 z-[60] flex items-center justify-center bg-marino-950/60 p-4 backdrop-blur-[2px]">
      <div ref={ref} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby={id} className={cn('modal-panel flex max-h-[calc(100vh-2rem)] w-full flex-col gap-5 overflow-hidden rounded-[24px] border border-slate-200 bg-white p-7 shadow-[0_24px_48px_rgba(3,18,36,0.25)] outline-none', ancho)}>
        <header className="modal-cabecera flex shrink-0 items-start gap-3">
          <div className="flex min-w-0 flex-1 flex-col gap-1">
            {eyebrow && <div className="text-xs leading-4 font-semibold tracking-[0.06em] text-azul-600 uppercase">{eyebrow}</div>}
            <h2 id={id} className="text-xl leading-7 font-semibold tracking-[-0.005em] text-marino-950">{titulo}</h2>
            {subtitulo && <div className="text-[13px] leading-5 text-slate-600">{subtitulo}</div>}
          </div>
          <button type="button" onClick={onClose} aria-label="Cerrar" className="no-print grid shrink-0 place-items-center rounded-full bg-slate-50 p-2 transition hover:bg-slate-100"><img src={iconoCerrar} alt="" aria-hidden className="icono-tinta size-4" /></button>
        </header>
        <div className="modal-cuerpo -mr-2 min-h-0 flex-1 overflow-y-auto pr-2">{children}</div>
        {pie && <footer className="no-print flex shrink-0 flex-wrap items-center justify-end gap-2.5 border-t border-slate-100 pt-4">{pie}</footer>}
      </div>
    </div>,
    document.body,
  )
}

/** Título de sección dentro de un formulario o ficha. */
export function Seccion({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section className="mb-6 last:mb-0">
      <h3 className="mb-3 text-sm leading-5 font-semibold text-marino-950">{titulo}</h3>
      {children}
    </section>
  )
}

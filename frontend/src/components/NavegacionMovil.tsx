import { NavLink } from 'react-router-dom'
import { cn } from '@/lib/utils'
import isotipo from '@/assets/movil/isotipo.svg'
import campana from '@/assets/movil/campana.svg'

export interface TabMovil { to: string; texto: string; icono: string; end?: boolean }

/** Barra superior del diseño móvil: isotipo, nombre, campana (alertas) y avatar, que abre el menú completo. */
export function BarraSuperiorMovil({ iniciales, alertas, onMenu }: { iniciales: string; alertas: boolean; onMenu: () => void }) {
  return (
    <header className="no-print sticky top-0 z-30 flex h-[62px] items-center gap-3 bg-marino-950 px-4 md:hidden">
      <img src={isotipo} alt="" className="h-[26px] w-[41.94px]" />
      <span className="text-[17px] leading-6 font-bold text-white">Zurzam</span>
      <span className="flex-1" />
      {alertas && (
        <NavLink to="/alertas" aria-label="Alertas y planes de acción" className="grid size-8 place-items-center"><img src={campana} alt="" className="size-5" /></NavLink>
      )}
      <button type="button" onClick={onMenu} aria-label="Abrir el menú" className="grid size-8 place-items-center rounded-full bg-azul-600 text-[11px] leading-4 font-bold text-white">{iniciales}</button>
    </header>
  )
}

/** Ícono de trazo fino que toma el color del texto (gris en reposo, azul en el tab activo). */
function Icono({ src }: { src: string }) {
  const mascara = `url("${src}") center / contain no-repeat`
  return <span aria-hidden className="block size-[22px] bg-current" style={{ WebkitMask: mascara, mask: mascara }} />
}

/** Menú inferior del diseño móvil: hasta cuatro atajos y «Más», que abre el menú completo. */
export function MenuInferiorMovil({ tabs, masIcono, onMas }: { tabs: TabMovil[]; masIcono: string; onMas: () => void }) {
  const tab = 'flex flex-1 flex-col items-center gap-1 py-1 text-[11px] leading-4'
  return (
    <nav aria-label="Menú inferior" className="no-print fixed inset-x-0 bottom-0 z-30 flex border-t border-slate-100 bg-white px-2 pt-2 pb-[max(env(safe-area-inset-bottom),12px)] md:hidden">
      {tabs.map((t) => (
        <NavLink key={t.to} to={t.to} end={t.end} className={({ isActive }) => cn(tab, isActive ? 'font-semibold text-azul-600' : 'font-medium text-slate-400')}>
          {({ isActive }) => (
            <>
              <span className={cn('rounded-full px-4 py-1 transition', isActive && 'bg-azul-50')}><Icono src={t.icono} /></span>
              {t.texto}
            </>
          )}
        </NavLink>
      ))}
      <button type="button" onClick={onMas} className={cn(tab, 'font-medium text-slate-400')}>
        <span className="rounded-full px-4 py-1"><Icono src={masIcono} /></span>
        Más
      </button>
    </nav>
  )
}

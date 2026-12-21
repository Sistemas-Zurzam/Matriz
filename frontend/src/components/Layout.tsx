import { ClipboardList, Lightbulb, UserMinus, Calculator, ShieldAlert, Workflow, Gavel, ChartPie, LayoutDashboard, ArrowLeftRight, Building2, CircleDollarSign, FileSpreadsheet, FileText, Landmark, ScrollText, ShieldCheck, TrendingUp, UserCog, Users, type LucideIcon, KeyRound, Vault, WalletCards, ChartColumn, Waves, SearchCheck, Hourglass, Scale, BellRing, Receipt, ChevronDown, Moon, Sun, CalendarDays, ListChecks, BookOpenCheck, Sigma, Percent } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router-dom'
import { BarraSuperiorMovil, MenuInferiorMovil, type TabMovil } from '@/components/NavegacionMovil'
import { useTablasMoviles } from '@/lib/tablasMoviles'
import tabInicio from '@/assets/movil/inicio.svg'
import tabRentabilidad from '@/assets/movil/rentabilidad.svg'
import tabCobros from '@/assets/movil/cobros.svg'
import tabPersonal from '@/assets/movil/personal.svg'
import tabMas from '@/assets/movil/mas.svg'
import { BarraCarga } from '@/components/Cargando'
import { useAuth } from '@/auth/AuthContext'
import { RECURSOS } from '@/components/ui'
import { cn } from '@/lib/utils'
import { useTema } from '@/lib/tema'
import logoZurzam from '@/assets/logo-zurzam-negativo.svg'

const ICONOS: Record<string, LucideIcon> = {
  empresas: Building2,
  bancos: Landmark,
  cuentas: WalletCards,
  deudas: CircleDollarSign,
  'cobros-pagos': FileText,
  flujos: TrendingUp,
  'transferencias-internas': ArrowLeftRight,
  dotacion: Users,
  'rh-obligaciones': ShieldCheck,
  'rh-indicadores': UserMinus,
  'contab-resultados': BookOpenCheck,
  'contab-balances': Sigma,
  'plan-cuentas': ListChecks,
  tributos: Percent,
  legal: Gavel,
  presupuestos: Calculator,
  riesgos: ShieldAlert,
  procesos: Workflow,
  'operaciones-vinculadas': ArrowLeftRight,
}

/** Agrupa los registros por área, como el prototipo. Un registro que el perfil no puede ver no aparece. */
const SECCIONES = [
  { titulo: 'Grupo', recursos: ['empresas'] },
  { titulo: 'Tesorería', recursos: ['cuentas', 'bancos', 'deudas', 'cobros-pagos', 'flujos', 'transferencias-internas'] },
  { titulo: 'Contabilidad', recursos: ['contab-resultados', 'contab-balances', 'plan-cuentas'] },
  { titulo: 'Planeamiento tributario', recursos: ['tributos', 'oportunidades-tributarias', 'reglas-tributarias', 'recomendaciones-tributarias'] },
  { titulo: 'Recursos humanos', recursos: ['dotacion', 'rh-obligaciones', 'rh-indicadores'] },
  { titulo: 'Legal y contingencias', recursos: ['legal'] },
  { titulo: 'Operaciones vinculadas', recursos: ['operaciones-vinculadas'] },
  { titulo: 'Presupuestos y simulación', recursos: ['presupuestos'] },
  { titulo: 'Procesos y riesgos', recursos: ['riesgos', 'procesos'] },
]

function Seccion({ titulo, children }: { titulo: string; children: React.ReactNode }) {
  const clave = `menu.${titulo}`
  const [abierta, setAbierta] = useState(() => localStorage.getItem(clave) !== '0')
  const alternar = () => setAbierta((v) => { localStorage.setItem(clave, v ? '0' : '1'); return !v })
  return (
    <div className="mb-0.5">
      <button type="button" onClick={alternar} aria-expanded={abierta} className="flex w-full items-center justify-between rounded-md px-3 pt-3.5 pb-1.5 text-left text-xs leading-4 font-semibold tracking-[0.08em] text-azul-300 uppercase transition hover:text-white">
        {titulo}<ChevronDown size={12} className={cn('opacity-60 transition-transform', !abierta && '-rotate-90')} aria-hidden />
      </button>
      <div hidden={!abierta}>{children}</div>
    </div>
  )
}

interface GrupoMenu { titulo: string; nota: string; items: { to?: string; recurso?: string; icono: LucideIcon; texto: string; visible: boolean; end?: boolean }[] }

/** Tesorería ordenada por el uso: lo que se mira, lo que se hace cada día, lo que se controla y los datos base que se registran pocas veces. */
function MenuTesoreria({ user }: { user: NonNullable<ReturnType<typeof useAuth>['user']> }) {
  const ve = (...m: string[]) => m.some((x) => (user.permisos?.[x] ?? []).includes('ver'))
  const r = (k: string) => user.menu.includes(k)
  const grupos: GrupoMenu[] = [
    { titulo: 'Panorama', nota: 'Para mirar y decidir', items: [
      { to: '/tesoreria', end: true, icono: ChartColumn, texto: 'Resumen y flujo proyectado', visible: ve('saldos-diarios', 'deudas', 'cobros-pagos', 'flujos', 'bancos') },
      { to: '/tesoreria/calendario', icono: CalendarDays, texto: 'Calendario de vencimientos', visible: ve('cobros-pagos', 'deudas', 'rh-obligaciones') },
    ] },
    { titulo: 'Día a día', nota: 'Lo que Tesorería hace cada día', items: [
      { to: '/tesoreria/cierre', icono: Vault, texto: 'Cierre de caja diario', visible: ve('saldos-diarios') },
      { to: '/tesoreria/flujo', icono: Waves, texto: 'Flujo de caja diario', visible: ve('movimientos-bancarios') },
      { to: '/tesoreria/programacion', icono: ListChecks, texto: 'Programación de pagos', visible: ve('pagos-programados') },
    ] },
    { titulo: 'Control', nota: 'Revisar, conciliar y dar seguimiento', items: [
      { to: '/tesoreria/observados', icono: SearchCheck, texto: 'Pagos observados', visible: ve('movimientos-bancarios') },
      { to: '/tesoreria/antiguedad', icono: Hourglass, texto: 'Antigüedad de cuentas', visible: ve('cobros-pagos') },
      { to: '/tesoreria/conciliacion', icono: Scale, texto: 'Conciliación bancaria', visible: ve('partidas-conciliacion') },
      { to: '/tesoreria/ntv', icono: Receipt, texto: 'Conciliación de ventas (NTV)', visible: ve('ntv-lineas') },
    ] },
    { titulo: 'Registros y datos base', nota: 'Se registran o cargan de vez en cuando', items: ['bancos', 'deudas', 'cobros-pagos', 'flujos', 'transferencias-internas', 'cuentas'].map((k) => ({ recurso: k, icono: ICONOS[k] ?? FileText, texto: RECURSOS[k] ?? k, visible: r(k) })) },
  ]
  const hay = grupos.some((g) => g.items.some((i) => i.visible))
  if (!hay) return null
  return (
    <Seccion titulo="Tesorería">
      {grupos.map((g) => g.items.some((i) => i.visible) && (
        <div key={g.titulo} className="mb-1.5">
          <div className="px-3 pt-2 pb-0.5 text-xs font-semibold tracking-[0.08em] text-azul-300/70 uppercase" title={g.nota}>{g.titulo}</div>
          {g.items.filter((i) => i.visible).map((i) => <Item key={i.texto} to={i.to ?? `/r/${i.recurso}`} end={i.end} icono={i.icono}>{i.texto}</Item>)}
        </div>
      ))}
    </Seccion>
  )
}

function Item({ to, icono: Icono, children, end }: { to: string; icono: LucideIcon; children: string; end?: boolean }) {
  return (
    <NavLink to={to} end={end} className={({ isActive }) => cn('mb-0.5 flex min-h-10 items-center gap-3 rounded-[10px] px-3 py-2 text-sm leading-5 transition', isActive ? 'bg-azul-600 font-semibold text-white' : 'font-medium text-azul-200 hover:bg-white/10 hover:text-white')}>
      <Icono size={20} className="shrink-0" aria-hidden />
      <span>{children}</span>
    </NavLink>
  )
}

export function Marca() {
  return (
    <NavLink to="/" aria-label="Zurzam — Inicio" className="block pb-6 pl-3">
      <img src={logoZurzam} alt="Zurzam" width={108} height={74} className="h-[74px] w-[108px]" />
    </NavLink>
  )
}

function iniciales(nombre: string) {
  return nombre.split(/\s+/).filter(Boolean).slice(0, 2).map((x) => x[0]).join('').toUpperCase()
}

export default function Layout() {
  const { user, salir } = useAuth()
  const { tema, alternar } = useTema()
  const [menuAbierto, setMenuAbierto] = useState(false)
  const principal = useRef<HTMLElement>(null)
  useTablasMoviles(principal)
  const { pathname } = useLocation()
  useEffect(() => setMenuAbierto(false), [pathname])
  if (!user) return null
  const tabs: TabMovil[] = [
    { to: '/', texto: 'Inicio', icono: tabInicio, end: true },
    ...(user.role === 'gerencia' ? [{ to: '/rentabilidad', texto: 'Rentabilidad', icono: tabRentabilidad }] : []),
    ...(user.menu.includes('cobros-pagos') ? [{ to: '/r/cobros-pagos', texto: 'Cobros', icono: tabCobros }] : []),
    ...(user.menu.includes('dotacion') ? [{ to: '/r/dotacion', texto: 'Personal', icono: tabPersonal }] : []),
  ].slice(0, 4)
  const puedeCargar = Object.values(user.permisos ?? {}).some((a) => a.includes('crear'))
  return (
    <div className="flex min-h-screen bg-slate-50">
      <a href="#contenido" className="saltar" onClick={(e) => { e.preventDefault(); document.getElementById("contenido")?.focus() }}>Saltar al contenido</a>
      {menuAbierto && <div className="no-print fixed inset-0 z-40 bg-marino-950/60 md:hidden" onClick={() => setMenuAbierto(false)} aria-hidden />}
      <aside className={cn('print:hidden fixed inset-y-0 left-0 z-50 flex h-screen w-64 shrink-0 flex-col overflow-hidden bg-marino-950 px-4 pt-7 pb-5 transition-transform md:sticky md:top-0 md:z-auto md:translate-x-0 md:visible', menuAbierto ? 'translate-x-0' : 'invisible -translate-x-full')}>
        <Marca />
        <nav className="sin-barra min-h-0 flex-1 overflow-y-auto overscroll-contain" aria-label="Menú principal">
          <Seccion titulo="Dirección"><Item to="/" end icono={LayoutDashboard}>Inicio</Item>{user.role === 'gerencia' && <Item to="/rentabilidad" icono={ChartPie}>Rentabilidad</Item>}{(user.permisos?.alertas ?? []).includes('ver') && <Item to="/alertas" icono={BellRing}>Alertas y planes de acción</Item>}{['tributos', 'cobros-pagos', 'deudas', 'rh-obligaciones', 'legal', 'riesgos', 'alertas'].some((m) => (user.permisos?.[m] ?? []).includes('ver')) && <Item to="/calendario" icono={CalendarDays}>Calendario de obligaciones</Item>}{['contab-resultados', 'tributos', 'dotacion', 'operaciones-vinculadas', 'riesgos', 'alertas', 'procesos', 'legal', 'rh-obligaciones'].some((m) => (user.permisos?.[m] ?? []).includes('ver')) && <Item to="/reportes" icono={FileText}>Reportes</Item>}{['contab-resultados', 'tributos', 'dotacion', 'operaciones-vinculadas', 'riesgos', 'alertas', 'procesos', 'legal', 'rh-obligaciones'].some((m) => (user.permisos?.[m] ?? []).includes('ver')) && <Item to="/informe-ejecutivo" icono={ClipboardList}>Informe ejecutivo</Item>}{(user.permisos?.alertas ?? []).includes('validar') && <Item to="/inteligencia" icono={Lightbulb}>Inteligencia gerencial</Item>}</Seccion>
          {SECCIONES.map((sec) => {
            if (sec.titulo === 'Tesorería') return <MenuTesoreria key={sec.titulo} user={user} />
            const items = sec.recursos.filter((r) => user.menu.includes(r))
            const informes = sec.titulo === 'Contabilidad' && (user.permisos?.['contab-resultados'] ?? []).includes('ver')
            return items.length ? <Seccion key={sec.titulo} titulo={sec.titulo}>{informes && <Item to="/contabilidad/resultados" icono={ChartColumn}>Estado de resultados</Item>}{sec.titulo === 'Contabilidad' && (user.permisos?.['contab-balances'] ?? []).includes('ver') && <Item to="/contabilidad/situacion" icono={Scale}>Situación financiera</Item>}{sec.titulo === 'Contabilidad' && (user.permisos?.flujos ?? []).includes('ver') && <Item to="/contabilidad/flujo" icono={Waves}>Flujo de efectivo</Item>}{sec.titulo === 'Contabilidad' && (user.permisos?.['contab-resultados'] ?? []).includes('ver') && <Item to="/contabilidad/cierre" icono={ShieldCheck}>Cierre mensual</Item>}{sec.titulo === 'Contabilidad' && (user.permisos?.['contab-balances'] ?? []).includes('ver') && ['bancos', 'cobros-pagos', 'deudas'].some((m) => (user.permisos?.[m] ?? []).includes('ver')) && <Item to="/contabilidad/cruces" icono={ArrowLeftRight}>Cruce con Tesorería</Item>}{sec.titulo === 'Procesos y riesgos' && <Item to="/procesos" icono={ShieldAlert}>Procesos y riesgos</Item>}{sec.titulo === 'Presupuestos y simulación' && <Item to="/presupuestos" icono={Calculator}>Presupuestos y simulación</Item>}{sec.titulo === 'Operaciones vinculadas' && <Item to="/vinculadas" icono={ArrowLeftRight}>Operaciones vinculadas</Item>}{sec.titulo === 'Legal y contingencias' && <Item to="/legal" icono={Gavel}>Legal y contingencias</Item>}{sec.titulo === 'Recursos humanos' && <Item to="/recursos-humanos" icono={Users}>Recursos humanos</Item>}{sec.titulo === 'Planeamiento tributario' && <Item to="/tributario" icono={Landmark}>Planeamiento tributario</Item>}{sec.titulo !== 'Planeamiento tributario' && sec.titulo !== 'Recursos humanos' && sec.titulo !== 'Legal y contingencias' && sec.titulo !== 'Operaciones vinculadas' && sec.titulo !== 'Presupuestos y simulación' && sec.titulo !== 'Procesos y riesgos' && items.map((r) => <Item key={r} to={`/r/${r}`} icono={ICONOS[r] ?? FileText}>{RECURSOS[r] ?? r}</Item>)}</Seccion> : null
          })}
          <Seccion titulo="Sistema">
            {puedeCargar && <Item to="/importar" icono={FileSpreadsheet}>Cargar Excel</Item>}
            {user.role === 'gerencia' && <Item to="/usuarios" icono={UserCog}>Usuarios</Item>}
            {user.role === 'gerencia' && <Item to="/perfiles" icono={KeyRound}>Perfiles y permisos</Item>}
            {user.role === 'gerencia' && <Item to="/auditoria" icono={ScrollText}>Bitácora</Item>}
          </Seccion>
        </nav>
        <div className="mt-4 rounded-[14px] bg-white/[0.08] p-3">
          <div className="flex items-center gap-3">
            <div className="grid size-9 shrink-0 place-items-center rounded-full bg-azul-600 text-xs font-semibold tracking-[0.08em] text-white" aria-hidden>{iniciales(user.name)}</div>
            <div className="min-w-0">
              <div className="truncate text-[13px] leading-5 font-semibold text-white">{user.name}</div>
              <div className="truncate text-xs leading-4 text-azul-200">{user.role_nombre}</div>
            </div>
          </div>
          <div className="mt-2.5 flex gap-3 border-t border-white/10 pt-2.5 text-xs text-azul-200">
            <NavLink to="/clave" className="inline-flex min-h-6 items-center underline hover:text-white">Cambiar contraseña</NavLink>
            <button onClick={() => void salir()} className="inline-flex min-h-6 items-center underline hover:text-white">Salir</button>
            <button type="button" onClick={alternar} aria-label={tema === 'oscuro' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'} title={tema === 'oscuro' ? 'Modo claro' : 'Modo oscuro'} className="ml-auto grid size-6 place-items-center hover:text-white">{tema === 'oscuro' ? <Sun size={15} aria-hidden /> : <Moon size={15} aria-hidden />}</button>
          </div>
        </div>
      </aside>
      <div className="flex min-w-0 flex-1 flex-col">
        <BarraSuperiorMovil iniciales={iniciales(user.name)} alertas={(user.permisos?.alertas ?? []).includes('ver')} onMenu={() => setMenuAbierto(true)} />
        <main id="contenido" tabIndex={-1} ref={principal} className="min-w-0 flex-1 overflow-x-auto p-4 pb-28 outline-none md:p-8 md:pb-8"><BarraCarga /><Outlet /></main>
      </div>
      <MenuInferiorMovil tabs={tabs} masIcono={tabMas} onMas={() => setMenuAbierto(true)} />
    </div>
  )
}

import { useEffect, useState, type ReactNode } from 'react'
import { Spinner } from '@/components/Cargando'
import { Link } from 'react-router-dom'
import { AlertTriangle, Banknote, BellRing, ChevronDown, ChevronRight, Landmark, ReceiptText, Users } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { Aviso } from '@/components/ui'
import { api } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Alerta { empresa_id: number; empresa: string; tipo: string; nivel: 'alta' | 'media'; detalle: string }

interface Desglose { empresa: string; monto: number; cantidad: number; items: { texto: string; monto: number }[] }
interface PlanAccion { abiertas: number; con_evidencia: number; vencidas: number; mias: number; items: { id: number; titulo: string; responsable: string | null; fecha_limite: string | null; vencida: boolean; estado: string; prioridad: string }[] }

interface Panel {
  plan_accion?: PlanAccion
  alertas: { total: number; sin_revision: number; items: Alerta[] }
  liquidez: { monto: number; corte: string; incompletos: number; desglose: Desglose[] } | null
  deuda: { monto: number; cantidad: number; desglose: Desglose[] } | null
  por_cobrar_vencido: { monto: number; cantidad: number; desglose: Desglose[] } | null
  costo_laboral: { monto: number; periodo: string; personas: number; incompletos: number; desglose: Desglose[] } | null
  grafico: { periodo: string; empresas: { empresa: string; cobros: number; costo_laboral: number }[] } | null
  pendientes: { recurso: string; titulo: string; id: number; empresa: string; detalle: string; propio: boolean }[]
  total_pendientes?: number
}

function Tarjeta({ titulo, valor, nota, icono: Icono, aviso, abierta, onClick }: { titulo: string; valor: string; nota: string; icono: typeof Landmark; aviso?: string; abierta?: boolean; onClick?: () => void }) {
  const cuerpo = (
    <>
      <div className="flex items-center gap-2.5 text-sm font-medium text-slate-600"><span className="grid size-[34px] place-items-center rounded-[10px] bg-azul-50"><Icono size={18} className="text-azul-600" aria-hidden /></span>{titulo}</div>
      <div className="mt-3 text-[28px] leading-10 font-semibold tracking-[-0.01em] tabular-nums text-marino-950">{valor}</div>
      <div className="text-xs text-slate-400">{nota}</div>
      {aviso && <div className="mt-1 text-xs text-amber-700">{aviso}</div>}
      {onClick && <div className="mt-2 flex items-center gap-1 text-xs font-medium text-corp">{abierta ? <ChevronDown size={14} /> : <ChevronRight size={14} />}{abierta ? 'Ocultar desglose' : 'Ver desglose'}</div>}
    </>
  )
  const base = 'rounded-[20px] border border-slate-100 bg-white p-5 text-left'
  return onClick
    ? <button type="button" onClick={onClick} aria-expanded={abierta} className={cn(base, 'transition hover:border-corp/40 hover:shadow-sm', abierta && 'ring-2 ring-corp/20')}>{cuerpo}</button>
    : <div className={base}>{cuerpo}</div>
}

/** Bloque del panel que se pliega: el título lo abre o lo cierra. */
function Bloque({ id, titulo, resumen, children, inicial = true }: { id: string; titulo: string; resumen?: ReactNode; children: ReactNode; inicial?: boolean }) {
  const [abierto, setAbierto] = useState(() => { const g = localStorage.getItem(`panel.${id}`); return g === null ? inicial : g === '1' })
  const alternar = () => setAbierto((a) => { localStorage.setItem(`panel.${id}`, a ? '0' : '1'); return !a })
  return (
    <section aria-label={titulo}>
      <button type="button" onClick={alternar} aria-expanded={abierto} className="mb-2 flex w-full items-center gap-1.5 text-left text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase hover:text-slate-800">
        {abierto ? <ChevronDown size={14} /> : <ChevronRight size={14} />}{titulo}{!abierto && resumen && <span className="ml-2 font-normal tracking-normal normal-case">{resumen}</span>}
      </button>
      {abierto && children}
    </section>
  )
}

/** Desglose por empresa; cada empresa se abre para ver sus partidas. */
function Detalle({ titulo, filas, enlace }: { titulo: string; filas: Desglose[]; enlace?: string }) {
  const [abierta, setAbierta] = useState<string | null>(null)
  return (
    <div className="mt-3 overflow-hidden rounded-xl border border-corp/30 bg-white">
      <div className="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm font-semibold">{titulo}{enlace && <Link to={enlace} className="text-xs font-medium text-corp hover:underline">Abrir módulo</Link>}</div>
      {filas.length === 0 && <p className="p-4 text-sm text-slate-500">Sin partidas para desglosar.</p>}
      <ul className="divide-y divide-slate-100 text-[13px]">
        {filas.map((f) => (
          <li key={f.empresa}>
            <button type="button" aria-expanded={abierta === f.empresa} onClick={() => setAbierta(abierta === f.empresa ? null : f.empresa)} className="flex w-full items-center gap-2 px-4 py-2.5 text-left hover:bg-slate-50">
              {abierta === f.empresa ? <ChevronDown size={14} className="text-slate-400" /> : <ChevronRight size={14} className="text-slate-400" />}
              <span className="flex-1 font-medium">{f.empresa}</span><span className="text-xs text-slate-400">{f.cantidad} partida(s)</span><span className="w-32 text-right tabular-nums">S/ {importe(f.monto)}</span>
            </button>
            {abierta === f.empresa && (
              <ul className="bg-slate-50/60 px-4 pb-2 pl-10 text-slate-600">
                {f.items.map((x, i) => <li key={i} className="flex justify-between border-t border-slate-100 py-1"><span>{x.texto}</span><span className="tabular-nums">S/ {importe(x.monto)}</span></li>)}
                {f.cantidad > f.items.length && <li className="border-t border-slate-100 py-1 text-xs text-slate-400">Se muestran las {f.items.length} mayores de {f.cantidad}.</li>}
              </ul>
            )}
          </li>
        ))}
      </ul>
    </div>
  )
}

function Barras({ datos }: { datos: NonNullable<Panel['grafico']>['empresas'] }) {
  const max = Math.max(1, ...datos.flatMap((d) => [d.cobros, d.costo_laboral]))
  return (
    <div role="img" aria-label="Cobros por ventas frente a costo laboral por empresa" className="flex h-48 items-end justify-around gap-4 px-2">
      {datos.map((d) => (
        <div key={d.empresa} className="flex h-full min-w-0 flex-1 flex-col justify-end">
          <div className="flex flex-1 items-end justify-center gap-1.5">
            <div title={`Cobros: S/ ${importe(d.cobros)}`} className="w-8 rounded-t bg-corp" style={{ height: `${(d.cobros / max) * 100}%`, minHeight: d.cobros ? 3 : 0 }} />
            <div title={`Costo laboral: S/ ${importe(d.costo_laboral)}`} className="w-8 rounded-t bg-slate-300" style={{ height: `${(d.costo_laboral / max) * 100}%`, minHeight: d.costo_laboral ? 3 : 0 }} />
          </div>
          <div className="mt-2 truncate text-center text-xs text-slate-500" title={d.empresa}>{d.empresa}</div>
        </div>
      ))}
    </div>
  )
}

export default function Inicio() {
  const { user } = useAuth()
  const [p, setP] = useState<Panel | null>(null)
  const [error, setError] = useState('')
  const [det, setDet] = useState<string | null>(null)
  const alt = (k: string) => () => setDet(det === k ? null : k)
  useEffect(() => { api<Panel>('/panel').then(setP).catch((e: Error) => setError(e.message)) }, [])
  if (!user) return null
  const s = (n: number) => `S/ ${importe(n)}`

  return (
    <div className="space-y-5">
      <div>
        <div className="mb-1.5 text-xs leading-4 font-semibold tracking-[0.06em] text-azul-600 uppercase">Dirección · Inicio</div>
          <h1>{user.role === 'gerencia' ? 'Panel de gerencia' : `Hola, ${user.name}`}</h1>
        <p className="mt-1.5 text-sm text-slate-600">Grupo Zurzam{p?.liquidez ? ` · corte ${p.liquidez.corte.split('-').reverse().join('/')}` : ''}</p>
      </div>
      {error && <Aviso>{error}</Aviso>}
      {!p && !error && <Spinner />}
      {p && (
        <>
          {(p.alertas.total > 0 || p.alertas.sin_revision > 0) && (
            <section aria-label="Alertas de empresas" className="overflow-hidden rounded-xl border border-amber-200 bg-white">
              <h2 className="flex items-center gap-2 border-b border-amber-100 bg-amber-50 px-4 py-3 font-semibold text-amber-900">
                <AlertTriangle size={17} aria-hidden />Alertas de empresas
                {p.alertas.total > 0 && <span className="rounded-full bg-amber-200 px-2 py-0.5 text-xs font-medium">{p.alertas.total}</span>}
                <Link to="/r/empresas?pestana=fichas" className="ml-auto text-xs font-medium text-corp hover:underline">Ver fichas</Link>
              </h2>
              <ul className="divide-y divide-slate-100 text-[13px]">
                {p.alertas.items.map((a, i) => (
                  <li key={`${a.empresa_id}-${i}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                    <span className={cn('size-2 shrink-0 rounded-full', a.nivel === 'alta' ? 'bg-red-500' : 'bg-amber-500')} aria-label={a.nivel === 'alta' ? 'Prioridad alta' : 'Prioridad media'} />
                    <span className="font-medium">{a.empresa}</span>
                    <span className="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">{a.tipo}</span>
                    <span className="text-slate-600">{a.detalle}</span>
                  </li>
                ))}
                {p.alertas.total > p.alertas.items.length && <li className="px-4 py-2 text-xs text-slate-500">Se muestran las {p.alertas.items.length} más urgentes de {p.alertas.total}.</li>}
                {p.alertas.sin_revision > 0 && <li className="px-4 py-2.5 text-slate-600">{p.alertas.sin_revision} empresa(s) sin fecha de última revisión registrada.</li>}
              </ul>
            </section>
          )}
          {(p.liquidez || p.deuda || p.por_cobrar_vencido) && (
            <Bloque id="tesoreria" titulo="Tesorería" resumen={p.liquidez ? `Liquidez ${s(p.liquidez.monto)}` : undefined}>
              <div className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
                {p.liquidez && <Tarjeta titulo="Liquidez disponible" icono={Banknote} abierta={det === 'liq'} onClick={alt('liq')} valor={s(p.liquidez.monto)} nota="Extracto menos fondos restringidos" aviso={p.liquidez.incompletos ? `${p.liquidez.incompletos} cuenta(s) sin dato completo, no incluidas` : undefined} />}
                {p.deuda && <Tarjeta titulo="Deuda financiera" icono={Landmark} abierta={det === 'deu'} onClick={alt('deu')} valor={s(p.deuda.monto)} nota={`${p.deuda.cantidad} préstamo(s) vigente(s)`} />}
                {p.por_cobrar_vencido && <Tarjeta titulo="Por cobrar vencido" icono={ReceiptText} abierta={det === 'cob'} onClick={alt('cob')} valor={s(p.por_cobrar_vencido.monto)} nota={`${p.por_cobrar_vencido.cantidad} documento(s)`} />}
              </div>
              {det === 'liq' && p.liquidez && <Detalle titulo="Liquidez disponible por empresa" filas={p.liquidez.desglose} enlace="/tesoreria" />}
              {det === 'deu' && p.deuda && <Detalle titulo="Deuda financiera por empresa" filas={p.deuda.desglose} enlace="/r/deudas" />}
              {det === 'cob' && p.por_cobrar_vencido && <Detalle titulo="Por cobrar vencido por empresa" filas={p.por_cobrar_vencido.desglose} enlace="/tesoreria/antiguedad" />}
            </Bloque>
          )}
          {p.plan_accion && (
            <Bloque id="plan" titulo="Alertas y planes de acción" resumen={`${p.plan_accion.vencidas} vencida(s), ${p.plan_accion.abiertas} abierta(s)`}>
              <div className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                <Tarjeta titulo="Abiertas" icono={BellRing} valor={String(p.plan_accion.abiertas)} nota="Sin evidencia todavía" abierta={det === 'pa'} onClick={alt('pa')} />
                <Tarjeta titulo="Con evidencia" icono={BellRing} valor={String(p.plan_accion.con_evidencia)} nota="Esperan validación de Gerencia" />
                <Tarjeta titulo="Vencidas" icono={AlertTriangle} valor={String(p.plan_accion.vencidas)} nota="Pasaron su fecha límite" aviso={p.plan_accion.vencidas ? 'Requieren atención' : undefined} />
                <Tarjeta titulo="Asignadas a mí" icono={Users} valor={String(p.plan_accion.mias)} nota="Pendientes a su nombre" />
              </div>
              {det === 'pa' && (
                <div className="mt-3 overflow-hidden rounded-xl border border-corp/30 bg-white">
                  <div className="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm font-semibold">Más urgentes<Link to="/alertas" className="text-xs font-medium text-corp hover:underline">Abrir alertas</Link></div>
                  <ul className="divide-y divide-slate-100 text-[13px]">
                    {p.plan_accion.items.map((a) => <li key={a.id} className="flex flex-wrap items-center gap-x-3 px-4 py-2"><span className={cn('size-2 rounded-full', a.prioridad === 'Alta' ? 'bg-red-500' : 'bg-amber-500')} /><span className="flex-1">{a.titulo}</span><span className="text-slate-500">{a.responsable ?? 'Sin asignar'}</span><span className={cn('whitespace-nowrap', a.vencida && 'font-semibold text-red-700')}>{a.fecha_limite ? a.fecha_limite.split('-').reverse().join('/') : 'Sin fecha'}</span></li>)}
                    {p.plan_accion.items.length === 0 && <li className="p-4 text-slate-500">No hay alertas pendientes.</li>}
                  </ul>
                </div>
              )}
            </Bloque>
          )}
          {p.costo_laboral && (
            <Bloque id="rrhh" titulo="Recursos humanos" resumen={`Costo laboral ${s(p.costo_laboral.monto)}`}>
              <div className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
                <Tarjeta titulo={`Costo laboral ${p.costo_laboral.periodo}`} icono={Users} abierta={det === 'cl'} onClick={alt('cl')} valor={s(p.costo_laboral.monto)} nota={`${p.costo_laboral.personas} persona(s)`} aviso={p.costo_laboral.incompletos ? `${p.costo_laboral.incompletos} fila(s) con costo incompleto, no sumadas` : undefined} />
              </div>
              {det === 'cl' && <Detalle titulo="Costo laboral por empresa" filas={p.costo_laboral.desglose} enlace="/r/dotacion" />}
            </Bloque>
          )}
          {!p.liquidez && !p.deuda && !p.por_cobrar_vencido && !p.costo_laboral && (
            <Aviso tipo="info">Aún no hay datos registrados. Use el menú de la izquierda o «Cargar Excel» para comenzar.</Aviso>
          )}

          <div className={cn('grid gap-3.5', p.grafico && p.pendientes.length >= 0 && user.role === 'gerencia' ? 'xl:grid-cols-[minmax(0,1fr)_minmax(0,1.35fr)]' : '')}>
            {p.grafico && (
              <section className="overflow-hidden rounded-xl border border-slate-100 bg-white">
                <h2 className="border-b border-slate-100 px-4 py-3.5 font-semibold">Cobros por ventas vs costo laboral · {p.grafico.periodo}</h2>
                <div className="p-4">
                  {p.grafico.empresas.length ? <Barras datos={p.grafico.empresas} /> : <p className="py-8 text-center text-slate-400">Sin datos del periodo</p>}
                  <div className="mt-3 flex gap-4 text-xs text-slate-500"><span><i className="mr-1.5 inline-block h-2.5 w-2.5 rounded-sm bg-corp" />Cobros por ventas</span><span><i className="mr-1.5 inline-block h-2.5 w-2.5 rounded-sm bg-slate-300" />Costo laboral</span></div>
                </div>
              </section>
            )}
            {user.role === 'gerencia' && (
              <section className="overflow-hidden rounded-xl border border-slate-100 bg-white">
                <h2 className="flex items-center justify-between border-b border-slate-100 px-4 py-3 font-semibold">Pendientes de validar{p.total_pendientes ? <span className="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{p.total_pendientes}</span> : null}</h2>
                <table className="w-full text-[13px]">
                  <thead className="bg-slate-50 text-left text-slate-500"><tr><th className="p-2.5">Empresa</th><th className="p-2.5">Registro</th><th className="p-2.5">Detalle</th><th className="p-2.5" /></tr></thead>
                  <tbody>
                    {p.pendientes.map((x) => (
                      <tr key={`${x.recurso}-${x.id}`} className="border-t border-slate-100">
                        <td className="p-2.5 font-medium">{x.empresa}</td><td className="p-2.5">{x.titulo}</td><td className="p-2.5 text-slate-600">{x.detalle}</td>
                        <td className="p-2.5 text-right whitespace-nowrap">{x.propio ? <span className="text-xs text-slate-400">Registró usted</span> : <Link to={`/r/${x.recurso}`} className="font-medium text-corp hover:underline">Revisar</Link>}</td>
                      </tr>
                    ))}
                    {p.pendientes.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-slate-400">No hay registros por validar</td></tr>}
                  </tbody>
                </table>
              </section>
            )}
          </div>
        </>
      )}
    </div>
  )
}

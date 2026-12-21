import { useEffect, useMemo, useState } from 'react'
import { Spinner } from '@/components/Cargando'
import { Link } from 'react-router-dom'
import { AlertTriangle, ChevronDown, ChevronRight, Landmark, ReceiptText, Users } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { InicioArea, recursosDelArea } from '@/components/InicioArea'
import { Aviso, EncabezadoPagina } from '@/components/ui'
import RentabilidadGrupo from '@/pages/RentabilidadGrupo'
import { Insignia, Tarjeta } from '@/components/rentabilidad'
import anillo1 from '@/assets/decor-anillo-1.svg'
import anillo2 from '@/assets/decor-anillo-2.svg'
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

const ALTO_GRAFICO = 200

function Resumen({ titulo, valor, nota, icono: Icono, abierta, onClick }: { titulo: string; valor: string; nota: string; icono: typeof Landmark; abierta: boolean; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} aria-expanded={abierta} className={cn('flex w-[210px] shrink-0 flex-col gap-1.5 rounded-2xl border bg-white/[0.07] p-[18px] text-left transition hover:bg-white/[0.12]', abierta ? 'border-azul-300' : 'border-white/[0.14]')}>
      <span className="flex items-center gap-2 text-xs leading-4 font-medium text-azul-200"><Icono size={14} aria-hidden />{titulo}</span>
      <span className="text-[18px] leading-8 font-semibold tracking-[-0.01em] text-white tabular-nums md:text-[22px] md:leading-10">{valor}</span>
      <span className="flex items-center gap-1 text-xs leading-4 font-medium text-azul-300">{abierta ? <ChevronDown size={12} /> : <ChevronRight size={12} />}{nota}</span>
    </button>
  )
}

function Fila({ etiqueta, valor, total, tono, nota }: { etiqueta: string; valor: number; total: number; tono: string; nota: string }) {
  return (
    <div className="flex flex-col gap-2">
      <div className="flex items-center text-[13px] leading-5"><span className="mr-auto font-medium text-slate-800">{etiqueta}</span><span className="font-semibold text-marino-950 tabular-nums">{valor}</span></div>
      <div className="h-2 overflow-hidden rounded-full bg-slate-100" role="img" aria-label={`${etiqueta}: ${valor}. ${nota}`}><div className={cn('h-2 rounded-full', tono)} style={{ width: valor ? `${Math.max(6, (valor / total) * 100)}%` : 0 }} /></div>
      <div className="-mt-1 text-xs leading-4 text-slate-400">{nota}</div>
    </div>
  )
}

/** Desglose por empresa; cada empresa se abre para ver sus partidas. */
function Detalle({ titulo, filas, enlace }: { titulo: string; filas: Desglose[]; enlace?: string }) {
  const [abierta, setAbierta] = useState<string | null>(null)
  return (
    <div className="mt-3 overflow-hidden rounded-[20px] border border-corp/30 bg-white">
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

export default function Inicio() {
  const { user } = useAuth()
  const [p, setP] = useState<Panel | null>(null)
  const [error, setError] = useState('')
  const [det, setDet] = useState<string | null>(null)
  const alt = (k: string) => () => setDet(det === k ? null : k)
  useEffect(() => { api<Panel>('/panel').then(setP).catch((e: Error) => setError(e.message)) }, [])
  // Quien registra datos (Contabilidad, Tesorería, RR. HH., Legal…) ve primero sus pendientes; Gerencia ve el panel del grupo.
  const permisos = user?.permisos
  const recursosArea = useMemo(() => (user?.role === 'gerencia' ? [] : recursosDelArea(permisos)), [user?.role, permisos])
  if (!user) return null
  const s = (n: number) => `S/ ${importe(n)}`

  const principal = p?.liquidez ? { titulo: 'Liquidez disponible', valor: s(p.liquidez.monto), sub: p.liquidez.incompletos ? `${p.liquidez.incompletos} cuenta(s) sin dato completo, no incluidas` : 'Extracto menos fondos restringidos', corte: p.liquidez.corte.split('-').reverse().join('/') } : null
  const pa = p?.plan_accion
  const maxPa = pa ? Math.max(1, pa.abiertas, pa.con_evidencia, pa.vencidas, pa.mias) : 1
  const maxGraf = p?.grafico ? Math.max(1, ...p.grafico.empresas.flatMap((d) => [d.cobros, d.costo_laboral])) : 1
  const alto = (v: number) => (v ? Math.max(10, Math.round((v / maxGraf) * ALTO_GRAFICO)) : 0)
  const hayCifras = !!(p && (p.liquidez || p.deuda || p.por_cobrar_vencido || p.costo_laboral))

  return (
    <div className="flex flex-col gap-6">
      {user.role === 'gerencia' ? (
        <>
          <RentabilidadGrupo />
          <div className="mt-2 flex flex-col gap-1.5 border-t border-slate-200 pt-8">
            <div className="text-xs leading-4 font-semibold tracking-[0.06em] text-azul-600 uppercase">Dirección · Operación</div>
            <h2 className="text-xl leading-7">Tesorería, alertas y pendientes</h2>
            <p className="text-sm leading-5 text-slate-600">Con lo registrado en el sistema{p?.liquidez ? ` · corte ${p.liquidez.corte.split('-').reverse().join('/')}` : ''}.</p>
          </div>
        </>
      ) : recursosArea.length > 0 ? (
        <InicioArea recursos={recursosArea} />
      ) : (
        <EncabezadoPagina eyebrow="Dirección · Inicio" titulo={`Hola, ${user.name}`} subtitulo="Grupo Zurzam" />
      )}
      {error && <Aviso>{error}</Aviso>}
      {!p && !error && <Spinner />}
      {p && (
        <>
          {hayCifras ? (
            <section aria-label="Resumen del grupo" className="relative flex flex-wrap items-center gap-4 overflow-clip rounded-[24px] bg-marino-950 p-5 md:p-7">
              <img src={anillo1} alt="" aria-hidden className="pointer-events-none absolute -top-[150px] -right-5 size-[280px] max-w-none" />
              <img src={anillo2} alt="" aria-hidden className="pointer-events-none absolute top-[60px] -right-[100px] size-[220px] max-w-none" />
              <div className="relative flex min-w-0 flex-1 flex-col gap-2.5 md:min-w-[260px]">
                {principal ? (
                  <>
                    <p className="text-sm leading-5 font-medium text-azul-200 break-words">{principal.titulo} · corte {principal.corte}</p>
                    <button type="button" onClick={alt('liq')} aria-expanded={det === 'liq'} className="max-w-full text-left font-titulo text-[34px] leading-[48px] font-extrabold md:text-[46px] md:leading-[72px] tracking-[-0.02em] break-words text-white">{principal.valor}</button>
                    <p className="text-xs leading-4 text-azul-200 break-words">{principal.sub}</p>
                    <button type="button" onClick={alt('liq')} className="flex min-h-6 w-fit items-center gap-1 text-xs font-medium text-azul-300 hover:text-white">{det === 'liq' ? <ChevronDown size={14} /> : <ChevronRight size={14} />}{det === 'liq' ? 'Ocultar desglose' : 'Ver desglose por empresa'}</button>
                  </>
                ) : <p className="text-lg font-medium text-azul-200">Situación financiera del grupo</p>}
              </div>
              <div className="relative grid w-full grid-cols-2 gap-3 md:flex md:w-auto md:flex-wrap md:gap-4">
                {p.deuda && <Resumen titulo="Deuda financiera" icono={Landmark} valor={s(p.deuda.monto)} nota={`${p.deuda.cantidad} préstamo(s) · ver desglose`} abierta={det === 'deu'} onClick={alt('deu')} />}
                {p.por_cobrar_vencido && <Resumen titulo="Por cobrar vencido" icono={ReceiptText} valor={s(p.por_cobrar_vencido.monto)} nota={`${p.por_cobrar_vencido.cantidad} documento(s) · ver desglose`} abierta={det === 'cob'} onClick={alt('cob')} />}
                {p.costo_laboral && <Resumen titulo={`Costo laboral ${p.costo_laboral.periodo}`} icono={Users} valor={s(p.costo_laboral.monto)} nota={`${p.costo_laboral.personas} persona(s) · ver desglose`} abierta={det === 'cl'} onClick={alt('cl')} />}
              </div>
            </section>
          ) : (
            <Aviso tipo="info">{['bancos', 'deudas', 'cobros-pagos', 'dotacion'].some((m) => (user.permisos?.[m] ?? []).includes('ver')) ? 'Aún no hay datos registrados. Use el menú de la izquierda o «Cargar Excel» para comenzar.' : 'Este panel muestra cifras de Tesorería y personal, que su perfil no consulta. Trabaje con sus registros desde el menú de la izquierda.'}</Aviso>
          )}
          {det === 'liq' && p.liquidez && <Detalle titulo="Liquidez disponible por empresa" filas={p.liquidez.desglose} enlace="/tesoreria" />}
          {det === 'deu' && p.deuda && <Detalle titulo="Deuda financiera por empresa" filas={p.deuda.desglose} enlace="/r/deudas" />}
          {det === 'cob' && p.por_cobrar_vencido && <Detalle titulo="Por cobrar vencido por empresa" filas={p.por_cobrar_vencido.desglose} enlace="/tesoreria/antiguedad" />}
          {det === 'cl' && p.costo_laboral && <Detalle titulo="Costo laboral por empresa" filas={p.costo_laboral.desglose} enlace="/r/dotacion" />}
          {p.costo_laboral?.incompletos ? <Aviso tipo="info">{p.costo_laboral.incompletos} fila(s) con costo laboral incompleto no se sumaron.</Aviso> : null}

          {(p.grafico || pa) && (
            <div className="flex flex-wrap items-stretch gap-6">
              {p.grafico && (
                <Tarjeta titulo="Cobros por ventas vs costo laboral" subtitulo={`Soles · ${p.grafico.periodo}`} className="min-w-0 flex-1 md:min-w-[420px]"
                  derecha={<div className="flex items-center gap-4 text-xs leading-4 font-medium text-slate-600"><span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-600" />Cobros por ventas</span><span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-200" />Costo laboral</span></div>}>
                  {p.grafico.empresas.length ? (
                    <div role="img" aria-label="Cobros por ventas frente a costo laboral por empresa" className="mt-auto flex items-end justify-around gap-3 overflow-x-auto px-2 pb-1">
                      {p.grafico.empresas.map((d) => (
                        <div key={d.empresa} className="flex shrink-0 flex-col items-center gap-2">
                          <div className="flex items-end gap-2">
                            <div className="flex flex-col items-center gap-1">
                              <span className="text-xs leading-4 font-semibold text-slate-600">{importe(d.cobros)}</span>
                              <div title={`Cobros: S/ ${importe(d.cobros)}`} className="w-7 rounded-t-[8px] rounded-b-[3px] bg-azul-600" style={{ height: alto(d.cobros) }} />
                            </div>
                            <div className="flex flex-col items-center gap-1">
                              <span className="text-xs leading-4 font-semibold text-slate-600">{importe(d.costo_laboral)}</span>
                              <div title={`Costo laboral: S/ ${importe(d.costo_laboral)}`} className="w-7 rounded-t-[8px] rounded-b-[3px] bg-azul-200" style={{ height: alto(d.costo_laboral) }} />
                            </div>
                          </div>
                          <span className="max-w-24 truncate text-xs leading-4 font-medium text-slate-600" title={d.empresa}>{d.empresa}</span>
                        </div>
                      ))}
                    </div>
                  ) : <p className="py-8 text-center text-slate-400">Sin datos del periodo</p>}
                </Tarjeta>
              )}
              {pa && (
                <Tarjeta titulo="Alertas y planes de acción" subtitulo={`${pa.vencidas} vencida(s), ${pa.abiertas} abierta(s)`} className="w-full gap-[18px] md:w-[380px]"
                  derecha={<Link to="/alertas" className="inline-flex min-h-6 items-center text-xs font-medium text-corp hover:underline">Abrir alertas</Link>}>
                  <Fila etiqueta="Abiertas" valor={pa.abiertas} total={maxPa} tono="bg-azul-600" nota="Sin evidencia todavía" />
                  <Fila etiqueta="Con evidencia" valor={pa.con_evidencia} total={maxPa} tono="bg-azul-400" nota="Esperan validación de Gerencia" />
                  <Fila etiqueta="Vencidas" valor={pa.vencidas} total={maxPa} tono="bg-error" nota="Pasaron su fecha límite" />
                  <Fila etiqueta="Asignadas a mí" valor={pa.mias} total={maxPa} tono="bg-exito" nota="Pendientes a su nombre" />
                </Tarjeta>
              )}
            </div>
          )}
          {(p.alertas.total > 0 || p.alertas.sin_revision > 0) && (
            <section aria-label="Alertas de empresas" className="overflow-hidden rounded-[20px] border border-slate-100 bg-white">
              <h2 className="flex items-center gap-2 border-b border-slate-100 px-6 py-4 text-lg leading-7">
                <AlertTriangle size={18} className="text-amber-700" aria-hidden />Alertas de empresas
                {p.alertas.total > 0 && <Insignia tono="alerta">{p.alertas.total}</Insignia>}
                <Link to="/r/empresas?pestana=fichas" className="ml-auto inline-flex min-h-6 items-center text-xs font-medium text-corp hover:underline">Ver fichas</Link>
              </h2>
              <ul className="divide-y divide-slate-100 text-[13px]">
                {p.alertas.items.map((a, i) => (
                  <li key={`${a.empresa_id}-${i}`} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5">
                    <span className={cn('size-2 shrink-0 rounded-full', a.nivel === 'alta' ? 'bg-red-500' : 'bg-amber-500')} aria-label={a.nivel === 'alta' ? 'Prioridad alta' : 'Prioridad media'} />
                    <span className="font-medium">{a.empresa}</span>
                    <Insignia tono="neutro">{a.tipo}</Insignia>
                    <span className="text-slate-600">{a.detalle}</span>
                  </li>
                ))}
                {p.alertas.total > p.alertas.items.length && <li className="px-4 py-2 text-xs text-slate-500">Se muestran las {p.alertas.items.length} más urgentes de {p.alertas.total}.</li>}
                {p.alertas.sin_revision > 0 && <li className="px-4 py-2.5 text-slate-600">{p.alertas.sin_revision} empresa(s) sin fecha de última revisión registrada.</li>}
              </ul>
            </section>
          )}

          {user.role === 'gerencia' && (
              <section className="overflow-hidden rounded-[20px] border border-slate-100 bg-white">
                <h2 className="flex items-center justify-between px-6 pt-6 pb-4 text-lg leading-7">Pendientes de validar{p.total_pendientes ? <Insignia tono="alerta">{p.total_pendientes}</Insignia> : null}</h2>
                <table className="w-full text-[13px]">
                  <thead className="text-left"><tr><th className="px-4 py-3">Empresa</th><th className="px-4 py-3">Registro</th><th className="px-4 py-3">Detalle</th><th className="px-4 py-3" /></tr></thead>
                  <tbody>
                    {p.pendientes.map((x) => (
                      <tr key={`${x.recurso}-${x.id}`} className="border-t border-slate-100">
                        <td className="px-4 py-3 font-medium">{x.empresa}</td><td className="px-4 py-3">{x.titulo}</td><td className="px-4 py-3 text-slate-600">{x.detalle}</td>
                        <td className="px-4 py-3 text-right whitespace-nowrap">{x.propio ? <span className="text-xs text-slate-400">Registró usted</span> : <Link to={`/r/${x.recurso}`} className="font-medium text-corp hover:underline">Revisar</Link>}</td>
                      </tr>
                    ))}
                    {p.pendientes.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-slate-400">No hay registros por validar</td></tr>}
                  </tbody>
                </table>
              </section>
            )}
        </>
      )}
    </div>
  )
}

import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { Paginador } from '@/components/Paginador'
import { Modal } from '@/components/Modal'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { Insignia, TarjetaKpi } from '@/components/rentabilidad'
import { AlertTriangle, BellRing, CircleCheck, ShieldCheck, type LucideIcon } from 'lucide-react'
import { api, descargar, type Autor } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Alerta {
  id: number; tipo: string; titulo: string; descripcion: string | null; ntv: string | null; importe: string | null; prioridad: 'Crítica' | 'Alta' | 'Media' | 'Baja'; avance: number; comentarios: string | null; estado_plan: EstadoPlan
  estado: 'Abierta' | 'Con evidencia' | 'Cerrada'; fecha_limite: string | null; vencida: boolean; responsable_id: number | null; responsable?: Autor
  referencia_evidencia: string | null; motivo_rechazo: string | null; tiene_archivo: boolean; sustento_nombre: string | null
  area?: string | null; origen_recurso: string | null; origen_id: number | null; creador?: Autor; validador?: Autor; empresa_id: number | null
}
type EstadoPlan = 'Pendiente' | 'En ejecución' | 'En revisión' | 'Observado' | 'Subsanado' | 'Validado' | 'Vencido'
const ESTADOS_PLAN: EstadoPlan[] = ['Pendiente', 'En ejecución', 'En revisión', 'Observado', 'Subsanado', 'Validado', 'Vencido']
interface PorResponsable { responsable: string; asignadas: number; validadas: number; vencidas: number; cumplimiento: number }
interface Resumen { abiertas: number; con_evidencia: number; cerradas: number; vencidas: number; mias: number; plan: Record<EstadoPlan, number>; por_responsable: PorResponsable[] }
interface Persona { id: number; name: string }

const fecha = (f?: string | null) => (f ? f.slice(0, 10).split('-').reverse().join('/') : 'Sin fecha')
const PRIO = { Crítica: 'error', Alta: 'error', Media: 'alerta', Baja: 'neutro' } as const
const campo = 'w-full rounded-lg border border-slate-200 px-3 py-2 text-sm shadow-sm outline-none focus:border-corp focus:ring-2 focus:ring-corp/20'

function Tarjeta({ titulo, valor, activo, onClick, alerta, icono: Icono }: { titulo: string; valor: number; activo: boolean; onClick: () => void; alerta?: boolean; icono: LucideIcon }) {
  return <TarjetaKpi icono={<Icono size={18} className="text-azul-600" aria-hidden />} titulo={titulo} valor={String(valor)} onClick={onClick} activo={activo} tonoValor={alerta && valor ? 'error' : undefined} />
}

export function Alertas() {
  const { user } = useAuth()
  const p = user?.permisos?.alertas ?? []
  const [datos, setDatos] = useState<{ data: Alerta[]; resumen: Resumen; current_page: number; last_page: number; total: number; from: number | null; to: number | null } | null>(null)
  const [n, setN] = useState(1)
  const [personas, setPersonas] = useState<Persona[]>([])
  const [plan, setPlan] = useState<'' | EstadoPlan>('')
  const [mias, setMias] = useState(false)
  const [error, setError] = useState('')
  const [abierta, setAbierta] = useState<Alerta | 'nueva' | null>(null)

  const cargar = useCallback(async () => {
    const f = (plan ? `&estado_plan=${encodeURIComponent(plan)}` : '') + (mias ? '&mias=1' : '')
    try { setDatos(await api(`/alertas?page=${n}&por_pagina=15${f}`)); setError('') } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cargar') }
  }, [plan, mias, n])
  useEffect(() => { setN(1) }, [plan, mias])
  useEffect(() => { void cargar() }, [cargar])
  useEffect(() => { api<Persona[]>('/alertas/responsables').then(setPersonas).catch(() => undefined) }, [])

  const r = datos?.resumen
  return (
    <div className="space-y-5">
      <EncabezadoPagina eyebrow="Dirección · Alertas" titulo="Alertas y planes de acción" subtitulo="Cada actividad tiene responsable, fecha límite, avance y evidencia. No queda cumplida cuando el responsable la termina: la valida Gerencia con la evidencia.">
        {p.includes('crear') && <Boton onClick={() => setAbierta('nueva')}>Nueva alerta</Boton>}
      </EncabezadoPagina>
      {error && <Aviso>{error}</Aviso>}
      {r && (
        <div className="grid grid-cols-2 gap-4 md:grid-cols-4 xl:grid-cols-7">
          {ESTADOS_PLAN.map((e) => <Tarjeta key={e} icono={e === 'Vencido' ? AlertTriangle : e === 'Validado' ? CircleCheck : e === 'En revisión' ? ShieldCheck : BellRing} titulo={e} valor={r.plan[e]} alerta={e === 'Vencido'} activo={plan === e} onClick={() => setPlan(plan === e ? '' : e)} />)}
        </div>
      )}
      <div className="flex flex-wrap items-center gap-3 text-sm text-slate-600">
        <label className="flex min-h-6 items-center gap-2"><input type="checkbox" checked={mias} onChange={(e) => setMias(e.target.checked)} />Solo asignadas a mí{r ? ` (${r.mias})` : ''}</label>
        <span>{plan ? `Filtro: ${plan}.` : 'Todas las actividades.'} Clic en una actividad para registrar avance, evidencia o validación.</span>
      </div>
      <div className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white p-2">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="p-3">Prioridad</th><th className="p-3">Actividad</th><th className="p-3">Responsable</th><th className="p-3">Fecha límite</th><th className="p-3">Avance declarado</th><th className="p-3">Evidencia</th><th className="p-3">Estado</th></tr></thead>
          <tbody>
            {datos?.data.map((a) => (
              <tr key={a.id} className="cursor-pointer border-t border-slate-100 hover:bg-slate-50" onClick={() => setAbierta(a)}>
                <td className="p-3"><Insignia tono={PRIO[a.prioridad]}>{a.prioridad}</Insignia></td>
                <td className="p-3"><div className="font-medium text-slate-800">{a.titulo}</div><div className="text-xs text-slate-500">{a.area ? `${a.area} · ` : ''}{a.ntv ? `NTV ${a.ntv} · ` : ''}{a.importe ? `S/ ${importe(a.importe)} · ` : ''}{a.tipo}</div></td>
                <td className="p-3">{a.responsable?.name ?? <span className="text-amber-700">Sin asignar</span>}</td>
                <td className={cn('p-3 whitespace-nowrap', a.vencida && 'font-semibold text-red-700')}>{fecha(a.fecha_limite)}{a.vencida && ' · vencida'}</td>
                <td className="p-3 tabular-nums">{a.avance} %</td>
                <td className="p-3">{a.referencia_evidencia || a.tiene_archivo ? 'Sí' : 'No'}</td>
                <td className="p-3"><Chip valor={a.estado_plan} /></td>
              </tr>
            ))}
            {datos && datos.data.length === 0 && <tr><td colSpan={7} className="p-8 text-center text-slate-500">No hay actividades en esta vista.</td></tr>}
          </tbody>
        </table>
      </div>
      {r && r.por_responsable.length > 1 && (
        <section className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white p-4">
          <h2 className="mb-2 font-semibold text-marino-950">Cumplimiento por responsable</h2>
          <table className="w-full text-sm">
            <thead className="text-left text-xs text-slate-500 uppercase"><tr><th className="p-2">Responsable</th><th className="p-2 text-right">Asignadas</th><th className="p-2 text-right">Validadas</th><th className="p-2 text-right">Vencidas</th><th className="p-2 text-right">Cumplimiento verificado</th></tr></thead>
            <tbody>{r.por_responsable.map((x) => <tr key={x.responsable} className="border-t border-slate-100"><td className="p-2">{x.responsable}</td><td className="p-2 text-right tabular-nums">{x.asignadas}</td><td className="p-2 text-right tabular-nums">{x.validadas}</td><td className={cn('p-2 text-right tabular-nums', x.vencidas > 0 && 'font-semibold text-red-700')}>{x.vencidas}</td><td className="p-2 text-right tabular-nums">{x.cumplimiento.toLocaleString('es-PE')} %</td></tr>)}</tbody>
          </table>
        </section>
      )}
      {datos && <Paginador actual={datos.current_page} ultima={datos.last_page} total={datos.total} desde={datos.from} hasta={datos.to} onCambio={setN} />}
      {abierta && <Detalle inicial={abierta} personas={personas} onClose={() => setAbierta(null)} onCambio={() => void cargar()} />}
    </div>
  )
}

function Detalle({ inicial, personas, onClose, onCambio }: { inicial: Alerta | 'nueva'; personas: Persona[]; onClose: () => void; onCambio: () => void }) {
  const { user } = useAuth()
  const p = user?.permisos?.alertas ?? []
  const [a, setA] = useState<Alerta | null>(inicial === 'nueva' ? null : inicial)
  const [titulo, setTitulo] = useState('')
  const [prioridad, setPrioridad] = useState('Media')
  const [descripcion, setDescripcion] = useState('')
  const [responsable, setResponsable] = useState(String(a?.responsable_id ?? ''))
  const [limite, setLimite] = useState(a?.fecha_limite?.slice(0, 10) ?? '')
  const [avance, setAvance] = useState(a?.avance ?? 0)
  const [comentarios, setComentarios] = useState(a?.comentarios ?? '')
  const [referencia, setReferencia] = useState('')
  const [sinArchivo, setSinArchivo] = useState(false)
  const [motivo, setMotivo] = useState('')
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState(false)

  async function llamar<T>(f: () => Promise<T>): Promise<T | undefined> {
    setError(''); setOcupado(true)
    try { const r = await f(); onCambio(); return r } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar'); return undefined } finally { setOcupado(false) }
  }

  if (!a) {
    return (
      <Modal eyebrow="Alertas" titulo="Nueva alerta" onClose={onClose} pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton disabled={ocupado || titulo.trim().length < 3} onClick={() => void llamar(() => api<Alerta>('/alertas', { method: 'POST', body: JSON.stringify({ titulo: titulo.trim(), prioridad, descripcion: descripcion || null, responsable_id: responsable || null, fecha_limite: limite || null }) })).then((n) => n && onClose())}>Crear alerta</Boton></>}>
        {error && <Aviso>{error}</Aviso>}
        <div className="space-y-3">
          <label className="block text-sm"><span className="mb-1 block font-medium">Qué se debe resolver</span><input className={campo} value={titulo} onChange={(e) => setTitulo(e.target.value)} aria-label="Título de la alerta" /></label>
          <label className="block text-sm"><span className="mb-1 block font-medium">Detalle</span><textarea rows={3} className={campo} value={descripcion} onChange={(e) => setDescripcion(e.target.value)} /></label>
          <div className="grid gap-3 sm:grid-cols-3">
            <label className="block text-sm"><span className="mb-1 block font-medium">Prioridad</span><select className={campo} value={prioridad} onChange={(e) => setPrioridad(e.target.value)}><option>Crítica</option><option>Alta</option><option>Media</option><option>Baja</option></select></label>
            <label className="block text-sm"><span className="mb-1 block font-medium">Responsable</span><select className={campo} value={responsable} onChange={(e) => setResponsable(e.target.value)}><option value="">Sin asignar</option>{personas.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></label>
            <label className="block text-sm"><span className="mb-1 block font-medium">Fecha límite</span><input type="date" className={campo} value={limite} onChange={(e) => setLimite(e.target.value)} /></label>
          </div>
        </div>
      </Modal>
    )
  }

  const cerrada = a.estado === 'Cerrada'
  const soyResponsable = a.responsable_id === user?.id
  const asignar = () => llamar(async () => setA(await api<Alerta>(`/alertas/${a.id}/asignar`, { method: 'PUT', body: JSON.stringify({ responsable_id: responsable || null, fecha_limite: limite || null }) })))
  const guardarAvance = () => llamar(async () => setA(await api<Alerta>(`/alertas/${a.id}/avance`, { method: 'PUT', body: JSON.stringify({ avance, comentarios: comentarios.trim() || null }) })))
  const accion = (ruta: string, cuerpo?: object) => llamar(async () => { setA(await api<Alerta>(`/alertas/${a.id}/${ruta}`, { method: 'POST', body: cuerpo ? JSON.stringify(cuerpo) : undefined })); setMotivo('') })
  const subir = (f: File) => llamar(async () => {
    const fd = new FormData(); fd.append('archivo', f)
    await api(`/alertas/${a.id}/sustento`, { method: 'POST', body: fd })
    setA({ ...a, tiene_archivo: true, sustento_nombre: f.name })
  })

  return (
    <Modal eyebrow={`Alerta · ${a.tipo}`} titulo={a.titulo} subtitulo={<span className="flex items-center gap-2"><Chip valor={a.estado_plan} /><Insignia tono={PRIO[a.prioridad]}>{a.prioridad}</Insignia></span>} onClose={onClose} pie={<>
      <Boton variante="borde" onClick={onClose}>Cerrar</Boton>
      {p.includes('validar') && a.estado === 'Con evidencia' && <Boton variante="borde" disabled={ocupado || motivo.trim().length < 10} title="Escriba el motivo (mín. 10 caracteres)" onClick={() => void accion('rechazar', { motivo: motivo.trim() })}>Rechazar evidencia</Boton>}
      {p.includes('validar') && a.estado === 'Con evidencia' && <Boton disabled={ocupado} onClick={() => void accion('validar')}>Validar y cerrar</Boton>}
    </>}>
      {error && <Aviso>{error}</Aviso>}
      <div className="space-y-4 text-sm">
        {a.descripcion && <p className="whitespace-pre-line text-slate-700">{a.descripcion}</p>}
        <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
          {a.ntv && <div><dt className="text-slate-500">NTV</dt><dd className="font-medium">{a.ntv}</dd></div>}
          {a.importe && <div><dt className="text-slate-500">Importe</dt><dd className="font-medium tabular-nums">S/ {importe(a.importe)}</dd></div>}
          {a.origen_recurso && <div><dt className="text-slate-500">Origen</dt><dd className="font-medium">{a.origen_recurso} #{a.origen_id}</dd></div>}
          <div><dt className="text-slate-500">Creada por</dt><dd className="font-medium">{a.creador?.name ?? 'Sistema'}</dd></div>
          {cerrada && <div><dt className="text-slate-500">Validada por Gerencia</dt><dd className="font-medium">{a.validador?.name ?? '—'}</dd></div>}
        </dl>
        {a.motivo_rechazo && <Aviso>Evidencia rechazada: {a.motivo_rechazo}</Aviso>}
        <section className="rounded-lg border border-slate-200 p-3">
          <h3 className="mb-2 font-semibold text-slate-700">Responsable y fecha límite</h3>
          <div className="grid gap-3 sm:grid-cols-3">
            <select aria-label="Responsable" disabled={cerrada || !p.includes('editar')} className={campo} value={responsable} onChange={(e) => setResponsable(e.target.value)}><option value="">Sin asignar</option>{personas.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select>
            <input aria-label="Fecha límite" type="date" disabled={cerrada || !p.includes('editar')} className={campo} value={limite} onChange={(e) => setLimite(e.target.value)} />
            {!cerrada && p.includes('editar') && <Boton variante="borde" disabled={ocupado} onClick={() => void asignar()}>Guardar asignación</Boton>}
          </div>
        </section>
        <section className="rounded-lg border border-slate-200 p-3">
          <h3 className="mb-2 font-semibold text-slate-700">Avance declarado: {a.estado === 'Abierta' && p.includes('editar') ? avance : a.avance} %</h3>
          {a.estado === 'Abierta' && p.includes('editar') ? (
            <div className="space-y-2">
              <input type="range" min={0} max={100} step={10} aria-label="Avance declarado" value={avance} onChange={(e) => setAvance(Number(e.target.value))} className="w-full" />
              <textarea rows={2} aria-label="Comentarios" placeholder="Comentarios" className={campo} value={comentarios} onChange={(e) => setComentarios(e.target.value)} />
              <Boton variante="borde" disabled={ocupado} onClick={() => void guardarAvance()}>Guardar avance</Boton>
            </div>
          ) : a.comentarios && <p className="text-slate-700">{a.comentarios}</p>}
        </section>
        <section className="rounded-lg border border-slate-200 p-3">
          <h3 className="mb-2 font-semibold text-slate-700">Evidencia</h3>
          {a.referencia_evidencia && <p className="mb-2 text-slate-700">Referencia: {a.referencia_evidencia}</p>}
          {a.tiene_archivo && <button type="button" className="mb-2 text-corp hover:underline" onClick={() => descargar(`/alertas/${a.id}/sustento`, a.sustento_nombre || 'evidencia').catch((e: Error) => setError(e.message))}>{a.sustento_nombre || 'Descargar evidencia'}</button>}
          {a.estado === 'Abierta' && (soyResponsable || p.includes('editar')) && p.includes('editar') && (
            <div className="space-y-2">
              <input type="file" aria-label="Archivo de evidencia" onChange={(e) => e.target.files?.[0] && void subir(e.target.files[0])} className="block text-xs" />
              <input aria-label="Referencia de la evidencia" placeholder="Referencia (n.º de voucher, comprobante, correo…)" className={campo} value={referencia} onChange={(e) => setReferencia(e.target.value)} />
              {!a.tiene_archivo && <label className="flex items-center gap-2 text-xs text-slate-600"><input type="checkbox" checked={sinArchivo} onChange={(e) => setSinArchivo(e.target.checked)} />Solo hay referencia, sin archivo</label>}
              <Boton disabled={ocupado || referencia.trim().length < 5 || (!a.tiene_archivo && !sinArchivo)} onClick={() => void accion('regularizar', { referencia_evidencia: referencia.trim(), sin_archivo: sinArchivo })}>Marcar regularizada</Boton>
            </div>
          )}
          {a.estado === 'Con evidencia' && p.includes('validar') && (
            <div className="mt-2"><label className="block text-xs font-medium text-slate-700" htmlFor="motivo-rechazo">Motivo, si rechaza la evidencia (mín. 10 caracteres)</label><textarea id="motivo-rechazo" rows={2} className={campo} value={motivo} onChange={(e) => setMotivo(e.target.value)} /></div>
          )}
          {cerrada && <p className="text-emerald-700">Alerta cerrada y validada.</p>}
          {a.estado === 'Con evidencia' && !p.includes('validar') && <p className="text-slate-500">Pendiente de validación de Gerencia.</p>}
        </section>
      </div>
    </Modal>
  )
}

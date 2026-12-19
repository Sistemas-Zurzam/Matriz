import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { Paginador } from '@/components/Paginador'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, descargar, type Autor } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Alerta {
  id: number; tipo: string; titulo: string; descripcion: string | null; ntv: string | null; importe: string | null; prioridad: 'Alta' | 'Media' | 'Baja'
  estado: 'Abierta' | 'Con evidencia' | 'Cerrada'; fecha_limite: string | null; vencida: boolean; responsable_id: number | null; responsable?: Autor
  referencia_evidencia: string | null; motivo_rechazo: string | null; tiene_archivo: boolean; sustento_nombre: string | null
  area?: string | null; origen_recurso: string | null; origen_id: number | null; creador?: Autor; validador?: Autor; empresa_id: number | null
}
interface Resumen { abiertas: number; con_evidencia: number; cerradas: number; vencidas: number; mias: number }
interface Persona { id: number; name: string }

const fecha = (f?: string | null) => (f ? f.slice(0, 10).split('-').reverse().join('/') : 'Sin fecha')
const PRIO = { Alta: 'bg-red-100 text-red-800', Media: 'bg-amber-100 text-amber-800', Baja: 'bg-slate-100 text-slate-600' }
const campo = 'w-full rounded-lg border border-slate-200 px-3 py-2 text-sm shadow-sm outline-none focus:border-corp focus:ring-2 focus:ring-corp/20'

function Tarjeta({ titulo, valor, activo, onClick, alerta }: { titulo: string; valor: number; activo: boolean; onClick: () => void; alerta?: boolean }) {
  return (
    <button type="button" onClick={onClick} className={cn('rounded-[20px] border bg-white p-5 text-left transition', activo ? 'border-azul-600 ring-2 ring-azul-600/15' : 'border-slate-100 hover:border-slate-200', alerta && valor && 'bg-red-50')}>
      <div className="text-sm font-medium text-slate-600">{titulo}</div>
      <div className={cn('mt-2 text-[28px] leading-10 font-semibold tracking-[-0.01em] tabular-nums', alerta && valor ? 'text-error' : 'text-marino-950')}>{valor}</div>
    </button>
  )
}

export function Alertas() {
  const { user } = useAuth()
  const p = user?.permisos?.alertas ?? []
  const [datos, setDatos] = useState<{ data: Alerta[]; resumen: Resumen; current_page: number; last_page: number; total: number; from: number | null; to: number | null } | null>(null)
  const [n, setN] = useState(1)
  const [personas, setPersonas] = useState<Persona[]>([])
  const [vista, setVista] = useState<'' | 'Abierta' | 'Con evidencia' | 'Cerrada' | 'vencidas' | 'mias'>('')
  const [error, setError] = useState('')
  const [abierta, setAbierta] = useState<Alerta | 'nueva' | null>(null)

  const cargar = useCallback(async () => {
    const f = vista === 'vencidas' ? '&vencidas=1' : vista === 'mias' ? '&mias=1' : vista ? `&estado=${encodeURIComponent(vista)}` : ''
    try { setDatos(await api(`/alertas?page=${n}&por_pagina=15${f}`)); setError('') } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cargar') }
  }, [vista, n])
  useEffect(() => { setN(1) }, [vista])
  useEffect(() => { void cargar() }, [cargar])
  useEffect(() => { api<Persona[]>('/alertas/responsables').then(setPersonas).catch(() => undefined) }, [])

  const r = datos?.resumen
  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <div className="mb-1.5 text-xs leading-4 font-semibold tracking-[0.06em] text-azul-600 uppercase">Dirección · Alertas</div>
          <h1>Alertas y planes de acción</h1>
          <p className="mt-1.5 text-sm text-slate-600">Cada alerta tiene responsable, fecha límite y evidencia; la regulariza el responsable y la cierra Gerencia.</p>
        </div>
        {p.includes('crear') && <Boton onClick={() => setAbierta('nueva')}>Nueva alerta</Boton>}
      </div>
      {error && <Aviso>{error}</Aviso>}
      {r && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
          <Tarjeta titulo="Abiertas" valor={r.abiertas} activo={vista === 'Abierta'} onClick={() => setVista(vista === 'Abierta' ? '' : 'Abierta')} />
          <Tarjeta titulo="Con evidencia" valor={r.con_evidencia} activo={vista === 'Con evidencia'} onClick={() => setVista(vista === 'Con evidencia' ? '' : 'Con evidencia')} />
          <Tarjeta titulo="Vencidas" valor={r.vencidas} alerta activo={vista === 'vencidas'} onClick={() => setVista(vista === 'vencidas' ? '' : 'vencidas')} />
          <Tarjeta titulo="Asignadas a mí" valor={r.mias} activo={vista === 'mias'} onClick={() => setVista(vista === 'mias' ? '' : 'mias')} />
          <Tarjeta titulo="Cerradas" valor={r.cerradas} activo={vista === 'Cerrada'} onClick={() => setVista(vista === 'Cerrada' ? '' : 'Cerrada')} />
        </div>
      )}
      <div className="overflow-x-auto rounded-xl border border-slate-100 bg-white">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="p-3">Prioridad</th><th className="p-3">Alerta</th><th className="p-3">Responsable</th><th className="p-3">Fecha límite</th><th className="p-3">Estado</th></tr></thead>
          <tbody>
            {datos?.data.map((a) => (
              <tr key={a.id} className="cursor-pointer border-t border-slate-100 hover:bg-slate-50" onClick={() => setAbierta(a)}>
                <td className="p-3"><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-medium', PRIO[a.prioridad])}>{a.prioridad}</span></td>
                <td className="p-3"><div className="font-medium text-slate-800">{a.titulo}</div><div className="text-xs text-slate-500">{a.area ? `${a.area} · ` : ''}{a.ntv ? `NTV ${a.ntv} · ` : ''}{a.importe ? `S/ ${importe(a.importe)} · ` : ''}{a.tipo}</div></td>
                <td className="p-3">{a.responsable?.name ?? <span className="text-amber-700">Sin asignar</span>}</td>
                <td className={cn('p-3 whitespace-nowrap', a.vencida && 'font-semibold text-red-700')}>{fecha(a.fecha_limite)}{a.vencida && ' · vencida'}</td>
                <td className="p-3"><Chip valor={a.estado} /></td>
              </tr>
            ))}
            {datos && datos.data.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-slate-500">No hay alertas en esta vista.</td></tr>}
          </tbody>
        </table>
      </div>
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
            <label className="block text-sm"><span className="mb-1 block font-medium">Prioridad</span><select className={campo} value={prioridad} onChange={(e) => setPrioridad(e.target.value)}><option>Alta</option><option>Media</option><option>Baja</option></select></label>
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
  const accion = (ruta: string, cuerpo?: object) => llamar(async () => { setA(await api<Alerta>(`/alertas/${a.id}/${ruta}`, { method: 'POST', body: cuerpo ? JSON.stringify(cuerpo) : undefined })); setMotivo('') })
  const subir = (f: File) => llamar(async () => {
    const fd = new FormData(); fd.append('archivo', f)
    await api(`/alertas/${a.id}/sustento`, { method: 'POST', body: fd })
    setA({ ...a, tiene_archivo: true, sustento_nombre: f.name })
  })

  return (
    <Modal eyebrow={`Alerta · ${a.tipo}`} titulo={a.titulo} subtitulo={<span className="flex items-center gap-2"><Chip valor={a.estado} /><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-medium', PRIO[a.prioridad])}>{a.prioridad}</span></span>} onClose={onClose} pie={<>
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

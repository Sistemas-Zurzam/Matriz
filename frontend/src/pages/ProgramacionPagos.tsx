import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Paginador } from '@/components/Paginador'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

type Estado = 'Propuesto' | 'Primera aprobación' | 'Autorizado' | 'Pagado' | 'Rechazado'
interface Pago {
  id: number; empresa_id: number; empresa?: { razon_social: string } | null; beneficiario: string; concepto: string; importe: string; moneda: string; fecha_programada: string; estado: Estado
  creado_por: number | null; aprobado_1_por: number | null; primera_aprobacion?: { name: string } | null; segunda_aprobacion?: { name: string } | null
  motivo_rechazo: string | null; referencia_pago: string | null; requiere_doble: boolean; creador?: { name: string } | null
}
interface Datos { umbral_doble: number; resumen: { por_aprobar: number; autorizado: number; pagado: number; caja_disponible: number | null; cubre_autorizado: boolean | null }; pagos: Pago[]; pagina: { actual: number; ultima: number; total: number; desde: number | null; hasta: number | null } }
interface Sugerido { id: number; empresa_id: number; empresa: string | null; beneficiario: string; concepto: string; importe: number; fecha_vencimiento: string }

const COLOR: Record<Estado, string> = { Propuesto: 'bg-slate-100 text-slate-700', 'Primera aprobación': 'bg-amber-100 text-amber-800', Autorizado: 'bg-blue-100 text-blue-800', Pagado: 'bg-emerald-100 text-emerald-800', Rechazado: 'bg-red-100 text-red-800' }
const fecha = (f: string) => f.slice(0, 10).split('-').reverse().join('/')

function Tarjeta({ t, v, n }: { t: string; v: string; n?: string }) {
  return <div className="rounded-[20px] border border-slate-100 bg-white p-5"><div className="text-xs font-semibold tracking-wide text-slate-500 uppercase">{t}</div><div className="mt-1 text-xl font-semibold tabular-nums">{v}</div>{n && <div className="text-xs text-slate-500">{n}</div>}</div>
}

export default function ProgramacionPagos() {
  const { user } = useAuth()
  const [d, setD] = useState<Datos | null>(null)
  const [sug, setSug] = useState<Sugerido[]>([])
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [estado, setEstado] = useState('')
  const [n, setN] = useState(1)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [nuevo, setNuevo] = useState(false)
  const [accion, setAccion] = useState<{ tipo: 'rechazar' | 'pagar'; pago: Pago } | null>(null)
  const p = user?.permisos?.['pagos-programados'] ?? []
  const puedeCrear = p.includes('crear')

  const cargar = useCallback(() => {
    api<Datos>(`/pagos-programados?page=${n}&por_pagina=15${estado ? `&estado=${encodeURIComponent(estado)}` : ''}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
    puedeCrear && api<Sugerido[]>('/pagos-programados/sugeridos').then(setSug).catch(() => setSug([]))
  }, [estado, puedeCrear, n])
  useEffect(() => { setN(1) }, [estado])
  useEffect(() => { cargar() }, [cargar])
  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  if (!user) return null

  async function llamar(ruta: string, cuerpo?: object, msg?: string) {
    try { await api(ruta, { method: 'POST', body: JSON.stringify(cuerpo ?? {}) }); setOk(msg ?? 'Listo.'); setError(''); setAccion(null); setNuevo(false); cargar() } catch (e) { setError((e as Error).message); setOk('') }
  }
  const programar = (s: Sugerido) => llamar('/pagos-programados', { empresa_id: s.empresa_id, cobro_pago_id: s.id, beneficiario: s.beneficiario, concepto: s.concepto, importe: s.importe, fecha_programada: s.fecha_vencimiento < new Date().toLocaleDateString('en-CA') ? new Date().toLocaleDateString('en-CA') : s.fecha_vencimiento }, 'Pago propuesto para aprobación.')

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto"><div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div><h1 className="text-2xl font-semibold">Programación de pagos</h1>
          <p className="text-sm text-slate-500">Tesorería propone, otra persona aprueba. Desde S/ {d ? importe(d.umbral_doble) : '…'} hacen falta dos aprobadores distintos.</p></div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Estado</span>
          <select value={estado} onChange={(e) => setEstado(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todos</option>{['Propuesto', 'Primera aprobación', 'Autorizado', 'Pagado', 'Rechazado'].map((x) => <option key={x}>{x}</option>)}</select></label>
        {puedeCrear && <Boton onClick={() => setNuevo(true)}>Proponer pago</Boton>}
      </header>
      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}
      {d && (
        <>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Tarjeta t="Por aprobar" v={`S/ ${importe(d.resumen.por_aprobar)}`} />
            <Tarjeta t="Autorizado por pagar" v={`S/ ${importe(d.resumen.autorizado)}`} n={d.resumen.cubre_autorizado === null ? 'Sin corte de Bancos y caja' : d.resumen.cubre_autorizado ? 'La caja lo cubre' : 'La caja NO alcanza para cubrirlo'} />
            <Tarjeta t="Caja disponible" v={d.resumen.caja_disponible === null ? '—' : `S/ ${importe(d.resumen.caja_disponible)}`} n="Último corte de Bancos y caja" />
            <Tarjeta t="Pagado" v={`S/ ${importe(d.resumen.pagado)}`} />
          </div>
          {sug.length > 0 && (
            <section className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm" data-testid="sugeridos">
              <h2 className="mb-2 font-semibold text-amber-900">Cuentas por pagar que vencen en 14 días y no están programadas ({sug.length})</h2>
              <ul className="space-y-1">{sug.slice(0, 8).map((s) => (
                <li key={s.id} className="flex flex-wrap items-center gap-2"><span className="mr-auto text-amber-900">{fecha(s.fecha_vencimiento)} · {s.beneficiario} · {s.concepto} · S/ {importe(s.importe)}{s.empresa ? ` · ${s.empresa}` : ''}</span><Boton variante="borde" onClick={() => void programar(s)}>Programar</Boton></li>
              ))}</ul>
            </section>
          )}
          <div className="overflow-x-auto rounded-xl border border-slate-100 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="px-3 py-2.5">Fecha</th><th className="px-3 py-2.5">Empresa</th><th className="px-3 py-2.5">Beneficiario / concepto</th><th className="px-3 py-2.5 text-right">Importe</th><th className="px-3 py-2.5">Estado</th><th className="px-3 py-2.5">Aprobaciones</th><th className="px-3 py-2.5" /></tr></thead>
              <tbody>
                {d.pagos.map((x) => (
                  <tr key={x.id} className="border-t border-slate-100">
                    <td className="px-3 py-2">{fecha(x.fecha_programada)}</td><td className="px-3 py-2 text-slate-600">{x.empresa?.razon_social}</td>
                    <td className="px-3 py-2"><div className="font-medium">{x.beneficiario}</div><div className="text-xs text-slate-500">{x.concepto}</div></td>
                    <td className="px-3 py-2 text-right tabular-nums">{x.moneda === 'PEN' ? 'S/' : x.moneda} {importe(x.importe)}{x.requiere_doble && <div className="text-xs text-amber-700">doble aprobación</div>}</td>
                    <td className="px-3 py-2"><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', COLOR[x.estado])}>{x.estado}</span>{x.motivo_rechazo && <div className="mt-1 text-xs text-red-700">{x.motivo_rechazo}</div>}{x.referencia_pago && <div className="mt-1 text-xs text-slate-500">Ref. {x.referencia_pago}</div>}</td>
                    <td className="px-3 py-2 text-xs text-slate-600">Propuso: {x.creador?.name ?? '—'}{x.primera_aprobacion && <div>1.ª: {x.primera_aprobacion.name}</div>}{x.segunda_aprobacion && <div>2.ª: {x.segunda_aprobacion.name}</div>}</td>
                    <td className="space-x-1.5 px-3 py-2 text-right whitespace-nowrap">
                      {p.includes('aprobar') && ['Propuesto', 'Primera aprobación'].includes(x.estado) && x.creado_por !== user.id && x.aprobado_1_por !== user.id && <Boton onClick={() => void llamar(`/pagos-programados/${x.id}/aprobar`, {}, 'Aprobación registrada.')}>Aprobar</Boton>}
                      {p.includes('aprobar') && ['Propuesto', 'Primera aprobación'].includes(x.estado) && x.creado_por !== user.id && <Boton variante="borde" onClick={() => setAccion({ tipo: 'rechazar', pago: x })}>Rechazar</Boton>}
                      {p.includes('editar') && x.estado === 'Autorizado' && <Boton onClick={() => setAccion({ tipo: 'pagar', pago: x })}>Registrar pago</Boton>}
                    </td>
                  </tr>
                ))}
                {d.pagos.length === 0 && <tr><td colSpan={7} className="px-3 py-8 text-center text-slate-500">No hay pagos programados.</td></tr>}
              </tbody>
            </table>
          </div>
          <Paginador actual={d.pagina.actual} ultima={d.pagina.ultima} total={d.pagina.total} desde={d.pagina.desde} hasta={d.pagina.hasta} onCambio={setN} />
        </>
      )}
      {nuevo && <NuevoModal empresas={empresas} onClose={() => setNuevo(false)} onGuardar={(c) => llamar('/pagos-programados', c, 'Pago propuesto para aprobación.')} />}
      {accion && <AccionModal accion={accion} onClose={() => setAccion(null)} onEnviar={(c) => llamar(`/pagos-programados/${accion.pago.id}/${accion.tipo}`, c, accion.tipo === 'pagar' ? 'Pago registrado.' : 'Pago rechazado.')} />}
    </div>
  )
}

function NuevoModal({ empresas, onClose, onGuardar }: { empresas: EmpresaMin[]; onClose: () => void; onGuardar: (c: object) => void }) {
  const [c, setC] = useState({ empresa_id: '', beneficiario: '', concepto: '', importe: '', fecha_programada: new Date().toLocaleDateString('en-CA') })
  const set = (k: string, v: string) => setC({ ...c, [k]: v })
  const campo = 'w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2'
  return (
    <Modal eyebrow="Programación de pagos" titulo="Proponer pago" onClose={onClose} ancho="max-w-lg" pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => onGuardar({ ...c, empresa_id: Number(c.empresa_id), importe: Number(c.importe) })}>Proponer</Boton></>}>
      <div className="space-y-3 text-sm">
        <label className="block"><span className="mb-1 block font-medium">Empresa</span><select aria-label="Empresa" value={c.empresa_id} onChange={(e) => set('empresa_id', e.target.value)} className={campo}><option value="">Elegir…</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="block"><span className="mb-1 block font-medium">Beneficiario</span><input value={c.beneficiario} onChange={(e) => set('beneficiario', e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Concepto</span><input value={c.concepto} onChange={(e) => set('concepto', e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Importe (S/)</span><input type="number" value={c.importe} onChange={(e) => set('importe', e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Fecha programada</span><input type="date" value={c.fecha_programada} onChange={(e) => set('fecha_programada', e.target.value)} className={campo} /></label>
      </div>
    </Modal>
  )
}

function AccionModal({ accion, onClose, onEnviar }: { accion: { tipo: 'rechazar' | 'pagar'; pago: Pago }; onClose: () => void; onEnviar: (c: object) => void }) {
  const [t, setT] = useState('')
  const rech = accion.tipo === 'rechazar'
  return (
    <Modal eyebrow="Programación de pagos" titulo={rech ? 'Rechazar pago' : 'Registrar pago'} onClose={onClose} ancho="max-w-md" pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => onEnviar(rech ? { motivo: t } : { referencia: t })}>{rech ? 'Rechazar' : 'Registrar'}</Boton></>}>
      <label className="block text-sm"><span className="mb-1 block font-medium">{rech ? 'Motivo (mínimo 10 caracteres)' : 'Referencia de la operación o constancia'}</span>
        <textarea rows={3} aria-label={rech ? 'Motivo' : 'Referencia'} value={t} onChange={(e) => setT(e.target.value)} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
      <p className="mt-2 text-xs text-slate-500">{accion.pago.beneficiario} · S/ {importe(accion.pago.importe)}</p>
    </Modal>
  )
}

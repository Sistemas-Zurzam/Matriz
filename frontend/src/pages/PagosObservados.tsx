import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, descargar, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

type Prioridad = 'Alta' | 'Media' | 'Baja'
type EstadoSustento = 'Pendiente' | 'Sustentado' | 'Conforme'
interface Pago {
  id: number; fecha: string; empresa: string | null; cuenta: string | null; concepto: string; nro_documento: string | null; importe: number
  categoria: string | null; beneficiario: string | null; motivos: string[]; que_falta: string[]; prioridad: Prioridad
  sustento_estado: EstadoSustento; sustento: string | null; observacion_pago: string | null; tiene_archivo: boolean; sustento_nombre: string | null
  sustentado_por: number | null
}
interface Ajustes { umbral_alta: number; umbral_media: number; categorias_genericas: string[]; caja_minima?: number | null; caja_minima_empresas?: Record<string, number> }
interface Datos {
  ajustes: Ajustes
  tarjetas: { pendiente: { monto: number; cantidad: number; porcentaje_egresos: number | null }; prioridad_alta: { monto: number; cantidad: number }; sustentados: { monto: number; cantidad: number }; total_egresos: number }
  puntos_a_revisar: { mayores_a_umbral: { cantidad: number; monto: number; umbral: number }; sin_beneficiario: number; repetidos: { mensaje: string }[]; documentos_a_solicitar: string[] }
  pagos: Pago[]
}

const fecha = (f: string) => f.slice(0, 10).split('-').reverse().join('/')
const PRIO: Record<Prioridad, string> = { Alta: 'bg-red-100 text-red-800', Media: 'bg-amber-100 text-amber-800', Baja: 'bg-slate-100 text-slate-600' }
const EST: Record<EstadoSustento, string> = { Pendiente: 'bg-slate-100 text-slate-600', Sustentado: 'bg-blue-100 text-blue-800', Conforme: 'bg-emerald-100 text-emerald-800' }

function Tarjeta({ titulo, valor, nota }: { titulo: string; valor: string; nota?: string }) {
  return (
    <div className="rounded-[20px] border border-slate-100 bg-white p-5">
      <div className="text-sm text-slate-500">{titulo}</div><div className="mt-1.5 text-xl font-semibold tabular-nums">{valor}</div>{nota && <div className="text-xs text-slate-400">{nota}</div>}
    </div>
  )
}

function Detalle({ pago, puedeEditar, puedeValidar, yo, onClose, onCambio }: { pago: Pago; puedeEditar: boolean; puedeValidar: boolean; yo: number; onClose: () => void; onCambio: (m: string) => void }) {
  const [p, setP] = useState(pago)
  const [benef, setBenef] = useState(pago.beneficiario ?? '')
  const [ref, setRef] = useState(pago.sustento ?? '')
  const [obs, setObs] = useState(pago.observacion_pago ?? '')
  const [error, setError] = useState('')
  const bloqueado = p.sustento_estado === 'Conforme'

  async function llamar(ruta: string, cuerpo?: BodyInit | Record<string, unknown>, ok?: string) {
    setError('')
    try {
      const body = cuerpo instanceof FormData ? cuerpo : cuerpo ? JSON.stringify(cuerpo) : undefined
      const r = await api<Pago>(`/pagos-observados/${p.id}/${ruta}`, { method: 'POST', body })
      setP({ ...p, ...r } as Pago)
      if (ok) onCambio(ok)
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }

  return (
    <Modal eyebrow={`Pago del ${fecha(p.fecha)}`} titulo={`S/ ${importe(p.importe)} · ${p.concepto}`} subtitulo={`${p.empresa ?? ''} · ${p.cuenta ?? ''}${p.nro_documento ? ` · operación ${p.nro_documento}` : ''}`} onClose={onClose} ancho="max-w-2xl"
      pie={<><Boton variante="borde" onClick={onClose}>Cerrar</Boton>
        {puedeEditar && p.sustento_estado !== 'Conforme' && <Boton onClick={() => void llamar('sustentar', { beneficiario: benef, sustento: ref, observacion_pago: obs }, 'Pago marcado como sustentado.')}>Marcar sustentado</Boton>}
        {puedeValidar && p.sustento_estado === 'Sustentado' && p.sustentado_por !== yo && <Boton onClick={() => void llamar('conforme', undefined, 'Conformidad registrada.')}>Dar conformidad</Boton>}
        {puedeValidar && p.sustento_estado !== 'Pendiente' && <Boton variante="borde" onClick={() => { const motivo = window.prompt('Motivo de la reapertura (mínimo 10 caracteres):'); if (motivo) void llamar('reabrir', { motivo }, 'Sustento reabierto.') }}>Reabrir</Boton>}</>}>
      <div className="space-y-4 text-sm">
        {error && <Aviso>{error}</Aviso>}
        <div className="flex flex-wrap items-center gap-2"><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', PRIO[p.prioridad])}>Prioridad {p.prioridad.toLowerCase()}</span>
          <span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', EST[p.sustento_estado])}>{p.sustento_estado}</span></div>
        {p.que_falta.length > 0 && <div><div className="mb-1 font-medium text-slate-700">Qué falta</div><ul className="list-disc pl-5 text-slate-600">{p.que_falta.map((x) => <li key={x}>{x}</li>)}</ul></div>}
        <label className="block"><span className="mb-1 block font-medium text-slate-700">Beneficiario</span>
          <input value={benef} onChange={(e) => setBenef(e.target.value)} disabled={!puedeEditar || bloqueado} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <label className="block"><span className="mb-1 block font-medium text-slate-700">Referencia del documento de sustento (factura, contrato, recibo)</span>
          <input value={ref} onChange={(e) => setRef(e.target.value)} disabled={!puedeEditar || bloqueado} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <label className="block"><span className="mb-1 block font-medium text-slate-700">Observación</span>
          <textarea value={obs} onChange={(e) => setObs(e.target.value)} disabled={!puedeEditar || bloqueado} rows={2} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <div>
          <div className="mb-1 font-medium text-slate-700">Archivo de sustento</div>
          {p.tiene_archivo && <button className="mr-3 text-corp underline" onClick={() => descargar(`/movimientos-bancarios/${p.id}/sustento`, p.sustento_nombre || 'sustento').catch((e: Error) => setError(e.message))}>{p.sustento_nombre || 'Descargar archivo'}</button>}
          {puedeEditar && !bloqueado && <input type="file" aria-label="Subir archivo de sustento" accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.docx,.doc" onChange={(e) => { const f = e.target.files?.[0]; if (f) { const fd = new FormData(); fd.append('archivo', f); void llamar('archivo', fd, 'Archivo adjuntado.') } }} />}
        </div>
      </div>
    </Modal>
  )
}

function AjustesModal({ ajustes, onClose, onGuardado }: { ajustes: Ajustes; onClose: () => void; onGuardado: () => void }) {
  const [alta, setAlta] = useState(String(ajustes.umbral_alta))
  const [media, setMedia] = useState(String(ajustes.umbral_media))
  const [cats, setCats] = useState(ajustes.categorias_genericas.join('\n'))
  const [error, setError] = useState('')
  const [piso, setPiso] = useState(ajustes.caja_minima == null ? '' : String(ajustes.caja_minima))
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [pisos, setPisos] = useState<Record<string, string>>(Object.fromEntries(Object.entries(ajustes.caja_minima_empresas ?? {}).map(([k, v]) => [k, String(v)])))
  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  async function guardar() {
    setError('')
    try {
      await api('/pagos-observados/ajustes', { method: 'PUT', body: JSON.stringify({ umbral_alta: Number(alta), umbral_media: Number(media), categorias_genericas: cats.split('\n').map((x) => x.trim()).filter(Boolean), caja_minima: piso === '' ? null : Number(piso), caja_minima_empresas: Object.fromEntries(Object.entries(pisos).filter(([, v]) => v !== '').map(([k, v]) => [k, Number(v)])) }) })
      onGuardado()
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar') }
  }
  return (
    <Modal eyebrow="Pagos observados" titulo="Umbrales y categorías genéricas" onClose={onClose} ancho="max-w-lg" pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => void guardar()}>Guardar</Boton></>}>
      <div className="space-y-4 text-sm">
        {error && <Aviso>{error}</Aviso>}
        <label className="block"><span className="mb-1 block font-medium">Prioridad alta desde (S/)</span><input type="number" value={alta} onChange={(e) => setAlta(e.target.value)} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <label className="block"><span className="mb-1 block font-medium">Prioridad media desde (S/)</span><input type="number" value={media} onChange={(e) => setMedia(e.target.value)} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <label className="block"><span className="mb-1 block font-medium">Categorías genéricas (una por línea)</span><textarea rows={4} value={cats} onChange={(e) => setCats(e.target.value)} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <fieldset className="space-y-2 border-t border-slate-200 pt-3"><legend className="font-medium">Caja mínima (alerta en el resumen si el flujo a 30 días baja de este piso)</legend>
          <label className="block"><span className="mb-1 block text-slate-600">Grupo (S/)</span><input type="number" aria-label="Caja mínima del grupo" value={piso} onChange={(e) => setPiso(e.target.value)} placeholder="Sin piso" className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
          {empresas.map((e) => <label key={e.id} className="block"><span className="mb-1 block text-slate-600">{e.razon_social} (S/)</span><input type="number" aria-label={`Caja mínima ${e.razon_social}`} value={pisos[String(e.id)] ?? ''} onChange={(ev) => setPisos({ ...pisos, [String(e.id)]: ev.target.value })} placeholder="Sin piso" className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>)}
        </fieldset>
      </div>
    </Modal>
  )
}

/** Anexo para imprimir: qué falta sustentar y qué documentos solicitar. No afirma irregularidades. */
function imprimirAnexo(pagos: Pago[], titulo: string) {
  const esc = (t: string) => t.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c] ?? c)
  const filas = pagos.filter((p) => p.sustento_estado === 'Pendiente').map((p) => `<tr><td>${fecha(p.fecha)}</td><td>${esc(p.empresa ?? '')}<br><small>${esc(p.cuenta ?? '')}</small></td><td>${esc(p.concepto)}</td><td style="text-align:right">${importe(p.importe)}</td><td>${p.prioridad}</td><td><ul>${p.que_falta.map((x) => `<li>${esc(x)}</li>`).join('')}</ul></td></tr>`).join('')
  const w = window.open('', '_blank')
  if (!w) return
  w.document.write(`<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Anexo de pagos observados</title><style>body{font:13px sans-serif;margin:24px;color:#0f172a}table{border-collapse:collapse;width:100%}th,td{border:1px solid #cbd5e1;padding:6px;vertical-align:top;text-align:left}th{background:#f1f5f9}ul{margin:0;padding-left:16px}p.nota{color:#475569}</style></head><body><h2>Anexo: pagos con sustento por completar</h2><p>${esc(titulo)}</p><p class="nota">Este anexo indica qué información o documentos faltan para sustentar cada pago. No afirma que exista una irregularidad.</p><table><thead><tr><th>Fecha</th><th>Empresa / cuenta</th><th>Concepto</th><th>Importe (S/)</th><th>Prioridad</th><th>Puntos a revisar y documentos a solicitar</th></tr></thead><tbody>${filas || '<tr><td colspan="6">No hay pagos pendientes de sustento.</td></tr>'}</tbody></table><script>window.onload=()=>window.print()</script></body></html>`)
  w.document.close()
}

export default function PagosObservados() {
  const { user } = useAuth()
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [f, setF] = useState({ empresa_id: '', periodo: '', prioridad: '', estado: '' })
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [abierto, setAbierto] = useState<Pago | null>(null)
  const [ajustes, setAjustes] = useState(false)
  const p = user?.permisos?.['movimientos-bancarios'] ?? []

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  const cargar = useCallback(() => {
    const q = new URLSearchParams(Object.entries(f).filter(([, v]) => v))
    api<Datos>(`/pagos-observados?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [f])
  useEffect(() => { cargar() }, [cargar])
  if (!user) return null
  const puedeAjustar = user.role === 'gerencia' || p.includes('aprobar')
  const asignarSustento = async () => {
    try {
      await api('/pagos-observados/plan-accion', { method: 'POST', body: JSON.stringify({ periodo: f.periodo, empresa_id: f.empresa_id || null }) })
      setOk('Plan de acción asignado a Tesorería (plazo 7 días). Se sigue en Alertas y planes de acción.'); setError('')
    } catch (e) { setError((e as Error).message) }
  }
  const t = d?.tarjetas
  const sel = (k: keyof typeof f, v: string) => setF({ ...f, [k]: v })

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto"><div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div><h1 className="text-2xl font-semibold">Pagos observados</h1>
          <p className="text-sm text-slate-500">Egresos del banco a los que les falta categoría, beneficiario o sustento. Indica qué falta; no acusa nada.</p></div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={f.empresa_id} onChange={(e) => sel('empresa_id', e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todas</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Mes</span><input type="month" value={f.periodo} onChange={(e) => sel('periodo', e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2" /></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Prioridad</span>
          <select value={f.prioridad} onChange={(e) => sel('prioridad', e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todas</option><option>Alta</option><option>Media</option><option>Baja</option></select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Sustento</span>
          <select value={f.estado} onChange={(e) => sel('estado', e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todos</option><option>Pendiente</option><option>Sustentado</option><option>Conforme</option></select></label>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}

      {d && t && (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Tarjeta titulo="Pendiente de sustento" valor={`S/ ${importe(t.pendiente.monto)}`} nota={`${t.pendiente.cantidad} pago(s)`} />
            <Tarjeta titulo="% de los egresos" valor={t.pendiente.porcentaje_egresos === null ? '—' : `${t.pendiente.porcentaje_egresos} %`} nota={`Egresos del periodo: S/ ${importe(t.total_egresos)}`} />
            <Tarjeta titulo="Prioridad alta" valor={`S/ ${importe(t.prioridad_alta.monto)}`} nota={`${t.prioridad_alta.cantidad} pago(s) desde S/ ${importe(d.ajustes.umbral_alta)}`} />
            <Tarjeta titulo="Ya sustentados" valor={`S/ ${importe(t.sustentados.monto)}`} nota={`${t.sustentados.cantidad} pago(s)`} />
          </div>
          <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm" data-testid="puntos-a-revisar">
            <div className="mb-1 font-semibold text-amber-900">Puntos a revisar</div>
            <ul className="list-disc space-y-1 pl-5 text-amber-900">
              <li>{d.puntos_a_revisar.mayores_a_umbral.cantidad} pago(s) pendientes desde S/ {importe(d.puntos_a_revisar.mayores_a_umbral.umbral)}, por S/ {importe(d.puntos_a_revisar.mayores_a_umbral.monto)}.</li>
              <li>{d.puntos_a_revisar.sin_beneficiario} pago(s) pendientes sin beneficiario identificado.</li>
              {d.puntos_a_revisar.repetidos.map((r) => <li key={r.mensaje}>{r.mensaje}</li>)}
            </ul>
            <div className="mt-2 text-amber-900"><span className="font-medium">Documentos a solicitar:</span> {d.puntos_a_revisar.documentos_a_solicitar.join(' · ')}.</div>
          </div>
          <div className="flex flex-wrap gap-2">
            <Boton variante="borde" onClick={() => imprimirAnexo(d.pagos, `Generado el ${fecha(new Date().toLocaleDateString('en-CA'))}`)}>Imprimir anexo de puntos a revisar</Boton>
            {puedeAjustar && <Boton variante="borde" onClick={() => setAjustes(true)}>Umbrales y categorías genéricas</Boton>}
            {puedeAjustar && f.periodo && t.pendiente.cantidad > 0 && <Boton onClick={asignarSustento}>Asignar sustento a Tesorería</Boton>}
          </div>
          <div className="overflow-x-auto rounded-xl border border-slate-100 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="px-3 py-2.5">Prioridad</th><th className="px-3 py-2.5">Fecha</th><th className="px-3 py-2.5">Empresa / cuenta</th><th className="px-3 py-2.5">Concepto</th><th className="px-3 py-2.5 text-right">Importe</th><th className="px-3 py-2.5">Qué falta</th><th className="px-3 py-2.5">Sustento</th></tr></thead>
              <tbody>
                {d.pagos.map((x) => (
                  <tr key={x.id} onClick={() => setAbierto(x)} className="cursor-pointer border-t border-slate-100 hover:bg-slate-50">
                    <td className="px-3 py-2"><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', PRIO[x.prioridad])}>{x.prioridad}</span></td>
                    <td className="px-3 py-2 whitespace-nowrap">{fecha(x.fecha)}</td>
                    <td className="px-3 py-2"><div>{x.empresa}</div><div className="text-xs text-slate-500">{x.cuenta}</div></td>
                    <td className="px-3 py-2">{x.concepto}</td>
                    <td className="px-3 py-2 text-right tabular-nums">{importe(x.importe)}</td>
                    <td className="px-3 py-2 text-xs text-slate-600">{x.motivos.join(' · ') || '—'}</td>
                    <td className="px-3 py-2"><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', EST[x.sustento_estado])}>{x.sustento_estado}</span></td>
                  </tr>
                ))}
                {d.pagos.length === 0 && <tr><td colSpan={7} className="px-3 py-8 text-center text-slate-500">No hay pagos observados con estos filtros.</td></tr>}
              </tbody>
            </table>
          </div>
        </>
      )}
      {abierto && <Detalle pago={abierto} puedeEditar={p.includes('editar')} puedeValidar={p.includes('validar')} yo={user.id} onClose={() => { setAbierto(null); cargar() }} onCambio={(m) => { setOk(m); cargar() }} />}
      {ajustes && d && <AjustesModal ajustes={d.ajustes} onClose={() => setAjustes(false)} onGuardado={() => { setAjustes(false); setOk('Ajustes guardados.'); cargar() }} />}
    </div>
  )
}

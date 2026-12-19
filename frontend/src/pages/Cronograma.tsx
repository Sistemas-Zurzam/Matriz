import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Modal } from '@/components/Modal'
import { Spinner } from '@/components/Cargando'
import { Aviso, Boton } from '@/components/ui'
import { api } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Cuota {
  id: number; numero: number; fecha_vencimiento: string; capital: string; interes: string; otros: string; total: string; saldo: string
  estado: 'Pendiente' | 'Parcial' | 'Pagada'; fecha_pago: string | null; monto_pagado: string; referencia_pago: string | null; pagado_por_nombre: string | null; vencida: boolean
}
interface Datos {
  deuda: { id: number; acreedor: string; tipo: string | null; moneda: string; monto_original: string | null; capital_pendiente: string; cuota: string | null; tasa: string | null; proximo_vencimiento: string | null; cuotas_pendientes: number | null; estado_deuda: string | null }
  bloqueado: boolean
  cuotas: Cuota[]
  resumen: { cuotas: number; pagadas: number; vencidas: number; total_pagado: number; por_pagar: number; intereses_por_pagar: number }
}

interface Vista { filas: { numero: number; fecha_vencimiento: string; capital: number; interes: number; otros: number }[]; errores: { fila: number; mensaje: string }[]; avisos: string[]; total_capital: number; total_intereses: number; guardado: boolean }
const fecha = (f: string | null) => (f ? f.slice(0, 10).split('-').reverse().join('/') : '—')
const COLOR = { Pendiente: 'bg-slate-100 text-slate-700', Parcial: 'bg-amber-100 text-amber-800', Pagada: 'bg-emerald-100 text-emerald-800' }
const campo = 'w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2 text-sm'

function Tarjeta({ t, v, n }: { t: string; v: string; n?: string }) {
  return <div className="rounded-[20px] border border-slate-100 bg-white p-5"><div className="text-sm font-medium text-slate-600">{t}</div><div className="mt-2 text-[28px] leading-10 font-semibold tracking-[-0.01em] text-marino-950 tabular-nums">{v}</div>{n && <div className="text-xs text-slate-400">{n}</div>}</div>
}

export default function Cronograma() {
  const { id } = useParams()
  const { user } = useAuth()
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [pagar, setPagar] = useState<Cuota | null>(null)
  const [editar, setEditar] = useState<Cuota | null>(null)
  const [importando, setImportando] = useState(false)
  const puedeEditar = (user?.permisos?.deudas ?? []).includes('editar')

  const cargar = useCallback(() => { api<Datos>(`/deudas/${id}/cronograma`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)) }, [id])
  useEffect(() => { cargar() }, [cargar])

  const llamar = async (ruta: string, metodo: string, cuerpo: object | undefined, mensaje: string) => {
    setError(''); setOk('')
    try { setD(await api<Datos>(ruta, { method: metodo, ...(cuerpo ? { body: JSON.stringify(cuerpo) } : {}) })); setOk(mensaje) } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }

  if (!d) return error ? <Aviso>{error}</Aviso> : <Spinner />
  const { deuda: p, cuotas, resumen: r } = d
  const sinPagos = !cuotas.some((c) => Number(c.monto_pagado) > 0)
  const editable = puedeEditar && !d.bloqueado

  return (
    <div className="space-y-5">
      <header>
        <Link to="/r/deudas" className="text-sm text-corp hover:underline">← Préstamos</Link>
        <div className="mt-1 text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería · Préstamos</div>
        <h1 className="text-2xl font-semibold">Cronograma de cuotas · {p.acreedor}</h1>
        <p className="text-sm text-slate-500">{p.tipo ?? 'Préstamo'} · {p.moneda} · estado: <strong>{p.estado_deuda ?? '—'}</strong>. Cada pago que registre actualiza el capital pendiente, las cuotas que faltan y el próximo vencimiento del préstamo.</p>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}
      {d.bloqueado && <Aviso tipo="info">Este préstamo está en revisión o validado: para cambiar su cronograma pida reabrirlo.</Aviso>}

      {cuotas.length === 0 ? (
        editable ? (
          <div className="space-y-4">
            <section className="flex flex-wrap items-center gap-3 rounded-xl border border-slate-100 bg-white p-5">
              <div className="mr-auto"><h2 className="font-semibold">Cargar el cronograma del banco</h2><p className="text-sm text-slate-500">Suba el Excel o CSV que le entregó el banco. Se revisa antes de guardar.</p></div>
              <Boton onClick={() => setImportando(true)}>Importar cronograma</Boton>
            </section>
            <Generador p={p} onGenerar={(c) => void llamar(`/deudas/${id}/cronograma`, 'POST', c, 'Cronograma generado.')} />
          </div>
        ) : <p className="rounded-[20px] border border-slate-100 bg-white p-6 text-center text-slate-500">Este préstamo aún no tiene cronograma.</p>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Tarjeta t="Cuotas pagadas" v={`${r.pagadas} de ${r.cuotas}`} n={r.vencidas ? `${r.vencidas} vencida(s) sin pagar` : 'Sin cuotas vencidas'} />
            <Tarjeta t="Capital pendiente" v={`S/ ${importe(p.capital_pendiente)}`} n={p.proximo_vencimiento ? `Próxima cuota: ${fecha(p.proximo_vencimiento)}` : 'Préstamo cancelado'} />
            <Tarjeta t="Total pagado" v={`S/ ${importe(r.total_pagado)}`} />
            <Tarjeta t="Por pagar" v={`S/ ${importe(r.por_pagar)}`} n={`Incluye S/ ${importe(r.intereses_por_pagar)} de intereses`} />
          </div>
          <div className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white">
            <table className="w-full text-sm" data-testid="cuotas">
              <thead className="bg-slate-50 text-left text-slate-600"><tr>
                <th className="p-3">N.º</th><th className="p-3">Vence</th><th className="p-3 text-right">Capital</th><th className="p-3 text-right">Interés</th><th className="p-3 text-right">Otros</th><th className="p-3 text-right">Cuota</th>
                <th className="p-3">Estado</th><th className="p-3">Pago</th><th className="p-3" />
              </tr></thead>
              <tbody>
                {cuotas.map((c) => (
                  <tr key={c.id} className={cn('border-t border-slate-100', c.vencida && 'bg-red-50/60')}>
                    <td className="p-3">{c.numero}</td>
                    <td className={cn('p-3 whitespace-nowrap', c.vencida && 'font-medium text-red-700')}>{fecha(c.fecha_vencimiento)}{c.vencida && ' · vencida'}</td>
                    <td className="p-3 text-right tabular-nums">{importe(c.capital)}</td><td className="p-3 text-right tabular-nums">{importe(c.interes)}</td>
                    <td className="p-3 text-right tabular-nums">{importe(c.otros)}</td><td className="p-3 text-right font-medium tabular-nums">{importe(c.total)}</td>
                    <td className="p-3"><span className={cn('rounded-full px-2 py-0.5 text-xs font-medium', COLOR[c.estado])}>{c.estado}</span></td>
                    <td className="p-3 text-xs text-slate-600">{Number(c.monto_pagado) > 0 ? <>S/ {importe(c.monto_pagado)} · {fecha(c.fecha_pago)}{c.referencia_pago && <> · {c.referencia_pago}</>}{c.pagado_por_nombre && <> · {c.pagado_por_nombre}</>}</> : '—'}</td>
                    <td className="space-x-2 p-3 whitespace-nowrap">
                      {editable && c.estado !== 'Pagada' && <Boton onClick={() => setPagar(c)}>Registrar pago</Boton>}
                      {editable && Number(c.monto_pagado) === 0 && <Boton variante="borde" onClick={() => setEditar(c)}>Corregir</Boton>}
                      {editable && Number(c.monto_pagado) > 0 && <Boton variante="borde" onClick={() => { const m = prompt('Motivo para revertir el pago (mínimo 10 caracteres):'); if (m) void llamar(`/cuotas-deuda/${c.id}/revertir`, 'POST', { motivo: m }, 'Pago revertido.') }}>Revertir</Boton>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {editable && sinPagos && <Boton variante="borde" onClick={() => setImportando(true)}>Reemplazar con el cronograma del banco</Boton>}
          {editable && sinPagos && <Boton variante="peligro" onClick={() => confirm('¿Borrar el cronograma? Los datos del préstamo se conservan.') && void llamar(`/deudas/${id}/cronograma`, 'DELETE', undefined, 'Cronograma eliminado.')}>Borrar cronograma y generarlo de nuevo</Boton>}
        </>
      )}
      {editar && <CorregirModal c={editar} onClose={() => setEditar(null)} onEnviar={(b) => { setEditar(null); void llamar(`/cuotas-deuda/${editar.id}`, 'PUT', b, 'Cuota corregida.') }} />}
      {importando && <ImportarModal id={String(id)} onClose={() => setImportando(false)} onListo={() => { setImportando(false); setOk('Cronograma importado.'); cargar() }} />}
      {pagar && <PagoModal c={pagar} onClose={() => setPagar(null)} onEnviar={(b) => { setPagar(null); void llamar(`/cuotas-deuda/${pagar.id}/pagar`, 'POST', b, 'Pago registrado.') }} />}
    </div>
  )
}

function Generador({ p, onGenerar }: { p: Datos['deuda']; onGenerar: (c: object) => void }) {
  const [f, setF] = useState({ capital: String(p.capital_pendiente ?? ''), cuotas: String(p.cuotas_pendientes ?? ''), primera_fecha: p.proximo_vencimiento?.slice(0, 10) ?? '', tasa: String(p.tasa ?? ''), otros: '', con_interes: true })
  const set = (k: string, v: string | boolean) => setF({ ...f, [k]: v })
  return (
    <section className="space-y-3 rounded-xl border border-slate-100 bg-white p-5">
      <h2 className="font-semibold">Generar el cronograma</h2>
      <p className="text-sm text-slate-500">Se calcula con cuota fija. Después puede corregir cada cuota con los datos reales del banco. Los importes van en soles.</p>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="text-sm"><span className="mb-1 block font-medium">Capital a pagar (S/)</span><input aria-label="Capital a pagar" type="number" value={f.capital} onChange={(e) => set('capital', e.target.value)} className={campo} /></label>
        <label className="text-sm"><span className="mb-1 block font-medium">Número de cuotas</span><input aria-label="Número de cuotas" type="number" value={f.cuotas} onChange={(e) => set('cuotas', e.target.value)} className={campo} /></label>
        <label className="text-sm"><span className="mb-1 block font-medium">Fecha de la primera cuota</span><input aria-label="Fecha de la primera cuota" type="date" value={f.primera_fecha} onChange={(e) => set('primera_fecha', e.target.value)} className={campo} /></label>
        <label className="text-sm"><span className="mb-1 block font-medium">TCEA (%)</span><input aria-label="TCEA" type="number" value={f.tasa} onChange={(e) => set('tasa', e.target.value)} className={campo} /></label>
        <label className="text-sm"><span className="mb-1 block font-medium">Seguros y comisiones por cuota (S/)</span><input aria-label="Otros" type="number" value={f.otros} onChange={(e) => set('otros', e.target.value)} className={campo} /></label>
        <label className="flex items-center gap-2 pt-6 text-sm"><input type="checkbox" checked={f.con_interes} onChange={(e) => set('con_interes', e.target.checked)} />Calcular intereses con la TCEA</label>
      </div>
      <Boton onClick={() => onGenerar({ capital: Number(f.capital), cuotas: Number(f.cuotas), primera_fecha: f.primera_fecha, ...(f.tasa ? { tasa: Number(f.tasa) } : {}), ...(f.otros ? { otros: Number(f.otros) } : {}), con_interes: f.con_interes })}>Generar cronograma</Boton>
    </section>
  )
}

function PagoModal({ c, onClose, onEnviar }: { c: Cuota; onClose: () => void; onEnviar: (b: object) => void }) {
  const [monto, setMonto] = useState(c.saldo)
  const [fechaPago, setFechaPago] = useState(new Date().toLocaleDateString('en-CA'))
  const [ref, setRef] = useState('')
  return (
    <Modal eyebrow="Préstamos" titulo={`Registrar pago · cuota ${c.numero}`} subtitulo={`Falta pagar S/ ${importe(c.saldo)}`} onClose={onClose} ancho="max-w-md"
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => onEnviar({ fecha_pago: fechaPago, monto: Number(monto), ...(ref ? { referencia: ref } : {}) })}>Registrar</Boton></>}>
      <div className="space-y-3 text-sm">
        <label className="block"><span className="mb-1 block font-medium">Fecha del pago</span><input aria-label="Fecha del pago" type="date" value={fechaPago} max={new Date().toLocaleDateString('en-CA')} onChange={(e) => setFechaPago(e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Monto pagado (S/)</span><input aria-label="Monto pagado" type="number" value={monto} onChange={(e) => setMonto(e.target.value)} className={campo} /><span className="mt-1 block text-xs text-slate-400">Si paga menos que lo que falta, la cuota queda como Parcial.</span></label>
        <label className="block"><span className="mb-1 block font-medium">Referencia de la operación</span><input aria-label="Referencia" value={ref} onChange={(e) => setRef(e.target.value)} className={campo} /></label>
      </div>
    </Modal>
  )
}

function CorregirModal({ c, onClose, onEnviar }: { c: Cuota; onClose: () => void; onEnviar: (b: object) => void }) {
  const [f, setF] = useState({ fecha_vencimiento: c.fecha_vencimiento.slice(0, 10), capital: c.capital, interes: c.interes, otros: c.otros })
  const set = (k: string, v: string) => setF({ ...f, [k]: v })
  const total = (Number(f.capital) || 0) + (Number(f.interes) || 0) + (Number(f.otros) || 0)
  return (
    <Modal eyebrow="Préstamos" titulo={`Corregir cuota ${c.numero}`} subtitulo="Use los datos reales del cronograma del banco." onClose={onClose} ancho="max-w-md"
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => onEnviar({ fecha_vencimiento: f.fecha_vencimiento, capital: Number(f.capital), interes: Number(f.interes), otros: Number(f.otros) })}>Guardar</Boton></>}>
      <div className="space-y-3 text-sm">
        <label className="block"><span className="mb-1 block font-medium">Fecha de vencimiento</span><input aria-label="Fecha de vencimiento" type="date" value={f.fecha_vencimiento} onChange={(e) => set('fecha_vencimiento', e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Capital (S/)</span><input aria-label="Capital" type="number" value={f.capital} onChange={(e) => set('capital', e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Interés (S/)</span><input aria-label="Interés" type="number" value={f.interes} onChange={(e) => set('interes', e.target.value)} className={campo} /></label>
        <label className="block"><span className="mb-1 block font-medium">Seguros y comisiones (S/)</span><input aria-label="Otros" type="number" value={f.otros} onChange={(e) => set('otros', e.target.value)} className={campo} /></label>
        <p className="text-xs text-slate-500">Cuota total: <strong>S/ {importe(total)}</strong></p>
      </div>
    </Modal>
  )
}

function ImportarModal({ id, onClose, onListo }: { id: string; onClose: () => void; onListo: () => void }) {
  const [archivo, setArchivo] = useState<File | null>(null)
  const [vista, setVista] = useState<Vista | null>(null)
  const [error, setError] = useState('')
  const [cargando, setCargando] = useState(false)
  const enviar = async (confirmar: boolean) => {
    if (!archivo) return
    setCargando(true); setError('')
    const fd = new FormData(); fd.append('archivo', archivo); confirmar && fd.append('confirmar', '1')
    try {
      const r = await api<Vista>(`/deudas/${id}/cronograma/importar`, { method: 'POST', body: fd })
      if (confirmar && r.guardado) onListo(); else setVista(r)
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo leer el archivo') } finally { setCargando(false) }
  }
  const puedeGuardar = vista && vista.errores.length === 0 && vista.filas.length > 0
  return (
    <Modal eyebrow="Préstamos" titulo="Importar cronograma del banco" subtitulo="Excel (.xlsx) o CSV con una fila por cuota." onClose={onClose} ancho="max-w-3xl"
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton>{puedeGuardar ? <Boton disabled={cargando} onClick={() => void enviar(true)}>Guardar {vista.filas.length} cuotas</Boton> : <Boton disabled={!archivo || cargando} onClick={() => void enviar(false)}>Revisar archivo</Boton>}</>}>
      <div className="space-y-3 text-sm">
        <p className="text-slate-500">Se reconocen las columnas por su nombre: <strong>Fecha</strong> de vencimiento, <strong>Capital</strong> (o Amortización), <strong>Interés</strong>, <strong>Seguros / Comisiones</strong> y <strong>Cuota</strong>. Si falta el capital se calcula como cuota − interés − seguros.</p>
        <input aria-label="Archivo del cronograma" type="file" accept=".xlsx,.xls,.csv" onChange={(e) => { setArchivo(e.target.files?.[0] ?? null); setVista(null); setError('') }} />
        {error && <Aviso>{error}</Aviso>}
        {vista?.errores.map((x, i) => <Aviso key={i}>{x.fila ? `Fila ${x.fila}: ` : ''}{x.mensaje}</Aviso>)}
        {vista?.avisos.map((x, i) => <Aviso key={i} tipo="info">{x}</Aviso>)}
        {vista && vista.filas.length > 0 && (
          <>
            <p>Se cargarían <strong>{vista.filas.length}</strong> cuotas · capital <strong>S/ {importe(vista.total_capital)}</strong> · intereses <strong>S/ {importe(vista.total_intereses)}</strong>.</p>
            <div className="max-h-64 overflow-auto rounded border border-slate-200">
              <table className="w-full text-xs"><thead className="sticky top-0 bg-slate-50 text-left"><tr><th className="p-2">N.º</th><th className="p-2">Vence</th><th className="p-2 text-right">Capital</th><th className="p-2 text-right">Interés</th><th className="p-2 text-right">Otros</th></tr></thead>
                <tbody>{vista.filas.map((f) => <tr key={f.numero} className="border-t border-slate-100"><td className="p-2">{f.numero}</td><td className="p-2">{fecha(f.fecha_vencimiento)}</td><td className="p-2 text-right tabular-nums">{importe(f.capital)}</td><td className="p-2 text-right tabular-nums">{importe(f.interes)}</td><td className="p-2 text-right tabular-nums">{importe(f.otros)}</td></tr>)}</tbody></table>
            </div>
          </>
        )}
      </div>
    </Modal>
  )
}

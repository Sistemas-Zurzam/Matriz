import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Hallazgo { tipo: string; descripcion: string; area: string; mensaje: string; importe: number | null }
interface Fila { ntv: string; empresa: string | null; fecha: string | null; total: number; cobros: number; saldo: number; estado_venta: string | null; estado_logistico: string | null; comprobantes: number; estado: 'Conciliada' | 'Con diferencias' | 'Anulada'; hallazgos: Hallazgo[] }
interface Datos {
  fuentes: { clave: string; titulo: string; lineas: number }[]; banco_cargado: boolean
  totales: { ventas: number; cobros: number; saldo: number }; por_estado: Record<string, number>
  por_tipo: { tipo: string; descripcion: string; area: string; cantidad: number }[]; ingresos_sin_ntv: number
  indicadores: { confiable: boolean; minimo_confiable: number; ntv_vigentes: number; ntv_conciliadas_pct: number | null; venta_registrada: number; venta_cobrada: number; venta_entregada: number; cobros_conciliados_pct: number | null; ticket_promedio: number | null; costo_logistico_por_pedido: number | null; cobrado_neto_logistica: number; nota_neto: string }
  ntvs: Fila[]; total_ntvs: number
}
interface Linea { id: number; fuente: string; fecha: string | null; importe: string | null; importe_aux: string | null; importe_sep: string | null; estado_fuente: string | null; tipo: string | null; medio: string | null; cuenta: string | null; operacion: string | null; documento: string | null }
interface Detalle extends Fila { lineas: Linea[]; banco: { id: number; fecha: string; nro_documento: string | null; concepto: string; importe: string }[]; alertas: { id: number; tipo: string; titulo: string; estado: string; responsable?: { name: string } | null; fecha_limite: string | null }[] }
interface ResCarga { ok: boolean; creadas: number; duplicadas: number; leidas: number; errores: { fila: number; errores: string[] }[]; total_errores: number }

const fecha = (f?: string | null) => (f ? f.slice(0, 10).split('-').reverse().join('/') : '—')
const NOMBRE_FUENTE: Record<string, string> = { ntv: 'Comercial', entregas: 'Logístico', pasarela: 'Pasarela', comprob: 'Comprobante' }

export function ConciliacionNtv() {
  const { user } = useAuth()
  const p = user?.permisos?.['ntv-lineas'] ?? []
  const [d, setD] = useState<Datos | null>(null)
  const [estado, setEstado] = useState('')
  const [tipo, setTipo] = useState('')
  const [q, setQ] = useState('')
  const [msg, setMsg] = useState<{ t: 'ok' | 'error'; x: string } | null>(null)
  const [ocupado, setOcupado] = useState(false)
  const [ver, setVer] = useState<string | null>(null)
  const archivo = useRef<HTMLInputElement>(null)
  const [fuente, setFuente] = useState('')

  const cargar = useCallback(async () => {
    const qs = new URLSearchParams(); estado && qs.set('estado', estado); tipo && qs.set('tipo', tipo); q && qs.set('q', q)
    try { setD(await api(`/ntv/conciliacion?${qs}`)) } catch (e) { setMsg({ t: 'error', x: e instanceof Error ? e.message : 'No se pudo cargar' }) }
  }, [estado, tipo, q])
  useEffect(() => { const h = setTimeout(() => void cargar(), 200); return () => clearTimeout(h) }, [cargar])

  async function subir(f: File) {
    setOcupado(true); setMsg(null)
    try {
      const fd = new FormData(); fd.append('fuente', fuente); fd.append('archivo', f)
      const r = await api<ResCarga>('/ntv/importar', { method: 'POST', body: fd })
      setMsg({ t: 'ok', x: `Reporte cargado: ${r.creadas} línea(s) nuevas${r.duplicadas ? `, ${r.duplicadas} ya estaban cargadas` : ''}.` }); await cargar()
    } catch (e) { setMsg({ t: 'error', x: e instanceof Error ? e.message : 'No se pudo cargar el reporte' }) } finally { setOcupado(false); if (archivo.current) archivo.current.value = '' }
  }
  async function conciliar() {
    setOcupado(true); setMsg(null)
    try {
      const r = await api<{ abiertas: number; resueltas: number; con_diferencias: number; ntvs: number }>('/ntv/conciliar', { method: 'POST' })
      setMsg({ t: 'ok', x: `Conciliación hecha: ${r.ntvs} NTV, ${r.con_diferencias} con diferencias. Alertas nuevas: ${r.abiertas}; pasadas a «Con evidencia» porque ya no se detectan: ${r.resueltas}.` }); await cargar()
    } catch (e) { setMsg({ t: 'error', x: e instanceof Error ? e.message : 'No se pudo conciliar' }) } finally { setOcupado(false) }
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold text-slate-900">Conciliación de ventas (NTV)</h1>
          <p className="mt-0.5 text-sm text-slate-500">Cruza el reporte comercial, el logístico, las liquidaciones de pasarela, los comprobantes y el banco. Una NTV solo queda conciliada si no tiene diferencias.</p>
        </div>
        {p.includes('crear') && <Boton disabled={ocupado} onClick={() => void conciliar()}>Conciliar y abrir alertas</Boton>}
      </div>
      {msg && <Aviso tipo={msg.t}>{msg.x}</Aviso>}
      {d && !d.banco_cargado && <Aviso tipo="info">No hay movimientos bancarios cargados: las reglas que dependen del banco (separaciones, efectivo, pasarela, ingresos sin NTV) no se evalúan. Cargue los extractos en Flujo de caja diario.</Aviso>}
      <input ref={archivo} type="file" accept=".csv,.xlsx,.xls,.txt" className="hidden" aria-label="Archivo del reporte" onChange={(e) => e.target.files?.[0] && void subir(e.target.files[0])} />
      <div className="grid gap-3 md:grid-cols-4">
        {d?.fuentes.map((f) => (
          <div key={f.clave} className="rounded-[20px] border border-slate-100 bg-white p-5">
            <div className="text-xs font-semibold tracking-wide text-slate-500 uppercase">{f.titulo}</div>
            <div className="mt-1 text-2xl font-semibold tabular-nums">{f.lineas}</div>
            <div className="text-xs text-slate-500">{f.lineas ? 'líneas cargadas' : 'sin cargar'}</div>
            {p.includes('crear') && <Boton variante="borde" className="mt-2" disabled={ocupado} onClick={() => { setFuente(f.clave); setTimeout(() => archivo.current?.click(), 0) }}>Cargar {NOMBRE_FUENTE[f.clave].toLowerCase()}</Boton>}
          </div>
        ))}
      </div>
      {d && (
        <>
          <div className="grid gap-3 md:grid-cols-4">
            <Resumen t="Conciliadas" v={d.por_estado.Conciliada} /><Resumen t="Con diferencias" v={d.por_estado['Con diferencias']} mal />
            <Resumen t="Ingresos de banco sin NTV" v={d.ingresos_sin_ntv} mal /><Resumen t="Saldo en NTV con diferencias" v={`S/ ${importe(d.totales.saldo)}`} />
          </div>
          <section aria-label="Indicadores comerciales" data-testid="indicadores-ntv" className={cn('rounded-xl border p-4', d.indicadores.confiable ? 'border-slate-200 bg-white' : 'border-slate-200 bg-slate-50 text-slate-600')}>
            <div className="mb-3 flex flex-wrap items-center gap-2">
              <h2 className="text-sm font-semibold text-slate-700">Indicadores comerciales</h2>
              {d.indicadores.confiable ? <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">Confiable</span>
                : <span className="rounded-full bg-slate-200 px-2.5 py-0.5 text-xs font-semibold text-slate-700">Provisional: solo {d.indicadores.ntv_conciliadas_pct ?? 0} % de las NTV está conciliado (mínimo {d.indicadores.minimo_confiable} %)</span>}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <Resumen t="Venta registrada" v={`S/ ${importe(d.indicadores.venta_registrada)}`} />
              <Resumen t="Venta cobrada" v={`S/ ${importe(d.indicadores.venta_cobrada)}`} />
              <Resumen t="Venta entregada" v={`S/ ${importe(d.indicadores.venta_entregada)}`} />
              <Resumen t="% de cobros conciliados" v={d.indicadores.cobros_conciliados_pct === null ? '—' : `${d.indicadores.cobros_conciliados_pct} %`} />
              <Resumen t="Ticket promedio" v={d.indicadores.ticket_promedio === null ? '—' : `S/ ${importe(d.indicadores.ticket_promedio)}`} />
              <Resumen t="Costo logístico por pedido" v={d.indicadores.costo_logistico_por_pedido === null ? '—' : `S/ ${importe(d.indicadores.costo_logistico_por_pedido)}`} />
              <Resumen t="Cobrado neto de logística" v={`S/ ${importe(d.indicadores.cobrado_neto_logistica)}`} />
            </div>
            <p className="mt-2 text-xs text-slate-500">{d.indicadores.nota_neto}</p>
          </section>
          <div className="flex flex-wrap items-center gap-2 text-xs" role="group" aria-label="Filtrar por tipo de diferencia">
            {d.por_tipo.filter((t) => t.cantidad > 0).map((t) => (
              <button key={t.tipo} type="button" title={`${t.descripcion} · ${t.area}`} aria-pressed={tipo === t.tipo} onClick={() => setTipo(tipo === t.tipo ? '' : t.tipo)}
                className={cn('rounded-full border px-2.5 py-1', tipo === t.tipo ? 'border-corp bg-corp text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50')}>{t.tipo} · {t.cantidad}</button>
            ))}
          </div>
          <div className="flex flex-wrap items-center gap-3">
            <select aria-label="Estado" className="rounded-lg border border-slate-200 px-3 py-2 text-sm" value={estado} onChange={(e) => setEstado(e.target.value)}><option value="">Todos los estados</option><option>Con diferencias</option><option>Conciliada</option><option>Anulada</option></select>
            <input aria-label="Buscar NTV" placeholder="Buscar NTV" className="rounded-lg border border-slate-200 px-3 py-2 text-sm" value={q} onChange={(e) => setQ(e.target.value)} />
            <span className="text-sm text-slate-500">{d.total_ntvs} NTV</span>
          </div>
          <div className="overflow-x-auto rounded-xl border border-slate-100 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="p-3">NTV</th><th className="p-3">Empresa</th><th className="p-3">Fecha</th><th className="p-3 text-right">Total</th><th className="p-3 text-right">Cobros</th><th className="p-3 text-right">Saldo</th><th className="p-3">Diferencias</th><th className="p-3">Estado</th></tr></thead>
              <tbody>
                {d.ntvs.map((x) => (
                  <tr key={x.ntv} className="cursor-pointer border-t border-slate-100 hover:bg-slate-50" onClick={() => setVer(x.ntv)}>
                    <td className="p-3 font-medium">{x.ntv}</td><td className="p-3">{x.empresa ?? '—'}</td><td className="p-3 whitespace-nowrap">{fecha(x.fecha)}</td>
                    <td className="p-3 text-right tabular-nums">{importe(x.total)}</td><td className="p-3 text-right tabular-nums">{importe(x.cobros)}</td><td className={cn('p-3 text-right tabular-nums', Math.abs(x.saldo) > 0.05 && 'text-red-700')}>{importe(x.saldo)}</td>
                    <td className="p-3"><div className="flex flex-wrap gap-1">{x.hallazgos.map((h) => <span key={h.tipo} title={h.mensaje} className="rounded bg-red-50 px-1.5 py-0.5 text-xs font-medium text-red-800">{h.tipo}</span>)}</div></td>
                    <td className="p-3"><Chip valor={x.estado === 'Con diferencias' ? 'Observado' : x.estado === 'Conciliada' ? 'Validado' : 'Cerrado'} etiqueta={x.estado} /></td>
                  </tr>
                ))}
                {d.ntvs.length === 0 && <tr><td colSpan={8} className="p-8 text-center text-slate-500">{d.fuentes[0]?.lineas ? 'No hay NTV con este filtro.' : 'Cargue primero el reporte comercial.'}</td></tr>}
              </tbody>
            </table>
          </div>
        </>
      )}
      {ver && <Ficha ntv={ver} onClose={() => setVer(null)} />}
    </div>
  )
}

function Resumen({ t, v, mal }: { t: string; v: number | string; mal?: boolean }) {
  return <div className={cn('rounded-xl border border-slate-100 border-t-[3px] bg-white p-4', mal && Number(v) > 0 ? 'border-t-red-500' : 'border-t-corp')}><div className="text-xs font-semibold tracking-wide text-slate-500 uppercase">{t}</div><div className="mt-1 text-2xl font-semibold tabular-nums">{v}</div></div>
}

function Ficha({ ntv, onClose }: { ntv: string; onClose: () => void }) {
  const [x, setX] = useState<Detalle | null>(null)
  const [error, setError] = useState('')
  useEffect(() => { api<Detalle>(`/ntv/conciliacion/${encodeURIComponent(ntv)}`).then(setX).catch((e: Error) => setError(e.message)) }, [ntv])
  return (
    <Modal eyebrow="Conciliación de ventas" titulo={`NTV ${ntv}`} subtitulo={x ? `${x.empresa ?? ''} · ${x.estado}` : undefined} onClose={onClose} pie={<Link to="/alertas" className="mr-auto text-sm text-corp hover:underline">Ir a Alertas y planes de acción</Link>}>
      {error && <Aviso>{error}</Aviso>}
      {x && (
        <div className="space-y-5 text-sm">
          <dl className="grid grid-cols-2 gap-3 md:grid-cols-4">
            {[['Total', x.total], ['Cobros', x.cobros], ['Saldo', x.saldo], ['Comprobantes', x.comprobantes]].map(([t, v]) => <div key={String(t)}><dt className="text-slate-500">{t}</dt><dd className="font-semibold tabular-nums">S/ {importe(Number(v))}</dd></div>)}
          </dl>
          <section><h3 className="mb-1 font-semibold text-slate-700">Diferencias</h3>
            {x.hallazgos.length === 0 ? <p className="text-emerald-700">Sin diferencias.</p> : <ul className="space-y-1">{x.hallazgos.map((h) => <li key={h.tipo} className="rounded border border-red-100 bg-red-50/50 px-3 py-1.5"><b>{h.tipo}</b> · {h.descripcion} <span className="text-slate-500">({h.area})</span><div className="text-slate-600">{h.mensaje}</div></li>)}</ul>}
          </section>
          <section><h3 className="mb-1 font-semibold text-slate-700">Líneas de los reportes</h3>
            <table className="w-full text-xs"><thead className="text-left text-slate-500"><tr><th className="py-1">Reporte</th><th>Fecha</th><th className="text-right">Importe</th><th>Estado / tipo</th><th>Medio</th><th>Cuenta</th><th>Operación / doc.</th></tr></thead>
              <tbody>{x.lineas.map((l) => <tr key={l.id} className="border-t border-slate-100"><td className="py-1">{NOMBRE_FUENTE[l.fuente]}</td><td>{fecha(l.fecha)}</td><td className="text-right tabular-nums">{l.importe ? importe(l.importe) : '—'}</td><td>{l.estado_fuente ?? l.tipo ?? '—'}</td><td>{l.medio ?? '—'}</td><td>{l.cuenta ?? '—'}</td><td>{l.operacion ?? l.documento ?? '—'}</td></tr>)}</tbody></table>
          </section>
          <section><h3 className="mb-1 font-semibold text-slate-700">Movimientos de banco encontrados</h3>
            {x.banco.length === 0 ? <p className="text-slate-500">Ninguno asociado por n.º de operación.</p> : <ul>{x.banco.map((m) => <li key={m.id} className="border-t border-slate-100 py-1">{fecha(m.fecha)} · {m.nro_documento ?? 's/n'} · {m.concepto} · <b className="tabular-nums">S/ {importe(m.importe)}</b></li>)}</ul>}
          </section>
          {x.alertas.length > 0 && <section><h3 className="mb-1 font-semibold text-slate-700">Alertas</h3><ul>{x.alertas.map((a) => <li key={a.id} className="flex items-center justify-between border-t border-slate-100 py-1"><span>{a.titulo} · {a.responsable?.name ?? 'Sin asignar'} · límite {fecha(a.fecha_limite)}</span><Chip valor={a.estado} /></li>)}</ul></section>}
        </div>
      )}
    </Modal>
  )
}

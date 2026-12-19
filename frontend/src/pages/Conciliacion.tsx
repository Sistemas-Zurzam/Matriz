import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Partida { id: number; fecha: string; tipo: string; concepto: string; importe: number; efecto: number }
interface Cuenta {
  cuenta_id: number; cuenta: string; empresa_id: number; empresa: string | null; moneda: string; saldo_extracto: number | null; fecha_extracto: string | null; saldo_libros: number | null; fecha_libros: string | null
  diferencia: number | null; partidas_pendientes: number; sin_explicar: number | null; estado: 'Conciliada' | 'Con diferencia' | 'Sin datos'; partidas: Partida[]
}
interface Datos { fecha: string; cuentas: Cuenta[]; resumen: { conciliadas: number; con_diferencia: number; sin_datos: number }; tipos: Record<string, string> }
interface Emp extends EmpresaMin { id: number }

const f = (x: string) => x.split('-').reverse().join('/')
const hoy = () => new Date().toLocaleDateString('en-CA')
const m = (v: number | null) => (v === null ? '—' : importe(v))
const ESTILO = { Conciliada: 'bg-emerald-100 text-emerald-800', 'Con diferencia': 'bg-amber-100 text-amber-800', 'Sin datos': 'bg-slate-100 text-slate-600' }

function NuevaPartida({ cuenta, empresaId, tipos, onClose, onListo }: { cuenta: Cuenta; empresaId: number; tipos: string[]; onClose: () => void; onListo: () => void }) {
  const [v, setV] = useState({ fecha: hoy(), tipo: tipos[0], concepto: '', importe: '' })
  const [error, setError] = useState('')
  async function guardar() {
    setError('')
    try { await api('/tesoreria/partidas', { method: 'POST', body: JSON.stringify({ ...v, empresa_id: empresaId, cuenta_id: cuenta.cuenta_id }) }); onListo() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar') }
  }
  return (
    <Modal eyebrow={cuenta.cuenta} titulo="Nueva partida conciliatoria" subtitulo="Algo que el banco y los libros registran en fechas distintas. El importe va positivo; el tipo define si suma o resta." onClose={onClose} ancho="max-w-lg"
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => void guardar()}>Guardar partida</Boton></>}>
      <div className="space-y-3 text-sm">
        {error && <Aviso>{error}</Aviso>}
        <label className="block"><span className="mb-1 block font-medium">Tipo</span><select value={v.tipo} onChange={(e) => setV({ ...v, tipo: e.target.value })} className="w-full rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2">{tipos.map((t) => <option key={t}>{t}</option>)}</select></label>
        <label className="block"><span className="mb-1 block font-medium">Fecha</span><input type="date" value={v.fecha} onChange={(e) => setV({ ...v, fecha: e.target.value })} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <label className="block"><span className="mb-1 block font-medium">Concepto (ej.: Cheque 123)</span><input value={v.concepto} onChange={(e) => setV({ ...v, concepto: e.target.value })} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
        <label className="block"><span className="mb-1 block font-medium">Importe (S/)</span><input type="number" step="0.01" min="0" value={v.importe} onChange={(e) => setV({ ...v, importe: e.target.value })} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2" /></label>
      </div>
    </Modal>
  )
}

export default function Conciliacion() {
  const { user } = useAuth()
  const [empresas, setEmpresas] = useState<Emp[]>([])
  const [empresa, setEmpresa] = useState('')
  const [fecha, setFecha] = useState(hoy())
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  const [nueva, setNueva] = useState<Cuenta | null>(null)
  const p = user?.permisos?.['partidas-conciliacion'] ?? []

  useEffect(() => { api<Pagina<Emp>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  const cargar = useCallback(() => {
    const q = new URLSearchParams({ fecha }); if (empresa) q.set('empresa_id', empresa)
    api<Datos>(`/tesoreria/conciliacion?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, fecha])
  useEffect(() => { cargar() }, [cargar])

  async function llamar(ruta: string, metodo: 'POST' | 'DELETE', cuerpo?: object) {
    setError('')
    try { await api(`/tesoreria/partidas/${ruta}`, { method: metodo, body: cuerpo ? JSON.stringify(cuerpo) : undefined }); cargar() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto"><div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div><h1 className="text-2xl font-semibold">Conciliación bancaria</h1>
          <p className="text-sm text-slate-500">Saldo del extracto (cierre de caja) frente al saldo en libros (Bancos y caja), explicado con partidas pendientes.</p></div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todas</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">A la fecha</span><input type="date" value={fecha} onChange={(e) => e.target.value && setFecha(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2" /></label>
        <Boton variante="borde" className="print:hidden" onClick={() => window.print()}>Imprimir / guardar PDF</Boton>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {d && (
        <>
          <p className="text-sm text-slate-600">{d.resumen.conciliadas} conciliada(s) · {d.resumen.con_diferencia} con diferencia · {d.resumen.sin_datos} sin datos (falta el saldo del extracto o el de libros; no se asume).</p>
          {d.cuentas.length === 0 && <Aviso tipo="info">No hay cuentas bancarias activas para conciliar.</Aviso>}
          {d.cuentas.map((c) => (
            <section key={c.cuenta_id} className="rounded-xl border border-slate-100 bg-white p-4">
              <div className="flex flex-wrap items-center gap-3">
                <div className="mr-auto"><div className="font-semibold">{c.cuenta}</div><div className="text-xs text-slate-500">{c.empresa} · {c.moneda}</div></div>
                <span className={cn('rounded-full px-3 py-1 text-xs font-semibold', ESTILO[c.estado])}>{c.estado}</span>
                {p.includes('crear') && <Boton variante="borde" className="print:hidden" onClick={() => setNueva(c)}>Nueva partida</Boton>}
              </div>
              <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-5">
                <div><dt className="text-xs text-slate-500">Saldo del extracto{c.fecha_extracto && ` (${f(c.fecha_extracto)})`}</dt><dd className="tabular-nums">{m(c.saldo_extracto)}</dd></div>
                <div><dt className="text-xs text-slate-500">Saldo en libros{c.fecha_libros && ` (${f(c.fecha_libros)})`}</dt><dd className="tabular-nums">{m(c.saldo_libros)}</dd></div>
                <div><dt className="text-xs text-slate-500">Diferencia</dt><dd className="tabular-nums">{m(c.diferencia)}</dd></div>
                <div><dt className="text-xs text-slate-500">Explicada por partidas</dt><dd className="tabular-nums">{c.diferencia === null ? '—' : importe(c.partidas_pendientes)}</dd></div>
                <div><dt className="text-xs text-slate-500">Sin explicar</dt><dd className={cn('font-semibold tabular-nums', c.sin_explicar !== null && c.sin_explicar !== 0 && 'text-red-700')}>{m(c.sin_explicar)}</dd></div>
              </dl>
              {c.partidas.length > 0 && (
                <table className="mt-3 w-full text-xs">
                  <thead className="text-left text-slate-500"><tr><th className="py-1">Fecha</th><th>Tipo</th><th>Concepto</th><th className="text-right">Efecto en la diferencia</th><th /></tr></thead>
                  <tbody>{c.partidas.map((x) => (
                    <tr key={x.id} className="border-t border-slate-100"><td className="py-1.5">{f(x.fecha)}</td><td>{x.tipo}</td><td>{x.concepto}</td><td className={cn('text-right tabular-nums', x.efecto < 0 ? 'text-red-700' : 'text-emerald-700')}>{x.efecto > 0 ? '+' : ''}{importe(x.efecto)}</td>
                      <td className="space-x-3 text-right whitespace-nowrap print:hidden">
                        {p.includes('editar') && <button className="text-corp underline" onClick={() => void llamar(`${x.id}/conciliar`, 'POST', { fecha_conciliada: fecha < x.fecha ? x.fecha : fecha })}>Marcar conciliada</button>}
                        {p.includes('eliminar') && <button className="text-red-700 underline" onClick={() => { if (window.confirm('¿Eliminar esta partida?')) void llamar(String(x.id), 'DELETE') }}>Eliminar</button>}
                      </td></tr>
                  ))}</tbody>
                </table>
              )}
            </section>
          ))}
        </>
      )}
      {nueva && d && <NuevaPartida cuenta={nueva} empresaId={nueva.empresa_id} tipos={Object.keys(d.tipos)} onClose={() => setNueva(null)} onListo={() => { setNueva(null); cargar() }} />}
    </div>
  )
}

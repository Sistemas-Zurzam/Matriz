import { useEffect, useState } from 'react'
import { Aviso, Boton } from '@/components/ui'
import { api, descargar, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Fila { contraparte: string; documentos: number; total: number; [tramo: string]: number | string }
interface Bloque { totales: Record<string, number>; total: number; documentos: number; vencido: number; vinculadas_excluidas: number; contrapartes: Fila[] }
interface Datos { fecha: string; grupo: boolean; tramos: Record<string, string>; por_cobrar: Bloque; por_pagar: Bloque }

const hoy = () => new Date().toLocaleDateString('en-CA')

function Tabla({ titulo, b, tramos }: { titulo: string; b: Bloque; tramos: Record<string, string> }) {
  const claves = Object.keys(tramos)
  return (
    <section className="rounded-xl border border-slate-100 bg-white">
      <div className="flex flex-wrap items-baseline gap-x-4 px-4 pt-3">
        <h2 className="text-sm font-semibold text-slate-700">{titulo}</h2>
        <span className="text-sm text-slate-500">Total S/ {importe(b.total)} · vencido S/ {importe(b.vencido)} · {b.documentos} documento(s)</span>
        {b.vinculadas_excluidas > 0 && <span className="text-xs text-slate-400">Sin contar S/ {importe(b.vinculadas_excluidas)} entre vinculadas</span>}
      </div>
      <div className="overflow-x-auto p-2">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="px-3 py-2">Contraparte</th>{claves.map((k) => <th key={k} className={cn('px-3 py-2 text-right', k === 'sin_vencimiento' && 'text-amber-700')}>{tramos[k]}</th>)}<th className="px-3 py-2 text-right">Total</th></tr></thead>
          <tbody>
            {b.contrapartes.map((c) => (
              <tr key={c.contraparte} className="border-t border-slate-100"><td className="px-3 py-1.5">{c.contraparte} <span className="text-xs text-slate-400">({c.documentos})</span></td>
                {claves.map((k) => <td key={k} className="px-3 py-1.5 text-right tabular-nums">{Number(c[k]) ? importe(c[k]) : '—'}</td>)}<td className="px-3 py-1.5 text-right font-medium tabular-nums">{importe(c.total)}</td></tr>
            ))}
            {b.contrapartes.length === 0 && <tr><td colSpan={claves.length + 2} className="px-3 py-6 text-center text-slate-500">Sin documentos pendientes.</td></tr>}
          </tbody>
          <tfoot className="border-t-2 border-slate-200 bg-slate-50 font-semibold"><tr><td className="px-3 py-2">Total</td>{claves.map((k) => <td key={k} className="px-3 py-2 text-right tabular-nums">{importe(b.totales[k])}</td>)}<td className="px-3 py-2 text-right tabular-nums">{importe(b.total)}</td></tr></tfoot>
        </table>
      </div>
    </section>
  )
}

export default function Antiguedad() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [fecha, setFecha] = useState(hoy())
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    const q = new URLSearchParams({ fecha }); if (empresa) q.set('empresa_id', empresa)
    api<Datos>(`/tesoreria/antiguedad?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, fecha])

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto"><div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div><h1 className="text-2xl font-semibold">Antigüedad de cuentas por cobrar y pagar</h1></div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todo el grupo</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">A la fecha</span><input type="date" value={fecha} onChange={(e) => e.target.value && setFecha(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2" /></label>
        <Boton variante="borde" className="print:hidden" onClick={() => window.print()}>Imprimir / guardar PDF</Boton>
        <Boton variante="borde" className="print:hidden" onClick={() => descargar(`/tesoreria/reporte?fecha=${fecha}${empresa ? `&empresa_id=${empresa}` : ''}`, `tesoreria-${fecha}.xlsx`).catch((e: Error) => setError(e.message))}>Reporte en Excel</Boton>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {d && (
        <>
          <p className="text-xs text-slate-500">Días de vencido al {d.fecha.split('-').reverse().join('/')}. Lo que no tiene fecha de vencimiento va aparte: no se da por corriente.{d.grupo && ' Vista de todo el grupo: sin cuentas entre vinculadas.'}</p>
          <Tabla titulo="Por cobrar" b={d.por_cobrar} tramos={d.tramos} />
          <Tabla titulo="Por pagar" b={d.por_pagar} tramos={d.tramos} />
        </>
      )}
    </div>
  )
}

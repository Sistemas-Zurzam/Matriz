import { Fragment, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Spinner } from '@/components/Cargando'
import { BotonesExportar, EncabezadoImpresion } from '@/components/Exportar'
import { EtiquetaEstado, soles, type EstadoContable } from '@/components/EstadoContable'
import { Aviso } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { cn } from '@/lib/utils'

interface Seccion { lineas: { nombre: string; valores: number[]; total: number }[]; neto: number[]; total: number }
interface Datos { anio: number; meses: string[]; estados: EstadoContable[]; operacion: Seccion; financiamiento: Seccion; grupo: Seccion; variacion: number[]; variacion_total: number; avisos: string[] }

const neg = (n: number) => cn('p-2 text-right tabular-nums', n < 0 && 'text-red-700')

function Bloque({ titulo, s }: { titulo: string; s: Seccion }) {
  return (
    <>
      <tr className="bg-slate-50"><td className="p-2 font-semibold" colSpan={14}>{titulo}</td></tr>
      {s.lineas.map((l) => (
        <tr key={l.nombre} className="border-t border-slate-100">
          <td className="p-2 pl-5">{l.nombre}</td>
          {l.valores.map((v, i) => <td key={i} className={neg(v)}>{v ? soles(v) : '—'}</td>)}
          <td className={cn(neg(l.total), 'font-medium')}>{soles(l.total)}</td>
        </tr>
      ))}
      {!s.lineas.length && <tr className="border-t border-slate-100 text-slate-400"><td className="p-2 pl-5" colSpan={14}>Sin movimientos</td></tr>}
      <tr className="border-t border-slate-200 font-semibold"><td className="p-2">Flujo neto — {titulo.toLowerCase()}</td>{s.neto.map((v, i) => <td key={i} className={neg(v)}>{soles(v)}</td>)}<td className={neg(s.total)}>{soles(s.total)}</td></tr>
    </>
  )
}

export default function FlujoEfectivo() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [anio, setAnio] = useState(String(new Date().getFullYear()))
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    if (!/^\d{4}$/.test(anio)) return
    setD(null)
    const q = new URLSearchParams({ anio, ...(empresa ? { empresa_id: empresa } : {}) })
    api<Datos>(`/contabilidad/flujo-efectivo?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, anio])

  return (
    <div className="space-y-5">
      <EncabezadoImpresion titulo="Flujo de efectivo" detalle={`Año ${anio}${empresa ? ` · ${empresas.find((e) => String(e.id) === empresa)?.razon_social ?? ''}` : ' · Todo el grupo'}`} />
      <header className="flex flex-wrap items-end gap-3 print:hidden">
        <div className="mr-auto">
          <div className="text-[11px] font-semibold tracking-widest text-corp uppercase">Contabilidad</div>
          <h1 className="text-2xl font-semibold">Flujo de efectivo</h1>
          <p className="text-sm text-slate-500">Mes a mes, separado en operación, financiamiento y movimientos entre empresas del grupo. Sale de los <Link to="/r/flujos" className="text-corp underline">ingresos y egresos</Link> de Tesorería.</p>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select aria-label="Empresa" value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2"><option value="">Todo el grupo</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Año</span>
          <input aria-label="Año" type="number" value={anio} onChange={(e) => setAnio(e.target.value)} className="w-24 rounded-md border border-slate-300 bg-white px-3 py-2" /></label>
        <BotonesExportar excel={`/contabilidad/exportar/flujo-efectivo?anio=${anio}${empresa ? `&empresa_id=${empresa}` : ''}`} archivo={`flujo-efectivo-${anio}.xlsx`} onError={setError} />
      </header>
      {error && <Aviso>{error}</Aviso>}
      {!d && !error && <Spinner />}
      {d && (
        <>
          {d.avisos.map((a) => <Aviso key={a} tipo="info">{a}</Aviso>)}
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white p-4">
            <table className="w-full text-sm" data-testid="flujo-efectivo">
              <thead><tr className="text-left text-xs text-slate-500 uppercase"><th className="p-2">Concepto</th>{d.meses.map((m) => <th key={m} className="p-2 text-right">{m}</th>)}<th className="p-2 text-right">Total</th></tr>
                <tr><td className="p-2 text-xs text-slate-500">Estado</td>{d.estados.map((e, i) => <td key={i} className="p-1 text-right">{e !== 'Sin datos' && <EtiquetaEstado e={e} />}</td>)}<td /></tr></thead>
              <tbody>
                <Bloque titulo="Operación" s={d.operacion} />
                <Bloque titulo="Financiamiento" s={d.financiamiento} />
                <Bloque titulo="Entre empresas del grupo" s={d.grupo} />
                <Fragment><tr className="border-t-2 border-slate-300 bg-slate-50 font-semibold"><td className="p-2">Variación neta de efectivo</td>{d.variacion.map((v, i) => <td key={i} className={neg(v)}>{soles(v)}</td>)}<td className={neg(d.variacion_total)}>{soles(d.variacion_total)}</td></tr></Fragment>
              </tbody>
            </table>
            <p className="mt-3 text-xs text-slate-500">Entradas suman y salidas restan. Para todo el grupo, lo entregado y lo recibido entre empresas debe quedar en cero.</p>
          </div>
        </>
      )}
    </div>
  )
}

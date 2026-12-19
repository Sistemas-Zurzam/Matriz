import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Spinner } from '@/components/Cargando'
import { BotonesExportar, EncabezadoImpresion } from '@/components/Exportar'
import { EtiquetaEstado, soles, type EstadoContable } from '@/components/EstadoContable'
import { Aviso } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { cn } from '@/lib/utils'

type Estado = EstadoContable
type Valores = Record<string, number | null>
interface Columna { id: number; nombre: string; estado: Estado; valores: Valores; variacion: number | null }
interface Datos {
  periodo: string
  columnas: Columna[]
  eliminaciones: { valores: Valores } | null
  grupo: { estado: Estado; valores: Valores; variacion: number | null } | null
  avisos: string[]
}

const LINEAS: { clave: string; texto: string; fuerte?: boolean }[] = [
  { clave: 'ingresos', texto: 'Ingresos' },
  { clave: 'costos_directos', texto: '(–) Costos directos' },
  { clave: 'utilidad_bruta', texto: 'Utilidad bruta', fuerte: true },
  { clave: 'gastos_operativos', texto: '(–) Gastos operativos' },
  { clave: 'utilidad_operativa', texto: 'Utilidad operativa', fuerte: true },
  { clave: 'gastos_financieros', texto: '(–) Gastos financieros' },
  { clave: 'otros_ingresos', texto: '(+) Otros ingresos' },
  { clave: 'otros_gastos', texto: '(–) Otros gastos' },
  { clave: 'impuesto_renta', texto: '(–) Impuesto a la renta' },
  { clave: 'utilidad_neta', texto: 'Utilidad neta', fuerte: true },
  { clave: 'margen_neto', texto: 'Margen neto' },
]
const pct = new Intl.NumberFormat('es-PE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

function Celda({ clave, v, estado, variacion }: { clave: string; v: number | null | undefined; estado?: Estado; variacion?: number | null }) {
  if (estado === 'Sin datos') return <>{clave === 'margen_neto' ? '—' : soles(0)}</>
  if (v === null || v === undefined) return <>—</>
  if (clave === 'margen_neto') return <>{pct.format(v)} %</>
  return (
    <>
      {soles(v)}
      {clave === 'utilidad_neta' && variacion !== null && variacion !== undefined && <span className="ml-1 text-[10px] font-normal text-slate-500">({variacion >= 0 ? '+' : ''}{variacion} % frente al mes anterior)</span>}
    </>
  )
}

export default function EstadoResultados() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [periodo, setPeriodo] = useState(() => { const h = new Date(); h.setMonth(h.getMonth() - 1); return h.toLocaleDateString('en-CA').slice(0, 7) })
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    setD(null)
    api<Datos>(`/contabilidad/estado-resultados?periodo=${periodo}${empresa ? `&empresa_id=${empresa}` : ''}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, periodo])

  return (
    <div className="space-y-5">
      <EncabezadoImpresion titulo="Estado de resultados" detalle={`Periodo ${periodo}${empresa ? ` · ${empresas.find((e) => String(e.id) === empresa)?.razon_social ?? ''}` : ' · Todo el grupo'}`} />
      <header className="flex flex-wrap items-end gap-3 print:hidden">
        <div className="mr-auto">
          <div className="text-[11px] font-semibold tracking-widest text-corp uppercase">Contabilidad</div>
          <h1 className="text-2xl font-semibold">Estado de resultados</h1>
          <p className="text-sm text-slate-500">Cada columna es una empresa con todas sus operaciones. «Grupo» es una vista gerencial que quita las operaciones entre vinculadas para no duplicar ingresos ni costos.</p>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select aria-label="Empresa" value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2"><option value="">Todo el grupo</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Periodo</span><input aria-label="Periodo" type="month" value={periodo} onChange={(e) => e.target.value && setPeriodo(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2" /></label>
        <BotonesExportar excel={`/contabilidad/exportar/estado-resultados?periodo=${periodo}${empresa ? `&empresa_id=${empresa}` : ''}`} archivo={`estado-resultados-${periodo}.xlsx`} onError={setError} />
      </header>
      {error && <Aviso>{error}</Aviso>}
      {!d && !error && <Spinner />}
      {d && (
        <>
          {d.avisos.map((a) => <Aviso key={a} tipo="info">{a}</Aviso>)}
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white p-4">
            <h2 className="mb-3 font-semibold">Estado de resultados · {periodo.slice(5)}/{periodo.slice(0, 4)}</h2>
            <table className="w-full text-sm" data-testid="estado-resultados">
              <thead>
                <tr className="text-xs text-slate-500 uppercase">
                  <th className="p-2 text-left">Concepto</th>
                  {d.columnas.map((c) => <th key={c.id} className="p-2 text-right align-top font-semibold">{c.nombre}<br /><EtiquetaEstado e={c.estado} /></th>)}
                  {d.eliminaciones && <th className="p-2 text-right align-top font-semibold normal-case">Eliminaciones</th>}
                  {d.grupo && <th className="p-2 text-right align-top font-semibold normal-case">Grupo (gerencial)<br /><EtiquetaEstado e={d.grupo.estado} /></th>}
                </tr>
              </thead>
              <tbody>
                {LINEAS.map((l) => (
                  <tr key={l.clave} className={cn('border-t border-slate-100', l.fuerte && 'font-semibold')}>
                    <td className="p-2">{l.texto}</td>
                    {d.columnas.map((c) => <td key={c.id} className="p-2 text-right tabular-nums"><Celda clave={l.clave} v={c.valores[l.clave]} estado={c.estado} variacion={c.variacion} /></td>)}
                    {d.eliminaciones && <td className="p-2 text-right tabular-nums text-slate-600">{l.clave === 'margen_neto' ? '' : <Celda clave={l.clave} v={d.eliminaciones.valores[l.clave]} />}</td>}
                    {d.grupo && <td className="p-2 text-right tabular-nums"><Celda clave={l.clave} v={d.grupo.valores[l.clave]} estado={d.grupo.estado} variacion={d.grupo.variacion} /></td>}
                  </tr>
                ))}
              </tbody>
            </table>
            <p className="mt-3 text-xs text-slate-500">Preliminar: hay registros sin validar · Revisado: todos validados · Cerrado: periodo cerrado · Importes sin IGV recuperable. Salen del <Link to="/r/contab-resultados" className="text-corp underline">Registro de resultados</Link>.</p>
          </div>
        </>
      )}
    </div>
  )
}

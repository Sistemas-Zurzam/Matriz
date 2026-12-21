import { Download, Eye } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Filtro, Tarjeta } from '@/components/rentabilidad'
import { Paginador } from '@/components/Paginador'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api, descargar, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'

interface Reporte { clave: string; titulo: string; periodo: boolean; exportar: boolean }
interface Columna { clave: string; titulo: string; tipo: 'texto' | 'moneda' | 'porcentaje' | 'fecha' | 'entero' }
interface Detalle extends Pagina<Record<string, string | number | null>> { titulo: string; columnas: Columna[]; meta: Record<string, string>; avisos: string[] }

const fecha = (f: string) => f.split('-').reverse().join('/')
function celda(v: string | number | null | undefined, tipo: Columna['tipo']) {
  if (v === null || v === undefined || v === '') return '—'
  if (tipo === 'moneda') return importe(Number(v))
  if (tipo === 'porcentaje') return `${Number(v).toFixed(1)}%`
  if (tipo === 'fecha') return fecha(String(v))
  return String(v)
}

/** Reportes de gestión: cada uno respeta los permisos del perfil, indica periodo, fecha, fuente, responsable y estado de validación, y su exportación queda en la bitácora. */
export default function Reportes() {
  const [params, setParams] = useSearchParams()
  const clave = params.get('informe')
  const [reportes, setReportes] = useState<Reporte[]>([])
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [periodo, setPeriodo] = useState('')
  const [pagina, setPagina] = useState(1)
  const [d, setD] = useState<Detalle | null>(null)
  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState('')

  const filtros = (extra: Record<string, string> = {}) => { const q = new URLSearchParams(extra); if (empresa) q.set('empresa_id', empresa); if (periodo) q.set('periodo', periodo); return q }

  useEffect(() => {
    api<{ reportes: Reporte[] }>('/reportes').then((r) => setReportes(r.reportes)).catch((e: Error) => setError(e.message))
    api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined)
  }, [])
  useEffect(() => { setPagina(1) }, [clave, empresa, periodo])
  useEffect(() => {
    if (!clave) { setD(null); return }
    setCargando(true)
    api<Detalle>(`/reportes/${clave}?${filtros({ pagina: String(pagina) })}`).then((r) => { setD(r); setError('') }).catch((e: Error) => { setD(null); setError(e.message) }).finally(() => setCargando(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave, empresa, periodo, pagina])

  const actual = reportes.find((r) => r.clave === clave)
  const exportar = async (r: Reporte) => { try { await descargar(`/reportes/${r.clave}/excel?${filtros()}`, `reporte-${r.clave}.xlsx`) } catch (e) { setError((e as Error).message) } }

  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Dirección" titulo="Reportes" subtitulo="Cada reporte respeta los permisos del perfil, indica periodo, fecha de generación, fuente, estado de validación y responsable, y su exportación queda en la bitácora." />
      {error && <Aviso>{error}</Aviso>}
      <div className="filtros-movil flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
        <label className="flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-600">
          <span className="text-[11px] font-semibold tracking-[0.08em] text-slate-400 uppercase">Periodo</span>
          <input aria-label="Periodo" type="month" value={periodo} onChange={(e) => setPeriodo(e.target.value)} className="bg-transparent outline-none" />
          {periodo && <button type="button" onClick={() => setPeriodo('')} className="text-xs text-azul-600 underline">Todos</button>}
        </label>
      </div>
      <section aria-label="Reportes disponibles" className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {reportes.map((r) => (
          <div key={r.clave} className={cn('flex flex-col gap-3 rounded-2xl border bg-white p-4', r.clave === clave ? 'border-azul-600' : 'border-slate-100')}>
            <b className="text-[15px] text-marino-950">{r.titulo}</b>
            <div className="flex gap-2">
              <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => setParams({ informe: r.clave }, { replace: true })}><Eye size={15} aria-hidden />Ver</Boton>
              {r.exportar && <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => void exportar(r)}><Download size={15} aria-hidden />Excel</Boton>}
            </div>
          </div>
        ))}
      </section>
      {actual && (
        <div className={cn('flex flex-col gap-4 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
          {d && (
            <>
              <Tarjeta titulo={d.titulo} subtitulo={Object.entries(d.meta).map(([k, v]) => `${k}: ${v}`).join(' · ')}>
                {d.avisos.map((a) => <Aviso key={a} tipo="info">{a}</Aviso>)}
                <div className="overflow-x-auto">
                  <table className="w-full text-[13px]">
                    <thead className="text-left uppercase"><tr>{d.columnas.map((c) => <th key={c.clave} className={cn('px-3 py-2.5', ['moneda', 'porcentaje', 'entero'].includes(c.tipo) && 'text-right')}>{c.titulo}</th>)}</tr></thead>
                    <tbody>
                      {d.data.map((f, i) => (
                        <tr key={i} className="border-b border-slate-100">{d.columnas.map((c) => <td key={c.clave} className={cn('px-3 py-2.5', ['moneda', 'porcentaje', 'entero'].includes(c.tipo) && 'text-right tabular-nums')}>{celda(f[c.clave], c.tipo)}</td>)}</tr>
                      ))}
                      {d.data.length === 0 && <tr><td colSpan={d.columnas.length} className="px-4 py-6 text-center text-slate-400">No hay datos para estos filtros.</td></tr>}
                    </tbody>
                  </table>
                </div>
              </Tarjeta>
              <Paginador actual={d.current_page} ultima={d.last_page} total={d.total} desde={d.from} hasta={d.to} onCambio={setPagina} />
            </>
          )}
        </div>
      )}
    </div>
  )
}

import { useEffect, useState } from 'react'
import { CalendarClock, CircleAlert, Download, FileText, TrendingDown, TrendingUp } from 'lucide-react'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { Filtro, Insignia, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { api, descargar, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'
import iconoChevron from '@/assets/icons/chevron-abajo.svg'
import iconoAlerta from '@/assets/icons/alerta.svg'

interface Fila { contraparte: string; documentos: number; total: number; [tramo: string]: number | string }
interface Bloque { totales: Record<string, number>; total: number; documentos: number; vencido: number; vinculadas_excluidas: number; contrapartes: Fila[] }
interface Datos { fecha: string; grupo: boolean; tramos: Record<string, string>; por_cobrar: Bloque; por_pagar: Bloque }
type Vista = 'cobrar' | 'pagar'

const hoy = () => new Date().toLocaleDateString('en-CA')
const soles = (n: number) => `S/ ${importe(n)}`
const porcentaje = (parte: number, total: number) => (total > 0 ? `${Math.round((parte / total) * 100)}% del total` : 'Sin saldo')

/** Muestra el tramo con el mismo texto corto del diseño. */
const TITULO_TRAMO: Record<string, string> = { corriente: 'Por vencer', d1_30: '1–30', d31_60: '31–60', d61_90: '61–90', d90_mas: '+90' }

function Kpi({ icono: Icono, titulo, valor, pie, nota, alerta }: { icono: typeof TrendingUp; titulo: string; valor: number; pie?: string; nota: string; alerta?: boolean }) {
  return (
    <TarjetaKpi
      icono={<Icono size={18} className="text-azul-600" aria-hidden />}
      titulo={titulo}
      valor={soles(valor)}
      pie={alerta ? <div className="flex items-center gap-2"><Insignia tono="error">Revisar</Insignia><span className="text-xs leading-4 text-slate-400">{nota}</span></div> : <span className="text-xs leading-4 text-slate-400">{pie ?? nota}</span>}
    />
  )
}

function Tabla({ titulo, b, tramos }: { titulo: string; b: Bloque; tramos: Record<string, string> }) {
  const claves = Object.keys(tramos)
  const rojo = (k: string) => k === 'd90_mas'
  return (
    <Tarjeta titulo={titulo} subtitulo="Montos en soles por días de atraso" derecha={b.vinculadas_excluidas > 0 ? <span className="text-xs text-slate-400">Sin contar {soles(b.vinculadas_excluidas)} entre vinculadas</span> : undefined}>
      <div className="overflow-x-auto">
        <table className="w-full text-[13px]">
          <thead className="text-left uppercase">
            <tr>
              <th className="rounded-l-[10px] px-4 py-2.5">Contraparte</th>
              {claves.map((k) => <th key={k} className={cn('px-3 py-2.5 text-right whitespace-nowrap', k === 'sin_vencimiento' && '!text-amber-700')}>{TITULO_TRAMO[k] ?? tramos[k]}</th>)}
              <th className="rounded-r-[10px] px-4 py-2.5 text-right">Total</th>
            </tr>
          </thead>
          <tbody>
            {b.contrapartes.map((c) => (
              <tr key={c.contraparte} className="border-b border-slate-100">
                <td className="px-4 py-2.5"><div className="font-semibold text-marino-950">{c.contraparte}</div><div className="text-[11px] leading-4 text-slate-400">{c.documentos} documento(s)</div></td>
                {claves.map((k) => {
                  const v = Number(c[k])
                  return <td key={k} className={cn('px-3 py-2.5 text-right tabular-nums', !v && 'text-slate-400', v && rojo(k) && 'font-semibold text-error')}>{v ? importe(v) : '—'}</td>
                })}
                <td className="px-4 py-2.5 text-right font-semibold text-marino-950 tabular-nums">{importe(c.total)}</td>
              </tr>
            ))}
            {b.contrapartes.length === 0 && <tr><td colSpan={claves.length + 2} className="px-3 py-8 text-center text-slate-500">Sin documentos pendientes.</td></tr>}
          </tbody>
          <tfoot>
            <tr className="bg-azul-50 font-semibold text-marino-950">
              <td className="rounded-l-[10px] px-4 py-2.5">Total</td>
              {claves.map((k) => <td key={k} className={cn('px-3 py-2.5 text-right tabular-nums', rojo(k) && b.totales[k] > 0 && 'text-error')}>{importe(b.totales[k])}</td>)}
              <td className="rounded-r-[10px] px-4 py-2.5 text-right tabular-nums">{importe(b.total)}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </Tarjeta>
  )
}

export default function Antiguedad() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [fecha, setFecha] = useState(hoy())
  const [vista, setVista] = useState<Vista>('cobrar')
  const [d, setD] = useState<Datos | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    const q = new URLSearchParams({ fecha }); if (empresa) q.set('empresa_id', empresa)
    setCargando(true)
    api<Datos>(`/tesoreria/antiguedad?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }, [empresa, fecha])

  const fechaTexto = new Date(`${fecha}T00:00:00`).toLocaleDateString('es-PE', { day: 'numeric', month: 'short', year: 'numeric' })

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Tesorería · Antigüedad" titulo="Antigüedad de cuentas por cobrar y pagar" subtitulo="Cuánto nos deben y debemos, y hace cuánto tiempo">
        <Boton variante="borde" className="no-print inline-flex items-center gap-2" onClick={() => window.print()}><FileText size={18} aria-hidden />Imprimir / PDF</Boton>
        <Boton variante="borde" className="no-print inline-flex items-center gap-2" onClick={() => descargar(`/tesoreria/reporte?fecha=${fecha}${empresa ? `&empresa_id=${empresa}` : ''}`, `tesoreria-${fecha}.xlsx`).catch((e: Error) => setError(e.message))}><Download size={18} aria-hidden />Reporte en Excel</Boton>
      </EncabezadoPagina>

      <div className="no-print filtros-movil flex flex-wrap items-center gap-2.5">
        <Pestanas etiqueta="Ver" valor={vista} onChange={setVista} opciones={[['cobrar', 'Por cobrar'], ['pagar', 'Por pagar']]} />
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todo el grupo' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
        <label className="relative flex shrink-0 cursor-pointer items-center gap-2.5 rounded-full border border-slate-200 bg-white px-3.5 py-2 transition focus-within:border-azul-600 hover:border-slate-400 max-md:px-3 max-md:py-2.5">
          <img src={iconoCalendario} alt="" className="size-[18px] max-md:hidden" />
          <span className="flex flex-col">
            <span className="text-[11px] leading-4 font-semibold tracking-[0.08em] text-slate-400 uppercase max-md:hidden">A la fecha</span>
            <span className="text-sm leading-5 font-semibold text-marino-950">{fechaTexto}</span>
          </span>
          <img src={iconoChevron} alt="" className="size-4" />
          <input type="date" aria-label="A la fecha" value={fecha} onChange={(e) => e.target.value && setFecha(e.target.value)} onClick={(e) => e.currentTarget.showPicker?.()} className="absolute inset-0 size-full cursor-pointer opacity-0" />
        </label>
      </div>

      {error && <Aviso>{error}</Aviso>}
      {d && (
        <>
          <section aria-label="Resumen" className="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Kpi icono={TrendingUp} titulo="Por cobrar" valor={d.por_cobrar.total} nota={`${d.por_cobrar.contrapartes.length} contraparte(s)`} />
            <Kpi icono={CircleAlert} titulo="Por cobrar vencido" valor={d.por_cobrar.vencido} nota={porcentaje(d.por_cobrar.vencido, d.por_cobrar.total)} alerta={d.por_cobrar.vencido > 0} />
            <Kpi icono={TrendingDown} titulo="Por pagar" valor={d.por_pagar.total} nota={`${d.por_pagar.contrapartes.length} contraparte(s)`} />
            <Kpi icono={CalendarClock} titulo="Por pagar vencido" valor={d.por_pagar.vencido} nota={porcentaje(d.por_pagar.vencido, d.por_pagar.total)} />
          </section>
          <div className={cn(vista !== 'cobrar' && 'hidden print:block')}><Tabla titulo="Por cobrar" b={d.por_cobrar} tramos={d.tramos} /></div>
          <div className={cn(vista !== 'pagar' && 'hidden print:block')}><Tabla titulo="Por pagar" b={d.por_pagar} tramos={d.tramos} /></div>
          <div className="flex items-center gap-2.5 rounded-xl bg-azul-600/10 px-4 py-3">
            <img src={iconoAlerta} alt="" aria-hidden className="size-[18px] shrink-0" />
            <p className="text-[13px] leading-5 text-slate-800">Días de vencido al {d.fecha.split('-').reverse().join('/')}. Lo que no tiene fecha de vencimiento va aparte: no se da por corriente.{d.grupo && ' Vista de todo el grupo: sin cuentas entre vinculadas.'}</p>
          </div>
        </>
      )}
    </div>
  )
}

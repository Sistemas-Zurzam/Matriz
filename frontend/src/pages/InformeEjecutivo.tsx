import { Printer } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { Filtro, Tarjeta } from '@/components/rentabilidad'
import { Chip } from '@/components/chips'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import iconoEmpresa from '@/assets/icons/empresa.svg'

interface Informe {
  periodo: string; empresa: string; generado: string; responsable: string; nota: string; avisos: string[]
  secciones: {
    financiero?: { empresas: number; con_datos: number; preliminares: number; ingresos: number | null; utilidad_operativa: number | null; utilidad_neta: number | null; margen_neto: number | null; eliminado: boolean; detalle: { empresa: string; ingresos: number | null; utilidad_neta: number | null; estado: string }[] }
    riesgos?: { total: number; por_nivel: Record<string, number>; principales: { riesgo: string; empresa: string | null; nivel: string; responsable: string | null; limite: string | null }[] }
    planes?: { total: number; por_estado: Record<string, number>; vencidos: number }
    obligaciones?: { total: number; vencidas: number; proximas: { fecha: string; dias: number; obligacion: string; empresa: string | null; importe: number | null }[] }
    calidad?: { registros: number; sin_validar: number | null; validados: number | null; observados: number }
    hallazgos?: { total: number; criticos: number; principales: { prioridad: string; problema: string; datos: string; empresa: string; accion: string }[] }
  }
}

const vacio = (v: number | null | undefined, f: (n: number) => string) => (v === null || v === undefined ? 'Sin datos' : f(v))
const fecha = (f: string) => f.split('-').reverse().join('/')

function Dato({ titulo, valor, nota }: { titulo: string; valor: string; nota?: string }) {
  return (
    <div className="flex flex-col gap-1 rounded-2xl border border-slate-100 p-4">
      <span className="text-sm text-slate-600">{titulo}</span>
      <b className="text-2xl tabular-nums text-marino-950">{valor}</b>
      {nota && <span className="text-xs text-slate-600">{nota}</span>}
    </div>
  )
}

function Tabla({ cols, filas }: { cols: string[]; filas: ReactNode[][] }) {
  if (!filas.length) return <p className="text-sm text-slate-600">Nada para destacar con los datos registrados.</p>
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-[13px]">
        <thead className="text-left uppercase"><tr>{cols.map((c) => <th key={c} className="px-3 py-2.5">{c}</th>)}</tr></thead>
        <tbody>{filas.map((f, i) => <tr key={i} className="border-b border-slate-100">{f.map((c, j) => <td key={j} className="px-3 py-2.5 align-top">{c}</td>)}</tr>)}</tbody>
      </table>
    </div>
  )
}

/** Informe ejecutivo corporativo: resumen de una página con lo más importante de los reportes que el perfil puede ver. Se guarda como PDF con «Imprimir». */
export default function InformeEjecutivo() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [periodo, setPeriodo] = useState('')
  const [d, setD] = useState<Informe | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    const q = new URLSearchParams(); if (empresa) q.set('empresa_id', empresa); if (periodo) q.set('periodo', periodo)
    setCargando(true)
    api<Informe>(`/reportes/ejecutivo?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => { setD(null); setError(e.message) }).finally(() => setCargando(false))
  }, [empresa, periodo])

  const s = d?.secciones
  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Dirección" titulo="Informe ejecutivo" subtitulo="Resumen de lo más importante del grupo con los datos registrados. Solo incluye lo que su perfil puede ver.">
        <Boton variante="borde" className="no-print inline-flex items-center gap-2" onClick={() => window.print()}><Printer size={15} aria-hidden />Imprimir o guardar PDF</Boton>
      </EncabezadoPagina>
      {error && <Aviso>{error}</Aviso>}
      <div className="no-print flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
        <label className="flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-600">
          <span className="text-xs font-semibold tracking-[0.08em] text-slate-400 uppercase">Periodo</span>
          <input aria-label="Periodo" type="month" value={periodo} onChange={(e) => setPeriodo(e.target.value)} className="bg-transparent outline-none" />
          {periodo && <button type="button" onClick={() => setPeriodo('')} className="text-xs text-azul-600 underline">Mes anterior</button>}
        </label>
      </div>
      {cargando && !d && <p role="status" className="text-sm text-slate-600">Preparando el informe…</p>}
      {d && s && (
        <div className={cargando ? 'flex flex-col gap-6 opacity-60' : 'flex flex-col gap-6'} aria-busy={cargando}>
          <p className="text-sm text-slate-600">Periodo {d.periodo} · {d.empresa} · Generado {d.generado} por {d.responsable}</p>
          {d.avisos.map((a) => <Aviso key={a} tipo="info">{a}</Aviso>)}

          {s.financiero && (
            <Tarjeta titulo="Resultados del periodo" subtitulo={`${s.financiero.con_datos} de ${s.financiero.empresas} empresas con datos${s.financiero.preliminares ? ` · ${s.financiero.preliminares} preliminares` : ''}`}>
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <Dato titulo="Ingresos" valor={vacio(s.financiero.ingresos, importe)} nota={s.financiero.eliminado ? 'Sin ventas entre empresas del grupo' : undefined} />
                <Dato titulo="Utilidad operativa" valor={vacio(s.financiero.utilidad_operativa, importe)} />
                <Dato titulo="Utilidad neta" valor={vacio(s.financiero.utilidad_neta, importe)} />
                <Dato titulo="Margen neto" valor={vacio(s.financiero.margen_neto, (n) => `${n.toFixed(1)}%`)} nota="Sobre los ingresos del grupo" />
              </div>
              <Tabla cols={['Empresa', 'Ingresos propios', 'Utilidad neta', 'Estado']} filas={s.financiero.detalle.map((e) => [e.empresa, vacio(e.ingresos, importe), vacio(e.utilidad_neta, importe), <Chip key="e" valor={e.estado} />])} />
            </Tarjeta>
          )}

          {s.hallazgos && (
            <Tarjeta titulo="Hallazgos principales" subtitulo={`${s.hallazgos.total} en total · ${s.hallazgos.criticos} críticos`}>
              <Tabla cols={['Prioridad', 'Problema', 'Empresa', 'Acción sugerida']} filas={s.hallazgos.principales.map((h) => [<Chip key="p" valor={h.prioridad} />, <span key="d"><b>{h.problema}</b><br /><span className="text-slate-600">{h.datos}</span></span>, h.empresa, h.accion])} />
            </Tarjeta>
          )}

          <div className="grid gap-6 lg:grid-cols-2">
            {s.riesgos && (
              <Tarjeta titulo="Riesgos" subtitulo={`${s.riesgos.total} registrados`}>
                <div className="flex flex-wrap gap-2">{Object.entries(s.riesgos.por_nivel).map(([n, c]) => <span key={n} className="flex items-center gap-1.5 text-sm"><Chip valor={n} /> {c}</span>)}</div>
                <Tabla cols={['Riesgo', 'Nivel', 'Responsable']} filas={s.riesgos.principales.map((r) => [r.riesgo, <Chip key="n" valor={r.nivel} />, r.responsable ?? '—'])} />
              </Tarjeta>
            )}
            {s.planes && (
              <Tarjeta titulo="Planes de acción" subtitulo={`${s.planes.total} en seguimiento · ${s.planes.vencidos} vencidos`}>
                {s.planes.total === 0 ? <p className="text-sm text-slate-600">No hay planes registrados.</p> : <div className="flex flex-wrap gap-2">{Object.entries(s.planes.por_estado).map(([n, c]) => <span key={n} className="flex items-center gap-1.5 text-sm"><Chip valor={n} /> {c}</span>)}</div>}
              </Tarjeta>
            )}
          </div>

          {s.obligaciones && (
            <Tarjeta titulo="Obligaciones próximas" subtitulo={`${s.obligaciones.total} vencidas o a 30 días · ${s.obligaciones.vencidas} vencidas`}>
              <Tabla cols={['Fecha', 'Obligación', 'Empresa', 'Importe']} filas={s.obligaciones.proximas.map((o) => [fecha(o.fecha), o.obligacion, o.empresa ?? '—', vacio(o.importe, importe)])} />
            </Tarjeta>
          )}

          {s.calidad && (
            <Tarjeta titulo="Calidad de la información" subtitulo="Registros validados y observados">
              <div className="grid gap-3 sm:grid-cols-3">
                <Dato titulo="Registros" valor={String(s.calidad.registros)} />
                <Dato titulo="Validados" valor={vacio(s.calidad.validados, (n) => `${n.toFixed(1)}%`)} />
                <Dato titulo="Observados" valor={String(s.calidad.observados)} />
              </div>
            </Tarjeta>
          )}
          <p className="text-xs text-slate-600">{d.nota}</p>
        </div>
      )}
    </div>
  )
}

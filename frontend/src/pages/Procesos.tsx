import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Filtro, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { Aviso, EncabezadoPagina, Pestanas } from '@/components/ui'
import { RegistrosTabla } from '@/pages/Registros'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import { ShieldAlert, TriangleAlert, ShieldCheck, ListChecks } from 'lucide-react'

interface Celda { probabilidad: number; impacto: number; nivel: string; cantidad: number; riesgos: { id: number; riesgo: string; empresa: string; estado: string }[] }
interface Datos { celdas: Celda[]; abiertos: number; niveles: Record<string, number>; sin_verificar: number }

type Pestana = 'riesgos' | 'procesos'
const PESTANAS: { clave: Pestana; texto: string; recurso: string }[] = [
  { clave: 'riesgos', texto: 'Matriz de riesgos', recurso: 'riesgos' },
  { clave: 'procesos', texto: 'Catálogo de procesos', recurso: 'procesos' },
]
const colorDe = (n: number) => (n >= 15 ? 'bg-red-200 text-red-900' : n >= 9 ? 'bg-amber-200 text-amber-900' : n >= 5 ? 'bg-sky-100 text-sky-900' : 'bg-emerald-100 text-emerald-900')
const ESCALA = [1, 2, 3, 4, 5]

/** Procesos y riesgos: mapa de calor de la matriz de riesgos y el catálogo de procesos. */
export default function Procesos() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const visibles = PESTANAS.filter((p) => user?.menu.includes(p.recurso))
  const pestana: Pestana = visibles.find((p) => p.clave === params.get('pestana'))?.clave ?? visibles[0]?.clave ?? 'riesgos'
  const [empresa, setEmpresa] = useState('')
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [d, setD] = useState<Datos | null>(null)
  const [sel, setSel] = useState<Celda | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    if (pestana !== 'riesgos') return
    const q = new URLSearchParams(); if (empresa) q.set('empresa_id', empresa)
    setCargando(true); setSel(null)
    api<Datos>(`/procesos/matriz?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }, [empresa, pestana])

  const celda = (p: number, i: number) => d?.celdas.find((c) => c.probabilidad === p && c.impacto === i)
  const icono = (I: typeof ShieldAlert) => <I size={18} className="text-azul-600" aria-hidden />

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && pestana === 'riesgos' && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Control" titulo="Procesos y riesgos" subtitulo="Cada proceso se levanta, se identifican deficiencias, se propone la mejora y pasa por aprobación antes de implementarse." />
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={(p) => setParams(p === visibles[0]?.clave ? {} : { pestana: p }, { replace: true })} opciones={visibles.map((p) => [p.clave, p.texto])} />
      {error && <Aviso>{error}</Aviso>}

      {pestana === 'procesos' && <RegistrosTabla recurso="procesos" incrustada aviso={<Aviso tipo="info">Cada proceso se levanta, se identifican deficiencias, se propone la mejora y pasa por aprobación antes de implementarse. La versión y el estado quedan registrados.</Aviso>} />}

      {pestana === 'riesgos' && (
        <>
          <div className="filtros-movil flex flex-wrap items-center gap-2.5">
            <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
          </div>
          {d && (
            <>
              <section aria-label="Resumen" className="grid grid-cols-2 gap-4 md:grid-cols-4">
                <TarjetaKpi icono={icono(ListChecks)} titulo="Riesgos abiertos" valor={String(d.abiertos)} nota="Sin contar los mitigados" />
                <TarjetaKpi icono={icono(ShieldAlert)} titulo="Críticos" valor={String(d.niveles['Crítico'])} tonoValor={d.niveles['Crítico'] > 0 ? 'error' : undefined} nota="Nivel 15 o más" />
                <TarjetaKpi icono={icono(TriangleAlert)} titulo="Altos" valor={String(d.niveles['Alto'])} nota="Nivel 9 a 14" />
                <TarjetaKpi icono={icono(ShieldCheck)} titulo="Sin verificar" valor={String(d.sin_verificar)} nota="Validación de cumplimiento pendiente" />
              </section>
              <Tarjeta titulo="Mapa de calor: probabilidad × impacto" subtitulo="Nivel = probabilidad × impacto: 15 o más, crítico; 9 a 14, alto; 5 a 8, medio. Los riesgos mitigados no se cuentan.">
                <div className="overflow-x-auto">
                  <div role="img" aria-label="Cantidad de riesgos por probabilidad e impacto" className="grid min-w-[420px] grid-cols-[72px_repeat(5,1fr)] gap-1.5 text-xs">
                    <span />
                    {ESCALA.map((i) => <span key={i} className="py-1 text-center text-slate-500">Impacto {i}</span>)}
                    {[...ESCALA].reverse().map((p) => (
                      <div key={p} className="contents">
                        <span className="flex items-center text-slate-500">Prob. {p}</span>
                        {ESCALA.map((i) => {
                          const c = celda(p, i)
                          return (
                            <button key={i} type="button" disabled={!c} onClick={() => c && setSel(c)} title={c?.riesgos.map((r) => r.riesgo).join(' · ') || 'Sin riesgos'}
                              className={cn('h-14 rounded-lg text-base font-semibold', colorDe(p * i), c && 'cursor-pointer ring-azul-600 hover:ring-2', sel?.probabilidad === p && sel.impacto === i && 'ring-2')}>{c?.cantidad ?? ''}</button>
                          )
                        })}
                      </div>
                    ))}
                  </div>
                </div>
                {sel && (
                  <div className="mt-4 rounded-xl bg-slate-50 p-4 text-sm">
                    <b className="text-marino-950">Probabilidad {sel.probabilidad}, impacto {sel.impacto} · {sel.nivel}</b>
                    <ul className="mt-2 list-disc pl-5 text-slate-600">{sel.riesgos.map((r) => <li key={r.id}>{r.riesgo} <span className="text-slate-400">· {r.empresa} · {r.estado}</span></li>)}</ul>
                  </div>
                )}
              </Tarjeta>
            </>
          )}
          <RegistrosTabla recurso="riesgos" incrustada />
        </>
      )}
    </div>
  )
}

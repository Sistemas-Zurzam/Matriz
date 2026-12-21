import { Lightbulb } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Paginador } from '@/components/Paginador'
import { Chip } from '@/components/chips'
import { TarjetaKpi } from '@/components/rentabilidad'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'

type Prioridad = 'Crítica' | 'Alta' | 'Media' | 'Baja'
const PRIORIDADES: Prioridad[] = ['Crítica', 'Alta', 'Media', 'Baja']
interface Hallazgo {
  prioridad: Prioridad; clave: string; problema: string; datos: string; empresa_id: number | null; empresa: string; impacto: number | null
  accion: string; responsable: string; validacion: string; plan_creado: boolean
}
interface Datos extends Pagina<Hallazgo> { resumen: { por_prioridad: Record<Prioridad, number>; impacto: number; total: number } }

/** Centro de inteligencia gerencial: propone con los datos registrados; el sistema no ejecuta decisiones. Solo Gerencia. */
export default function Inteligencia() {
  const [datos, setDatos] = useState<Datos | null>(null)
  const [prioridad, setPrioridad] = useState<'' | Prioridad>('')
  const [n, setN] = useState(1)
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState('')

  const cargar = useCallback(async () => {
    try { setDatos(await api<Datos>(`/inteligencia?pagina=${n}${prioridad ? `&prioridad=${encodeURIComponent(prioridad)}` : ''}`)); setError('') } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cargar') }
  }, [n, prioridad])
  useEffect(() => { setN(1) }, [prioridad])
  useEffect(() => { void cargar() }, [cargar])

  async function crearPlan(h: Hallazgo) {
    setOcupado(h.clave); setError('')
    try { await api('/inteligencia/plan', { method: 'POST', body: JSON.stringify({ clave: h.clave, empresa_id: h.empresa_id }) }); await cargar() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo crear el plan') } finally { setOcupado('') }
  }

  const r = datos?.resumen
  return (
    <div className="space-y-5">
      <EncabezadoPagina eyebrow="Análisis · Inteligencia gerencial" titulo="Inteligencia gerencial" subtitulo="Recomendaciones calculadas con los datos registrados y reglas visibles en cada hallazgo." />
      <Aviso tipo="info">El sistema no ejecuta decisiones financieras, laborales, tributarias ni legales: propone, y un responsable decide, con validación profesional cuando se indica. Lo que no tiene datos suficientes no genera hallazgo ni se asume en cero.</Aviso>
      {error && <Aviso>{error}</Aviso>}
      {r && (
        <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
          {PRIORIDADES.map((p) => <TarjetaKpi key={p} icono={<Lightbulb size={18} className="text-azul-600" aria-hidden />} titulo={`Prioridad ${p.toLowerCase()}`} valor={String(r.por_prioridad[p])} activo={prioridad === p} onClick={() => setPrioridad(prioridad === p ? '' : p)} tonoValor={p === 'Crítica' && r.por_prioridad[p] ? 'error' : undefined} />)}
          <TarjetaKpi icono={<Lightbulb size={18} className="text-azul-600" aria-hidden />} titulo="Impacto económico estimado" valor={`S/ ${importe(r.impacto)}`} />
        </div>
      )}
      {r && <p className="text-xs text-slate-500">El impacto suma los hallazgos que tienen importe; puede haber traslapes entre ellos.</p>}
      {datos?.data.map((h) => (
        <section key={h.clave} className="space-y-3 rounded-[20px] border border-slate-100 bg-white p-5">
          <div className="flex flex-wrap items-center gap-2"><h2 className="mr-auto font-semibold text-marino-950">{h.problema}</h2><Chip valor={h.prioridad} /><span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{h.empresa}</span></div>
          <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div className="sm:col-span-2"><dt className="text-slate-500">Datos que lo sustentan</dt><dd>{h.datos}</dd></div>
            <div><dt className="text-slate-500">Impacto económico estimado</dt><dd className="tabular-nums">{h.impacto != null ? `S/ ${importe(h.impacto)}` : 'No cuantificado'}</dd></div>
            <div><dt className="text-slate-500">Responsable propuesto</dt><dd>{h.responsable}</dd></div>
            <div className="sm:col-span-2"><dt className="text-slate-500">Acción sugerida</dt><dd>{h.accion}</dd></div>
            <div><dt className="text-slate-500">Validación profesional</dt><dd>{h.validacion}</dd></div>
          </dl>
          <div>{h.plan_creado ? <span className="text-sm text-emerald-800">Plan de acción creado: está en Alertas y planes de acción.</span> : <Boton disabled={ocupado === h.clave} onClick={() => void crearPlan(h)}>Crear plan de acción</Boton>}</div>
        </section>
      ))}
      {datos && datos.data.length === 0 && <Aviso tipo="ok">Sin hallazgos con los datos y umbrales actuales.</Aviso>}
      {datos && <Paginador actual={datos.current_page} ultima={datos.last_page} total={datos.total} desde={datos.from} hasta={datos.to} onCambio={setN} />}
    </div>
  )
}

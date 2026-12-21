import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Filtro, Insignia, Tarjeta } from '@/components/rentabilidad'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { RegistrosTabla } from '@/pages/Registros'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'

interface Mes { periodo: string; ingreso_presupuestado: number | null; ingreso_real: number | null; gasto_presupuestado: number | null; gasto_real: number | null; desviacion_gasto: number | null; desviacion_ingreso: number | null }
interface Ejecucion { anio: number; meses: Mes[]; ejecucion_visible: boolean }
interface Fila { clave: string; texto: string; base: number | null; escenario: number | null; variacion: number | null }
interface Simulacion { periodo: string | null; sin_datos: boolean; filas?: Fila[]; avisos?: string[]; salida_unica?: number; nuevo_endeudamiento?: number }

type Pestana = 'ejecucion' | 'registro' | 'simulador'
const PESTANAS: { clave: Pestana; texto: string }[] = [
  { clave: 'ejecucion', texto: 'Presupuesto y ejecución' }, { clave: 'registro', texto: 'Presupuesto por empresa y periodo' }, { clave: 'simulador', texto: 'Simulador de escenarios' },
]
const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic']
const soles = (n: number) => `S/ ${importe(n)}`
const celda = (n: number | null) => (n === null ? <span className="text-slate-400">—</span> : importe(n))
const pct = (n: number | null) => (n === null ? '—' : `${n > 0 ? '+' : ''}${(n * 100).toFixed(1)} %`)

const INICIAL = { ventas: 0, costos: 0, gastos: 0, personas: 0, regularizacion: 0, prestamo: 0, maquinaria: 0 }
type Escenario = typeof INICIAL
const CONTROLES: { k: keyof Escenario; texto: string; unidad: string; min: number; max: number; paso: number }[] = [
  { k: 'ventas', texto: 'Ventas', unidad: '%', min: -40, max: 60, paso: 1 },
  { k: 'costos', texto: 'Costos directos unitarios', unidad: '%', min: -20, max: 40, paso: 1 },
  { k: 'gastos', texto: 'Gastos operativos', unidad: '%', min: -50, max: 100, paso: 5 },
  { k: 'personas', texto: 'Contratación de personas', unidad: '', min: 0, max: 30, paso: 1 },
  { k: 'regularizacion', texto: 'Regularización laboral (pago único, S/)', unidad: 'S/', min: 0, max: 300000, paso: 5000 },
  { k: 'prestamo', texto: 'Nuevo préstamo (S/)', unidad: 'S/', min: 0, max: 500000, paso: 10000 },
  { k: 'maquinaria', texto: 'Compra de maquinaria (S/)', unidad: 'S/', min: 0, max: 500000, paso: 10000 },
]
const PRESETS: Record<string, Partial<Escenario>> = { Conservador: { ventas: -10, costos: 5, gastos: -10 }, Base: {}, Optimista: { ventas: 15, costos: -2, gastos: 10 } }

/** Presupuestos y simulación: presupuesto frente a ejecución y un simulador sobre el último mes con resultados. */
export default function Presupuestos() {
  const { user } = useAuth()
  const anioActual = new Date().getFullYear()
  const [params, setParams] = useSearchParams()
  const pestana: Pestana = PESTANAS.find((p) => p.clave === params.get('pestana'))?.clave ?? 'ejecucion'
  const [anio, setAnio] = useState(String(anioActual))
  const [empresa, setEmpresa] = useState('')
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [ej, setEj] = useState<Ejecucion | null>(null)
  const [esc, setEsc] = useState<Escenario>(INICIAL)
  const [tasa, setTasa] = useState('')
  const [sim, setSim] = useState<Simulacion | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const verResultados = user?.menu.includes('contab-resultados')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    if (pestana !== 'ejecucion') return
    const q = new URLSearchParams({ anio }); if (empresa) q.set('empresa_id', empresa)
    setCargando(true)
    api<Ejecucion>(`/presupuestos/ejecucion?${q}`).then((r) => { setEj(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }, [anio, empresa, pestana])
  useEffect(() => {
    if (pestana !== 'simulador' || !verResultados) return
    const q = new URLSearchParams(Object.entries(esc).map(([k, v]) => [k, String(v)])); if (empresa) q.set('empresa_id', empresa); if (tasa !== '') q.set('tasa_prestamo', tasa)
    setCargando(true)
    const t = setTimeout(() => api<Simulacion>(`/presupuestos/simular?${q}`).then((r) => { setSim(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false)), 350)
    return () => clearTimeout(t)
  }, [esc, tasa, empresa, pestana, verResultados])

  const filtroEmpresa = <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
  const textoValor = (c: (typeof CONTROLES)[number]) => (c.unidad === '%' ? `${esc[c.k] > 0 ? '+' : ''}${esc[c.k]} %` : c.unidad === 'S/' ? soles(esc[c.k]) : String(esc[c.k]))

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && pestana !== 'registro' && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Planificación" titulo="Presupuestos y simulación" subtitulo="Lo presupuestado frente a lo ejecutado, y escenarios sobre el último mes con resultados. Las proyecciones no son resultados reales." />
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={(p) => setParams(p === 'ejecucion' ? {} : { pestana: p }, { replace: true })} opciones={PESTANAS.filter((p) => p.clave !== 'simulador' || verResultados).map((p) => [p.clave, p.texto])} />
      {error && <Aviso>{error}</Aviso>}

      {pestana === 'registro' && <RegistrosTabla recurso="presupuestos" incrustada />}

      {pestana === 'ejecucion' && (
        <>
          <div className="filtros-movil flex flex-wrap items-center gap-2.5">
            <Filtro icono={iconoCalendario} etiqueta="Año" valor={anio} onChange={setAnio} opciones={Array.from({ length: 5 }, (_, i) => String(anioActual + 1 - i)).map((a) => ({ valor: a, texto: a }))} />
            {filtroEmpresa}
          </div>
          {ej && !ej.ejecucion_visible && <Aviso tipo="info">Su perfil no ve el registro de resultados: solo se muestra lo presupuestado.</Aviso>}
          {ej && (
            <Tarjeta titulo="Presupuesto frente a ejecución" subtitulo="Ejecución según el registro de resultados, sin proyecciones. Un mes sin dato queda en blanco, no en cero.">
              <div className="overflow-x-auto">
                <table className="w-full text-[13px]">
                  <thead className="text-left uppercase">
                    <tr><th className="px-4 py-2.5">Mes</th><th className="px-3 py-2.5 text-right">Ingresos presupuestados</th><th className="px-3 py-2.5 text-right">Ingresos reales</th><th className="px-3 py-2.5 text-right">Gasto presupuestado</th><th className="px-3 py-2.5 text-right">Gasto real</th><th className="px-4 py-2.5 text-right">Desviación de gasto</th></tr>
                  </thead>
                  <tbody>
                    {ej.meses.map((m) => (
                      <tr key={m.periodo} className="border-b border-slate-100">
                        <td className="px-4 py-2.5 font-semibold text-marino-950">{MESES[Number(m.periodo.slice(5)) - 1]} {m.periodo.slice(0, 4)}</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{celda(m.ingreso_presupuestado)}</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{celda(m.ingreso_real)}</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{celda(m.gasto_presupuestado)}</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{celda(m.gasto_real)}</td>
                        <td className={cn('px-4 py-2.5 text-right tabular-nums', m.desviacion_gasto !== null && m.desviacion_gasto > 0 && 'font-semibold text-error')}>{pct(m.desviacion_gasto)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Tarjeta>
          )}
        </>
      )}

      {pestana === 'simulador' && (
        <>
          <div className="filtros-movil flex flex-wrap items-center gap-2.5">{filtroEmpresa}</div>
          <Tarjeta titulo="Simulador financiero" subtitulo={sim?.periodo ? `Base: último mes con resultados (${sim.periodo}).` : undefined}>
            <div className="flex flex-col gap-5">
              <Insignia tono="alerta">Proyección: no son resultados reales</Insignia>
              <div className="flex flex-wrap gap-2">
                {Object.entries(PRESETS).map(([n, v]) => <Boton key={n} variante="borde" onClick={() => setEsc({ ...INICIAL, ...v })}>Escenario {n.toLowerCase()}</Boton>)}
                <Boton variante="borde" onClick={() => { setEsc(INICIAL); setTasa('') }}>Reiniciar</Boton>
              </div>
              <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {CONTROLES.map((c) => (
                  <label key={c.k} htmlFor={`sim-${c.k}`} className="flex flex-col gap-1.5 text-xs text-slate-500">
                    <span>{c.texto}: <b className="text-marino-950">{textoValor(c)}</b></span>
                    <input id={`sim-${c.k}`} type="range" min={c.min} max={c.max} step={c.paso} value={esc[c.k]} onChange={(e) => setEsc((s) => ({ ...s, [c.k]: Number(e.target.value) }))} />
                  </label>
                ))}
                <label className="flex flex-col gap-1.5 text-xs text-slate-500">Tasa anual del préstamo (%) — sin tasa no se calculan intereses
                  <input type="number" min="0" step="0.1" value={tasa} onChange={(e) => setTasa(e.target.value)} placeholder="Ej. 16" className="h-10 rounded-xl border border-slate-200 bg-white px-3 text-sm text-marino-950" /></label>
              </div>
              {sim?.sin_datos && <Aviso tipo="info">Aún no hay resultados registrados para simular.</Aviso>}
              {sim?.avisos?.map((a) => <Aviso key={a} tipo="info">{a}</Aviso>)}
              {sim?.filas && (
                <div className="overflow-x-auto">
                  <table className="w-full text-[13px]">
                    <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Impacto proyectado</th><th className="px-3 py-2.5 text-right">Base</th><th className="px-3 py-2.5 text-right">Escenario</th><th className="px-4 py-2.5 text-right">Variación</th></tr></thead>
                    <tbody>
                      {sim.filas.map((f) => (
                        <tr key={f.clave} className="border-b border-slate-100">
                          <td className="px-4 py-2.5 font-semibold text-marino-950">{f.texto}</td>
                          <td className="px-3 py-2.5 text-right tabular-nums">{celda(f.base)}</td>
                          <td className="px-3 py-2.5 text-right tabular-nums">{f.escenario === null ? <span className="text-slate-400">Sin regla validada</span> : importe(f.escenario)}</td>
                          <td className={cn('px-4 py-2.5 text-right tabular-nums', f.variacion !== null && f.variacion < 0 && 'text-error')}>{celda(f.variacion)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
              {sim?.filas && ((sim.salida_unica ?? 0) > 0 || (sim.nuevo_endeudamiento ?? 0) > 0) && (
                <p className="text-xs leading-5 text-slate-500">
                  {(sim.salida_unica ?? 0) > 0 && <>Salida de caja única (regularización y maquinaria): {soles(sim.salida_unica ?? 0)}. </>}
                  {(sim.nuevo_endeudamiento ?? 0) > 0 && <>Nuevo endeudamiento: {soles(sim.nuevo_endeudamiento ?? 0)}.</>}
                </p>
              )}
              <p className="text-xs leading-5 text-slate-500">Supuestos: los costos directos varían con las ventas; cada contratación cuesta el promedio por persona de Dotación del mismo mes; el impuesto usa la regla de renta que validó el Contador. Aperturas de empresas, reestructuración de servicios internos y cambios tributarios se simulan solo con parámetros validados por el Contador.</p>
            </div>
          </Tarjeta>
        </>
      )}
    </div>
  )
}

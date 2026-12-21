import { CircleAlert, Landmark, ReceiptText, Scale, TrendingUp } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Filtro, Insignia, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { useAuth } from '@/auth/AuthContext'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { RegistrosTabla } from '@/pages/Registros'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'
import iconoAlerta from '@/assets/icons/alerta.svg'

interface Fila { empresa_id: number; empresa: string; regimen: string | null; igv: number; renta: number; determinado: number; pagado: number; saldo: number; multas: number; carga: number | null; vencidas: number }
interface Vencimiento { id: number; empresa: string; tributo: string; periodo: string; vence: string; dias: number; importe: number }
interface Datos {
  anio: number; hoy: string; estado: 'Validado' | 'Preliminar'; filas: Fila[]; sin_datos: string[]; vencimientos: Vencimiento[]
  totales: { determinado: number; pagado: number; saldo: number; multas: number; vencidas: number }
  sin_sustento: { registros: number; importe: number } | null
}

const soles = (n: number) => `S/ ${importe(n)}`
const fecha = (f: string) => f.split('-').reverse().join('/')

function alertaDe(dias: number) {
  if (dias < 0) return <Insignia tono="error" punto>Vencida hace {-dias} {-dias === 1 ? 'día' : 'días'}</Insignia>
  if (dias <= 7) return <Insignia tono="alerta" punto>{dias === 0 ? 'Vence hoy' : `Vence en ${dias} ${dias === 1 ? 'día' : 'días'}`}</Insignia>
  return <Insignia tono="neutro" punto>Vence en {dias} días</Insignia>
}

type Pestana = 'resumen' | 'obligaciones' | 'vencimientos' | 'oportunidades' | 'simulador' | 'reglas' | 'recomendaciones'

/** Pestaña → recurso que la alimenta (si lo hay) para mostrarla solo a quien lo ve. */
const PESTANAS: { clave: Pestana; texto: string; recurso: string }[] = [
  { clave: 'resumen', texto: 'Resumen y carga tributaria', recurso: 'tributos' },
  { clave: 'obligaciones', texto: 'Obligaciones y declaraciones', recurso: 'tributos' },
  { clave: 'vencimientos', texto: 'Vencimientos', recurso: 'tributos' },
  { clave: 'oportunidades', texto: 'Oportunidades de ahorro legal', recurso: 'oportunidades-tributarias' },
  { clave: 'simulador', texto: 'Simulador', recurso: 'reglas-tributarias' },
  { clave: 'reglas', texto: 'Reglas tributarias', recurso: 'reglas-tributarias' },
  { clave: 'recomendaciones', texto: 'Recomendaciones', recurso: 'recomendaciones-tributarias' },
]

interface Simulacion {
  ingresos: number; costos: number; utilidad: number; total: number; faltan: string[]
  lineas: { aplica_a: string; regla: string; tasa: number; base: string; monto: number }[]
}

/** Estima un escenario con las reglas validadas por el Contador; no trae tasas propias. */
function Simulador() {
  const [ingresos, setIngresos] = useState('')
  const [costos, setCostos] = useState('')
  const [r, setR] = useState<Simulacion | null>(null)
  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState('')
  const calcular = () => {
    setCargando(true)
    api<Simulacion>(`/tributario/simular?${new URLSearchParams({ ingresos: ingresos || '0', costos: costos || '0' })}`)
      .then((x) => { setR(x); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }
  const campo = 'h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-marino-950 outline-none focus:border-azul-600'
  return (
    <div className="flex flex-col gap-4">
      <Aviso tipo="info">Estimación referencial con las reglas que el Contador validó y que están vigentes. Si falta la regla de un tributo, no se calcula. No reemplaza la declaración.</Aviso>
      <Tarjeta titulo="Escenario" subtitulo="Montos en soles, del periodo que quiere evaluar.">
        <form className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); calcular() }}>
          <label className="flex min-w-48 flex-1 flex-col gap-1 text-xs text-slate-500">Ingresos (S/)
            <input className={campo} type="number" min="0" step="0.01" value={ingresos} onChange={(e) => setIngresos(e.target.value)} /></label>
          <label className="flex min-w-48 flex-1 flex-col gap-1 text-xs text-slate-500">Costos y gastos (S/)
            <input className={campo} type="number" min="0" step="0.01" value={costos} onChange={(e) => setCostos(e.target.value)} /></label>
          <Boton type="submit" disabled={cargando}>{cargando ? 'Calculando…' : 'Simular'}</Boton>
        </form>
      </Tarjeta>
      {error && <Aviso>{error}</Aviso>}
      {r && (
        <Tarjeta titulo="Resultado del escenario" subtitulo={`Utilidad del escenario: ${soles(r.utilidad)}`}>
          {r.faltan.length > 0 && <Aviso tipo="info">Sin regla validada vigente para: {r.faltan.join(', ')}. Regístrela en «Reglas tributarias» y que el Contador la valide.</Aviso>}
          {r.lineas.length > 0 && (
            <div className="overflow-x-auto"><table className="w-full text-sm">
              <thead><tr className="bg-slate-100 text-left text-xs uppercase text-slate-500"><th className="px-3 py-2">Tributo</th><th className="px-3 py-2">Regla</th><th className="px-3 py-2 text-right">Tasa</th><th className="px-3 py-2">Base</th><th className="px-3 py-2 text-right">Estimado</th></tr></thead>
              <tbody>{r.lineas.map((l) => (
                <tr key={l.aplica_a} className="border-b border-slate-100"><td className="px-3 py-3 font-semibold">{l.aplica_a}</td><td className="px-3 py-3">{l.regla}</td><td className="px-3 py-3 text-right tabular-nums">{l.tasa}%</td><td className="px-3 py-3 text-slate-500">{l.base}</td><td className="px-3 py-3 text-right font-semibold tabular-nums">{importe(l.monto)}</td></tr>
              ))}</tbody>
              <tfoot><tr><td colSpan={4} className="px-3 py-3 font-semibold">Total estimado</td><td className="px-3 py-3 text-right font-semibold tabular-nums">{soles(r.total)}</td></tr></tfoot>
            </table></div>
          )}
        </Tarjeta>
      )}
    </div>
  )
}

/** Planeamiento tributario: lo determinado, pagado y por pagar de cada empresa, y qué vence. Resume el registro de obligaciones. */
export default function Tributario() {
  const anioActual = new Date().getFullYear()
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const visibles = PESTANAS.filter((p) => user?.menu.includes(p.recurso))
  const pestana: Pestana = visibles.find((p) => p.clave === params.get('pestana'))?.clave ?? visibles[0]?.clave ?? 'resumen'
  const cambiar = (p: Pestana) => setParams(p === 'resumen' ? {} : { pestana: p }, { replace: true })
  const [anio, setAnio] = useState(String(anioActual))
  const [empresa, setEmpresa] = useState('')
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [d, setD] = useState<Datos | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    const q = new URLSearchParams({ anio }); if (empresa) q.set('empresa_id', empresa)
    setCargando(true)
    api<Datos>(`/tributario/resumen?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }, [anio, empresa])

  const anios = Array.from({ length: 5 }, (_, i) => String(anioActual + 1 - i))

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Contabilidad e impuestos" titulo="Planeamiento tributario" subtitulo="Lo determinado, pagado y por pagar de cada empresa, y lo que vence. El Contador valida; el sistema no calcula impuestos." />
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={cambiar} opciones={visibles.map((p) => [p.clave, p.texto])} />

      {pestana === 'obligaciones' && <RegistrosTabla recurso="tributos" incrustada />}
      {pestana === 'oportunidades' && <RegistrosTabla recurso="oportunidades-tributarias" incrustada aviso={<Aviso tipo="info">Cada oportunidad necesita sustento normativo registrado por el contador, validación profesional y aprobación gerencial antes de aplicarse. El sistema no inventa normas, tasas ni beneficios.</Aviso>} />}
      {pestana === 'reglas' && <RegistrosTabla recurso="reglas-tributarias" incrustada aviso={<Aviso tipo="info">El simulador solo usa reglas validadas por el contador y vigentes. Las tasas las registra y valida el Contador: el sistema no trae ninguna por defecto.</Aviso>} />}
      {pestana === 'recomendaciones' && <RegistrosTabla recurso="recomendaciones-tributarias" incrustada />}
      {pestana === 'simulador' && <Simulador />}
      {(pestana === 'resumen' || pestana === 'vencimientos') && <>
      <div className="filtros-movil flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoCalendario} etiqueta="Año" valor={anio} onChange={setAnio} opciones={anios.map((a) => ({ valor: a, texto: a }))} />
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
        {d && <span className="ml-auto text-xs leading-4 text-slate-400">Estado de la información: {d.estado}</span>}
      </div>

      {error && <Aviso>{error}</Aviso>}
      {d && (
        <>
          {d.estado === 'Preliminar' && d.filas.length > 0 && <Aviso tipo="info">Hay obligaciones sin validar: las cifras son preliminares.</Aviso>}
          {d.sin_datos.length > 0 && <Aviso tipo="info">Sin obligaciones registradas en {d.anio}: {d.sin_datos.join(", ")}</Aviso>}
          {d.sin_sustento && d.sin_sustento.registros > 0 && (
            <Aviso tipo="info">Gastos sin sustento en {d.anio}: {d.sin_sustento.registros} registro(s) por {soles(d.sin_sustento.importe)}. Si no se sustentan podrían no ser deducibles; el impacto lo determina el Contador.</Aviso>
          )}

          {pestana === 'resumen' && <>
          <section aria-label="Resumen" className="grid grid-cols-2 gap-4 md:grid-cols-3 2xl:grid-cols-5">
            <TarjetaKpi icono={<Landmark size={18} className="text-azul-600" aria-hidden />} titulo="Determinado" valor={soles(d.totales.determinado)} nota={`Año ${d.anio}`} />
            <TarjetaKpi icono={<TrendingUp size={18} className="text-azul-600" aria-hidden />} titulo="Pagado" valor={soles(d.totales.pagado)} />
            <TarjetaKpi icono={<Scale size={18} className="text-azul-600" aria-hidden />} titulo="Saldo por pagar" valor={soles(d.totales.saldo)} nota="Después de crédito fiscal y pagos" />
            <TarjetaKpi icono={<ReceiptText size={18} className="text-azul-600" aria-hidden />} titulo="Multas e intereses" valor={soles(d.totales.multas)} />
            <TarjetaKpi icono={<CircleAlert size={18} className="text-azul-600" aria-hidden />} titulo="Declaraciones vencidas" valor={String(d.totales.vencidas)} tonoValor={d.totales.vencidas > 0 ? 'error' : undefined} nota="Pendientes pasada su fecha" />
          </section>

          <Tarjeta titulo={`Carga tributaria por empresa · ${d.anio}`} subtitulo="IGV y renta determinados, pagos y saldo. Carga = (IGV + renta) ÷ ingresos del registro de resultados.">
            <div className="overflow-x-auto">
              <table className="w-full text-[13px]">
                <thead className="text-left uppercase">
                  <tr>
                    <th className="px-4 py-2.5">Empresa</th><th className="px-3 py-2.5">Régimen</th>
                    <th className="px-3 py-2.5 text-right">IGV</th><th className="px-3 py-2.5 text-right">Renta</th><th className="px-3 py-2.5 text-right">Pagado</th>
                    <th className="px-3 py-2.5 text-right">Saldo por pagar</th><th className="px-3 py-2.5 text-right">Multas</th><th className="px-3 py-2.5 text-right">Carga</th><th className="px-4 py-2.5 text-right">Vencidas</th>
                  </tr>
                </thead>
                <tbody>
                  {d.filas.map((f) => (
                    <tr key={f.empresa_id} className="border-b border-slate-100">
                      <td className="px-4 py-2.5 font-semibold text-marino-950">{f.empresa}</td>
                      <td className="px-3 py-2.5 text-slate-600">{f.regimen ?? '—'}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{importe(f.igv)}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{importe(f.renta)}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{importe(f.pagado)}</td>
                      <td className="px-3 py-2.5 text-right font-semibold text-marino-950 tabular-nums">{importe(f.saldo)}</td>
                      <td className={cn('px-3 py-2.5 text-right tabular-nums', f.multas > 0 && 'text-error')}>{f.multas > 0 ? importe(f.multas) : '—'}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{f.carga === null ? '—' : `${(f.carga * 100).toFixed(1)} %`}</td>
                      <td className={cn('px-4 py-2.5 text-right tabular-nums', f.vencidas > 0 && 'font-semibold text-error')}>{f.vencidas}</td>
                    </tr>
                  ))}
                  {d.filas.length === 0 && <tr><td colSpan={9} className="px-3 py-8 text-center text-slate-500">Aún no hay obligaciones registradas en {d.anio}. Regístrelas en <Link to="/r/tributos" className="underline">Obligaciones tributarias</Link>.</td></tr>}
                </tbody>
              </table>
            </div>
          </Tarjeta>

          </>}

          {pestana === 'vencimientos' &&
          <Tarjeta titulo="Vencidas y próximas a vencer" subtitulo="Declaraciones pendientes que ya vencieron o vencen en los próximos 60 días (las 15 más urgentes).">
            <div className="overflow-x-auto">
              <table className="w-full text-[13px]">
                <thead className="text-left uppercase">
                  <tr><th className="px-4 py-2.5">Vence</th><th className="px-3 py-2.5">Obligación</th><th className="px-3 py-2.5">Empresa</th><th className="px-3 py-2.5 text-right">Importe</th><th className="px-4 py-2.5">Alerta</th></tr>
                </thead>
                <tbody>
                  {d.vencimientos.map((v) => (
                    <tr key={v.id} className="border-b border-slate-100">
                      <td className="px-4 py-2.5 whitespace-nowrap">{fecha(v.vence)}</td>
                      <td className="px-3 py-2.5"><span className="font-semibold text-marino-950">{v.tributo}</span> <span className="text-xs text-slate-400">· {v.periodo}</span></td>
                      <td className="px-3 py-2.5">{v.empresa}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{importe(v.importe)}</td>
                      <td className="px-4 py-2.5">{alertaDe(v.dias)}</td>
                    </tr>
                  ))}
                  {d.vencimientos.length === 0 && <tr><td colSpan={5} className="px-3 py-8 text-center text-slate-500">No hay declaraciones pendientes por vencer.</td></tr>}
                </tbody>
              </table>
            </div>
          </Tarjeta>}

          <div className="flex items-center gap-2.5 rounded-xl bg-azul-600/10 px-4 py-3">
            <img src={iconoAlerta} alt="" aria-hidden className="size-[18px] shrink-0" />
            <p className="text-[13px] leading-5 text-slate-800">El sistema no calcula impuestos ni propone normas o tasas: resume lo que Contabilidad registra y lo valida el Contador. Las oportunidades de ahorro y el simulador se agregarán con las reglas que el Contador confirme.</p>
          </div>
        </>
      )}
      </>}
    </div>
  )
}

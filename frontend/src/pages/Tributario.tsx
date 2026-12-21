import { CircleAlert, Landmark, ReceiptText, Scale, TrendingUp } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Filtro, Insignia, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { Aviso, EncabezadoPagina, Pestanas } from '@/components/ui'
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

type Pestana = 'resumen' | 'obligaciones' | 'vencimientos'

/** Planeamiento tributario: lo determinado, pagado y por pagar de cada empresa, y qué vence. Resume el registro de obligaciones. */
export default function Tributario() {
  const anioActual = new Date().getFullYear()
  const [params, setParams] = useSearchParams()
  const pestana: Pestana = (['resumen', 'obligaciones', 'vencimientos'] as const).find((p) => p === params.get('pestana')) ?? 'resumen'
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
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={cambiar} opciones={[['resumen', 'Resumen y carga tributaria'], ['obligaciones', 'Obligaciones y declaraciones'], ['vencimientos', 'Vencimientos']]} />

      {pestana === 'obligaciones' ? <RegistrosTabla recurso="tributos" incrustada /> : <>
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

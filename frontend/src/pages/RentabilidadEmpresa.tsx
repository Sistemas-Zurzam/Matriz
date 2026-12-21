import { useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import { Spinner } from '@/components/Cargando'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { Avatar, Celda, Cabecera, Fila, Filtro, Insignia, Nombre, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { descargarCsv, etiquetaPeriodo, mesCorto, miles, monto, porcentaje, siglas, soles, tonoVariacion, useCarga, variacion, type RentabilidadEmpresaDatos, type RentabilidadGrupoDatos } from '@/lib/rentabilidad'
import { cn } from '@/lib/utils'
import iconoDescargar from '@/assets/icons/descargar.svg'
import iconoPdf from '@/assets/icons/pdf.svg'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'
import iconoComparar from '@/assets/icons/comparar.svg'
import iconoCobros from '@/assets/icons/kpi-cobros.svg'
import iconoCostos from '@/assets/icons/kpi-costos.svg'
import iconoPersonal from '@/assets/icons/kpi-personal.svg'
import iconoUtilidad from '@/assets/icons/kpi-utilidad.svg'
import iconoAlerta from '@/assets/icons/alerta.svg'

const COLUMNAS = 'minmax(0,1fr) 100px 120px 90px 90px 100px 120px 80px'
/** Alto en px de la barra del mes con mayor utilidad. */
const ALTO_BARRA = 162

function Kpi({ icono, titulo, valor, vs, comparar, invertido }: { icono: string; titulo: string; valor: number | null; vs: number | null; comparar: string; invertido?: boolean }) {
  // En costos, que suban no es una buena noticia: el color se invierte.
  const tono = vs === null ? 'neutro' : invertido ? (vs > 0 ? 'alerta' : 'exito') : tonoVariacion(vs)
  return (
    <TarjetaKpi className="min-w-[calc(50%-0.5rem)] flex-1 md:min-w-[200px]" icono={<img src={icono} alt="" className="size-[18px]" />} titulo={titulo} valor={soles(valor)}
      pie={<div className="flex items-center gap-2">{vs === null ? <Insignia tono="neutro">Sin comparación</Insignia> : <Insignia tono={tono}>{variacion(vs)}</Insignia>}<small className="text-xs leading-4 text-slate-400">vs. {etiquetaPeriodo(comparar, true)}</small></div>} />
  )
}

/** Rentabilidad por empresa y área. Sin empresa en la ruta, abre la primera. */
export default function RentabilidadEmpresa() {
  const { empresa } = useParams()
  return empresa ? <Detalle key={empresa} id={empresa} /> : <PrimeraEmpresa />
}

function PrimeraEmpresa() {
  const { datos, error } = useCarga<RentabilidadGrupoDatos>('/rentabilidad/grupo')
  if (datos?.opciones.empresas[0]) return <Navigate to={`/rentabilidad/${datos.opciones.empresas[0].id}`} replace />
  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Análisis · Rentabilidad" titulo="Rentabilidad por empresa y área" />
      {error ? <Aviso>{error}</Aviso> : datos ? <Aviso tipo="info">Todavía no hay empresas registradas. Créelas en <Link to="/r/empresas" className="font-medium underline">Empresas</Link>.</Aviso> : <Spinner />}
    </div>
  )
}

function Detalle({ id }: { id: string }) {
  const navegar = useNavigate()
  const [periodo, setPeriodo] = useState('')
  const [comparar, setComparar] = useState('')
  const [vista, setVista] = useState<'tabla' | 'grafico'>('tabla')
  const ruta = `/rentabilidad/empresa/${id}?${new URLSearchParams({ ...(periodo && { periodo }), ...(comparar && { comparar }) })}`
  const { datos: d, error, cargando } = useCarga<RentabilidadEmpresaDatos>(ruta)

  if (!d) {
    return (
      <div className="flex flex-col gap-6">
        <EncabezadoPagina eyebrow="Análisis · Rentabilidad" titulo="Rentabilidad por empresa y área" />
        {error ? <Aviso>{error} <Link to="/rentabilidad" className="font-medium underline">Volver</Link></Aviso> : <Spinner />}
      </div>
    )
  }

  const o = d.opciones
  const periodos = [...new Set([d.periodo, d.comparar, ...o.periodos])].sort().reverse()
  const maxMes = Math.max(1, ...d.serie.map((m) => Math.abs(m.utilidad ?? 0)))
  const maxArea = Math.max(1, ...d.areas.map((a) => Math.abs(a.utilidad)))
  const c = d.composicion
  const soporteMayor = [...d.areas].filter((a) => a.soporte).sort((a, b) => b.costos + b.personal - (a.costos + a.personal))[0]
  const totalCosto = d.total.costos_directos + d.total.personal + d.total.gastos
  const exportar = () => descargarCsv(`rentabilidad-${d.empresa.nombre}-${d.periodo}`, [
    ['Área', 'Ingresos', 'Costos directos', 'Personal', 'Gastos', 'Utilidad', 'Margen %', `Variación vs. ${d.comparar} %`],
    ...d.areas.map((a) => [a.nombre, a.ingresos, a.costos_directos, a.personal, a.gastos, a.utilidad, a.margen ?? 'Área de soporte', a.vs]),
    [`Total ${d.empresa.nombre}`, d.total.ingresos, d.total.costos_directos, d.total.personal, d.total.gastos, d.total.utilidad, d.total.margen, d.total.vs],
  ])
  const vsTexto = `vs. ${mesCorto(d.comparar).toLowerCase()}.`

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Análisis · Rentabilidad" titulo={d.empresa.nombre} subtitulo="Rentabilidad por área. Ingresos, costos directos, personal y gastos en soles.">
        {d.hay_datos && <Boton variante="borde" className="inline-flex items-center gap-2" onClick={exportar}><img src={iconoDescargar} alt="" className="icono-tinta size-[18px]" />Excel</Boton>}
        <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => window.print()}><img src={iconoPdf} alt="" className="icono-tinta size-[18px]" />PDF</Boton>
      </EncabezadoPagina>

      {error && <Aviso>{error}</Aviso>}
      <div className="no-print filtros-movil flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={id} onChange={(v) => navegar(`/rentabilidad/${v}`)} opciones={o.empresas.map((e) => ({ valor: String(e.id), texto: e.nombre }))} />
        <Filtro icono={iconoCalendario} etiqueta="Periodo" valor={d.periodo} onChange={(v) => { setPeriodo(v); setComparar('') }} opciones={periodos.map((p) => ({ valor: p, texto: etiquetaPeriodo(p) }))} />
        <Filtro icono={iconoComparar} etiqueta="Comparar con" valor={d.comparar} onChange={setComparar} opciones={periodos.filter((p) => p !== d.periodo).map((p) => ({ valor: p, texto: etiquetaPeriodo(p) }))} />
        <span className="ml-auto text-xs leading-4 text-slate-400">Estado de la información: {d.estado}</span>
      </div>

      {!d.hay_datos ? (
        <Aviso tipo="info">No hay resultados registrados de {d.empresa.nombre} para {etiquetaPeriodo(d.periodo, true)}. Cárguelos en <Link to="/r/contab-resultados" className="font-medium underline">Contabilidad</Link> o elija otro periodo.</Aviso>
      ) : (
        <>
          {d.estado === 'Preliminar' && <Aviso tipo="info">Hay registros sin validar: las cifras son preliminares.</Aviso>}
          {d.incompleto && <Aviso tipo="info">Falta el costo de personal de {etiquetaPeriodo(d.periodo, true)}: la utilidad y el margen no se calculan. Se toma de las cuentas 62 del registro de resultados; la dotación de RR. HH. no se suma para no contarla dos veces.</Aviso>}
          <section aria-label="Indicadores" className="flex flex-wrap gap-4">
            <Kpi icono={iconoCobros} titulo="Ingresos" valor={d.kpis.ingresos.valor} vs={d.kpis.ingresos.vs} comparar={d.comparar} />
            <Kpi icono={iconoCostos} titulo="Costos directos" valor={d.kpis.costos_directos.valor} vs={d.kpis.costos_directos.vs} comparar={d.comparar} invertido />
            <Kpi icono={iconoPersonal} titulo="Costo de personal" valor={d.kpis.personal.valor} vs={d.kpis.personal.vs} comparar={d.comparar} invertido />
            <Kpi icono={iconoUtilidad} titulo={`Utilidad${d.kpis.utilidad.margen !== null ? ` · margen ${porcentaje(d.kpis.utilidad.margen)}` : ''}`} valor={d.kpis.utilidad.valor} vs={d.kpis.utilidad.vs} comparar={d.comparar} />
          </section>

          <Tarjeta
            titulo="Rentabilidad por área"
            subtitulo={`${etiquetaPeriodo(d.periodo)} comparado con ${etiquetaPeriodo(d.comparar, true)}`}
            derecha={<Pestanas etiqueta="Vista" valor={vista} onChange={setVista} opciones={[['tabla', 'Tabla'], ['grafico', 'Gráfico']]} />}
          >
            {vista === 'tabla' ? (
              <div role="table" data-modo="tarjetas" aria-label="Rentabilidad por área" className="overflow-x-auto">
                <div className="md:min-w-[860px]">
                  <Cabecera plantilla={COLUMNAS} columnas={['Área', 'Ingresos', 'Costos directos', 'Personal', 'Gastos', 'Utilidad', 'Margen', vsTexto]} />
                  {d.areas.map((a) => (
                    <Fila key={a.id ?? 'sin'} plantilla={COLUMNAS}>
                      <div role="cell" className="flex min-w-0 items-center gap-2.5"><Avatar sigla={siglas(a.nombre)} /><Nombre titulo={a.nombre} detalle={a.soporte ? 'Sin ingresos propios' : ''} /></div>
                      <Celda tono={a.ingresos === 0 ? 'suave' : undefined}>{a.ingresos === 0 ? '—' : monto(a.ingresos)}</Celda>
                      <Celda tono={a.costos_directos === 0 ? 'suave' : undefined}>{a.costos_directos === 0 ? '—' : monto(a.costos_directos)}</Celda>
                      <Celda>{monto(a.personal)}</Celda>
                      <Celda>{monto(a.gastos)}</Celda>
                      <Celda fuerte tono={a.utilidad < 0 ? 'error' : undefined}>{monto(a.utilidad)}</Celda>
                      <Celda>{a.margen === null ? <Insignia tono="neutro">Área de soporte</Insignia> : porcentaje(a.margen)}</Celda>
                      <Celda tono={a.vs === null ? 'suave' : undefined}>{a.vs === null ? '—' : <Insignia tono={tonoVariacion(a.vs)}>{variacion(a.vs)}</Insignia>}</Celda>
                    </Fila>
                  ))}
                  <Fila plantilla={COLUMNAS} total>
                    <div role="cell" className="min-w-0"><Nombre titulo={`Total ${d.empresa.nombre}`} detalle={`${d.areas.length} área${d.areas.length === 1 ? '' : 's'}`} /></div>
                    <Celda fuerte>{monto(d.total.ingresos)}</Celda>
                    <Celda fuerte>{monto(d.total.costos_directos)}</Celda>
                    <Celda fuerte>{monto(d.total.personal)}</Celda>
                    <Celda fuerte>{monto(d.total.gastos)}</Celda>
                    <Celda fuerte>{d.total.utilidad === null ? <Insignia tono="alerta" punto>Incompleto</Insignia> : monto(d.total.utilidad)}</Celda>
                    <Celda fuerte>{d.total.margen === null ? '—' : porcentaje(d.total.margen)}</Celda>
                    <Celda>{d.total.vs === null ? '—' : <Insignia tono={tonoVariacion(d.total.vs)}>{variacion(d.total.vs)}</Insignia>}</Celda>
                  </Fila>
                </div>
              </div>
            ) : (
              <ul className="flex flex-col gap-3">
                {d.areas.map((a) => (
                  <li key={a.id ?? 'sin'} className="flex flex-col gap-2">
                    <div className="flex items-center text-[13px] leading-5">
                      <span className="mr-auto font-medium text-slate-800">{a.nombre}</span>
                      <span className={cn('font-semibold tabular-nums', a.utilidad < 0 ? 'text-error' : 'text-marino-950')}>S/ {monto(a.utilidad)}</span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                      <div className={cn('h-2 rounded-full', a.utilidad < 0 ? 'bg-error' : 'bg-azul-600')} style={{ width: `${(Math.abs(a.utilidad) / maxArea) * 100}%` }} />
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Tarjeta>

          <div className="flex flex-wrap items-stretch gap-6">
            <Tarjeta
              titulo="Utilidad mensual"
              subtitulo="Últimos 6 meses · miles de soles"
              className="min-w-0 flex-1 md:min-w-[420px]"
              derecha={
                <div className="flex items-center gap-4 text-xs leading-4 font-medium text-slate-600">
                  <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-600" />Mes elegido</span>
                  <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-300" />Comparación</span>
                  <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-100" />Otros meses</span>
                </div>
              }
            >
              <div role="img" aria-label="Utilidad de los últimos seis meses, en miles de soles" className="mt-auto flex items-end justify-between px-2">
                {d.serie.map((m) => (
                  <div key={m.periodo} className="flex flex-col items-center gap-2">
                    <span className={cn('text-[11px] leading-4 font-semibold', m.rol !== 'otro' ? 'text-marino-950' : 'text-slate-400')}>{miles(m.utilidad)}</span>
                    <div className={cn('w-12 rounded-t-[8px] rounded-b-[3px]', (m.utilidad ?? 0) < 0 ? 'bg-error' : m.rol === 'elegido' ? 'bg-azul-600' : m.rol === 'comparacion' ? 'bg-azul-300' : 'bg-azul-100')} style={{ height: Math.max(4, Math.round((Math.abs(m.utilidad ?? 0) / maxMes) * ALTO_BARRA)) }} />
                    <span className="text-xs leading-4 font-medium text-slate-600">{mesCorto(m.periodo)}</span>
                  </div>
                ))}
              </div>
            </Tarjeta>

            <Tarjeta titulo="Composición del costo" subtitulo={`Total ${soles(c.total)}`} className="w-full gap-5 md:w-[400px]">
              <div className="flex gap-1" role="img" aria-label="Composición del costo: costos directos, personal y gastos">
                {c.total > 0 && <>
                  <div className="h-3.5 rounded-[4px] bg-marino-950" style={{ flex: `${c.costos_directos.monto} 1 0` }} />
                  <div className="h-3.5 rounded-[4px] bg-azul-600" style={{ flex: `${c.personal.monto} 1 0` }} />
                  <div className="h-3.5 rounded-[4px] bg-azul-300" style={{ flex: `${c.gastos.monto} 1 0` }} />
                </>}
              </div>
              {([['Costos directos', c.costos_directos, 'bg-marino-950'], ['Costo de personal', c.personal, 'bg-azul-600'], ['Gastos', c.gastos, 'bg-azul-300']] as const).map(([nombre, v, color]) => (
                <div key={nombre} className="flex items-center gap-2.5 py-1">
                  <span className={cn('size-2.5 rounded-[3px]', color)} />
                  <span className="mr-auto text-[13px] leading-5 text-slate-800">{nombre}</span>
                  <span className="text-[13px] leading-5 font-semibold whitespace-nowrap text-marino-950 tabular-nums">{soles(v.monto)}</span>
                  <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">{v.porcentaje === null ? '—' : porcentaje(v.porcentaje)}</span>
                </div>
              ))}
              {soporteMayor && totalCosto > 0 && (
                <div className="flex items-center gap-2.5 rounded-xl bg-azul-600/10 px-4 py-3">
                  <img src={iconoAlerta} alt="" className="size-[18px] shrink-0" />
                  <p className="text-[13px] leading-5 text-slate-800">{soporteMayor.nombre} es el área de soporte que más cuesta: {porcentaje(((soporteMayor.costos + soporteMayor.personal) / totalCosto) * 100)} de los costos.</p>
                </div>
              )}
            </Tarjeta>
          </div>
        </>
      )}
    </div>
  )
}

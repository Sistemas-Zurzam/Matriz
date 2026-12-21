import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Spinner } from '@/components/Cargando'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { Avatar, Celda, Cabecera, Fila, Filtro, Insignia, Nombre, Tarjeta } from '@/components/rentabilidad'
import { descargarCsv, etiquetaPeriodo, miles, monto, porcentaje, siglas, soles, tonoVariacion, useCarga, variacion, type RentabilidadGrupoDatos } from '@/lib/rentabilidad'
import { cn } from '@/lib/utils'
import iconoDescargar from '@/assets/icons/descargar.svg'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoArea from '@/assets/icons/area.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'
import iconoSube from '@/assets/icons/sube.svg'
import iconoFlecha from '@/assets/icons/flecha-diagonal.svg'
import iconoChevronDerecha from '@/assets/icons/chevron-derecha.svg'
import anillo1 from '@/assets/decor-anillo-1.svg'
import anillo2 from '@/assets/decor-anillo-2.svg'

const COLUMNAS = 'minmax(0,1fr) 96px 96px 88px 96px 64px 80px 80px 36px'
/** Alto en px de la barra más alta del gráfico (la de mayor ingreso). */
const ALTO_GRAFICO = 201
/** Un margen de 30 % llena la pista de la barra. */
const TOPE_MARGEN = 30

function Resumen({ titulo, valor, vs }: { titulo: string; valor: number | null; vs: number | null }) {
  return (
    <div className="flex min-w-0 flex-col gap-1.5 rounded-2xl border border-white/[0.14] md:w-[200px] md:shrink-0 bg-white/[0.07] p-3.5 md:p-[18px]">
      <div className="text-xs leading-4 font-medium text-azul-200">{titulo}</div>
      <div className="text-[18px] leading-8 font-semibold tracking-[-0.01em] text-white tabular-nums md:text-[22px] md:leading-10">{soles(valor)}</div>
      <div className="flex items-center gap-1">
        {vs !== null && <img src={iconoSube} alt="" className={cn('size-3.5', vs < 0 && 'rotate-180')} />}
        <span className="text-[11px] leading-4 font-medium text-azul-300">{vs === null ? 'Sin mes anterior' : `${variacion(vs)} vs. mes anterior`}</span>
      </div>
    </div>
  )
}

function colorMargen(m: number | null, mayor: number) {
  if (m === null) return 'bg-slate-200'
  if (m < 0) return 'bg-error'
  if (m === mayor) return 'bg-exito'
  return m >= 15 ? 'bg-azul-600' : 'bg-azul-400'
}

const Variacion = ({ v }: { v: number | null }) => (v === null ? '—' : <Insignia tono={tonoVariacion(v)}>{variacion(v)}</Insignia>)

/** Inicio de Gerencia: rentabilidad de todo el grupo, con filtros por empresa, área y periodo. Sale de los resultados registrados. */
export default function RentabilidadGrupo() {
  const [empresa, setEmpresa] = useState('')
  const [area, setArea] = useState('')
  const [periodo, setPeriodo] = useState('')
  const ruta = `/rentabilidad/grupo?${new URLSearchParams({ ...(periodo && { periodo }), ...(empresa && { empresa_id: empresa }), ...(area && { area_id: area }) })}`
  const { datos: d, error, cargando } = useCarga<RentabilidadGrupoDatos>(ruta)

  const cabecera = (
    <EncabezadoPagina eyebrow="Análisis · Inicio" titulo="Rentabilidad del grupo" subtitulo="Ingresos, costos y utilidad de todas las empresas. Montos en soles.">
      {d?.hay_datos && (
        <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => descargarCsv(`rentabilidad-grupo-${d.periodo}`, [
          ['Empresa', 'Ingresos', 'Costos', 'Personal', 'Utilidad', 'Margen %', 'Variación vs. mes %', 'Variación vs. año %', 'Estado'],
          ...d.empresas.map((e) => [e.nombre, e.ingresos, e.costos, e.personal, e.utilidad, e.margen, e.vs_mes, e.vs_anio, e.incompleto ? 'Incompleto' : e.estado]),
          ['Total grupo', d.total.ingresos, d.total.costos, d.total.personal, d.total.utilidad, d.total.margen, d.total.vs_mes, d.total.vs_anio, d.estado],
        ])}><img src={iconoDescargar} alt="" className="icono-tinta size-[18px]" />Exportar</Boton>
      )}
    </EncabezadoPagina>
  )
  if (!d) return <div className="flex flex-col gap-6">{cabecera}{error ? <Aviso>{error}</Aviso> : <Spinner />}</div>

  const o = d.opciones
  const periodoActual = d.periodo
  const periodos = [...new Set([periodoActual, ...o.periodos])].sort().reverse()
  const mayorMargen = Math.max(...d.empresas.map((e) => e.margen ?? -Infinity))
  const maxIngreso = Math.max(1, ...d.empresas.map((e) => e.ingresos))
  const porMargen = [...d.empresas].sort((a, b) => (b.margen ?? -Infinity) - (a.margen ?? -Infinity))
  const nombreMes = etiquetaPeriodo(periodoActual, true)

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
      {cabecera}
      {error && <Aviso>{error}</Aviso>}

      <div className="filtros-movil flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...o.empresas.map((e) => ({ valor: String(e.id), texto: e.nombre }))]} />
        <Filtro icono={iconoArea} etiqueta="Área" valor={area} onChange={setArea} opciones={[{ valor: '', texto: 'Todas' }, ...o.areas.map((a) => ({ valor: String(a.id), texto: a.nombre }))]} />
        <Filtro icono={iconoCalendario} etiqueta="Periodo" valor={periodoActual} onChange={setPeriodo} opciones={periodos.map((p) => ({ valor: p, texto: etiquetaPeriodo(p) }))} />
        <span className="ml-auto text-xs leading-4 text-slate-400">Estado de la información: {d.estado}</span>
      </div>

      {!d.hay_datos ? (
        <Aviso tipo="info">No hay resultados registrados para {nombreMes}{empresa || area ? ' con estos filtros' : ''}. Cargue el registro de resultados en <Link to="/r/contab-resultados" className="font-medium underline">Contabilidad</Link> o elija otro periodo.</Aviso>
      ) : (
        <>
          {d.sin_datos.length > 0 && <Aviso tipo="info">Sin resultados registrados en {nombreMes}: {d.sin_datos.join(', ')}.</Aviso>}
          {d.estado === 'Preliminar' && <Aviso tipo="info">Hay registros sin validar: las cifras del grupo son preliminares.</Aviso>}
          <section aria-label="Resumen del grupo" className="relative flex flex-wrap items-center gap-4 overflow-clip rounded-[24px] bg-marino-950 p-5 md:p-7">
            <img src={anillo1} alt="" aria-hidden className="pointer-events-none absolute -top-[150px] -right-5 size-[280px] max-w-none" />
            <img src={anillo2} alt="" aria-hidden className="pointer-events-none absolute top-[60px] -right-[100px] size-[220px] max-w-none" />
            <div className="relative flex min-w-0 flex-1 flex-col gap-2.5 md:min-w-[280px]">
              <p className="text-sm leading-5 font-medium text-azul-200">Utilidad del grupo · {nombreMes}</p>
              <p className="font-titulo text-[34px] leading-[48px] font-extrabold md:text-[46px] md:leading-[72px] tracking-[-0.02em] whitespace-nowrap text-white">{d.utilidad.valor === null ? 'Incompleto' : soles(d.utilidad.valor)}</p>
              <div className="flex flex-wrap items-center gap-2">
                {d.utilidad.vs_mes !== null && <Insignia className="bg-exito/[0.22] text-white">{variacion(d.utilidad.vs_mes)} vs. {etiquetaPeriodo(d.periodo_mes, true)}</Insignia>}
                {d.utilidad.vs_anio !== null && <Insignia className="bg-exito/[0.22] text-white">{variacion(d.utilidad.vs_anio)} vs. {etiquetaPeriodo(d.periodo_anio, true)}</Insignia>}
              </div>
              <p className="text-xs leading-4 text-azul-200">
                {d.margen !== null ? `Margen ${porcentaje(d.margen)}. ` : ''}
                {d.incompletas.length > 0 && `No incluye ${d.incompletas.join(', ')} porque ${d.incompletas.length > 1 ? 'les falta' : 'le falta'} el costo de personal (cuentas 62 del registro de resultados; la dotación de RR. HH. no se suma para no contarla dos veces). `}
                {d.eliminaciones.ingresos > 0 && `Se eliminaron ${soles(d.eliminaciones.ingresos)} de ventas entre empresas del grupo.`}
              </p>
            </div>
            <div className="relative grid w-full grid-cols-2 gap-3 md:flex md:w-auto md:flex-wrap md:gap-4">
              <Resumen titulo="Ingresos" valor={d.ingresos.valor} vs={d.ingresos.vs_mes} />
              <Resumen titulo="Costos y gastos" valor={d.costos.valor} vs={d.costos.vs_mes} />
              <Resumen titulo="Costo de personal" valor={d.total.personal === null ? null : d.personal.valor} vs={d.total.personal === null ? null : d.personal.vs_mes} />
            </div>
          </section>

          <div className="flex flex-wrap items-stretch gap-6">
            <Tarjeta
              titulo="Ingresos vs. costos por empresa"
              subtitulo={`Miles de soles · ${nombreMes}`}
              className="min-w-0 flex-1 md:min-w-[420px]"
              derecha={
                <div className="flex items-center gap-4 text-xs leading-4 font-medium text-slate-600">
                  <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-600" />Ingresos</span>
                  <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-200" />Costos + personal</span>
                </div>
              }
            >
              <div role="img" aria-label="Ingresos y costos más personal por empresa, en miles de soles" className="mt-auto flex items-end justify-between gap-3 overflow-x-auto px-2 pb-1">
                {d.empresas.map((e) => (
                  <div key={e.id} className="flex shrink-0 flex-col items-center gap-2">
                    <span className="text-[11px] leading-4 font-semibold text-slate-600">{miles(e.ingresos)}</span>
                    <div className="flex items-end gap-1.5">
                      <div className="w-7 rounded-t-[8px] rounded-b-[3px] bg-azul-600" style={{ height: Math.max(10, Math.round((e.ingresos / maxIngreso) * ALTO_GRAFICO)) }} />
                      <div className="w-7 rounded-t-[8px] rounded-b-[3px] bg-azul-200" style={{ height: Math.max(10, Math.round(((e.costos + e.personal) / maxIngreso) * ALTO_GRAFICO)) }} />
                    </div>
                    <span className="max-w-24 truncate text-xs leading-4 font-medium text-slate-600" title={e.nombre}>{e.nombre}</span>
                  </div>
                ))}
              </div>
            </Tarjeta>

            <Tarjeta titulo="Margen por empresa" subtitulo="Utilidad ÷ ingresos" className="w-full gap-[18px] md:w-[380px]">
              {porMargen.map((e) => (
                <div key={e.id} className="flex flex-col gap-2">
                  <div className="flex items-center text-[13px] leading-5">
                    <span className="mr-auto font-medium text-slate-800">{e.nombre}</span>
                    {e.margen === null
                      ? <Insignia tono="alerta" punto>{e.incompleto ? 'Incompleto' : 'Sin ingresos'}</Insignia>
                      : <span className={cn('font-semibold', e.margen < 0 ? 'text-error' : 'text-marino-950')}>{porcentaje(e.margen)}</span>}
                  </div>
                  <div className="flex h-2 overflow-hidden rounded-full bg-slate-100" role="img" aria-label={`Margen de ${e.nombre}`}>
                    <div className={cn('h-2 rounded-full', colorMargen(e.margen, mayorMargen))} style={{ width: e.margen === null ? 6 : `${Math.min(100, (Math.abs(e.margen) / TOPE_MARGEN) * 100)}%` }} />
                  </div>
                </div>
              ))}
            </Tarjeta>
          </div>

          <Tarjeta
            titulo="Detalle por empresa"
            subtitulo="Abre una empresa para ver sus áreas"
            derecha={d.empresas[0] && <Link to={`/rentabilidad/${d.empresas[0].id}`} className="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2.5 text-sm leading-5 font-semibold text-marino-950 transition hover:border-slate-400 hover:bg-slate-50"><img src={iconoFlecha} alt="" className="icono-tinta size-[18px]" />Ver rentabilidad por área</Link>}
          >
            <div role="table" data-modo="tarjetas" aria-label="Detalle por empresa" className="overflow-x-auto">
              <div className="md:min-w-[860px]">
                <Cabecera plantilla={COLUMNAS} columnas={['Empresa', 'Ingresos', 'Costos', 'Personal', 'Utilidad', 'Margen', 'vs. mes', 'vs. año', '']} />
                {d.empresas.map((e) => (
                  <Fila key={e.id} plantilla={COLUMNAS}>
                    <div role="cell" className="flex min-w-0 items-center gap-2.5">
                      <Avatar sigla={siglas(e.nombre)} tono={e.incompleto ? 'alerta' : undefined} />
                      <Nombre titulo={e.nombre} detalle={e.detalle ?? ''} />
                    </div>
                    <Celda>{monto(e.ingresos)}</Celda>
                    <Celda>{monto(e.costos)}</Celda>
                    <Celda tono={e.incompleto ? 'alerta' : undefined}>{e.incompleto ? 'Falta' : monto(e.personal)}</Celda>
                    <Celda fuerte tono={e.utilidad !== null && e.utilidad < 0 ? 'error' : undefined}>{e.utilidad === null ? <Insignia tono="alerta" punto>Incompleto</Insignia> : monto(e.utilidad)}</Celda>
                    <Celda tono={e.margen === null ? 'suave' : e.margen < 0 ? 'error' : undefined}>{e.margen === null ? '—' : porcentaje(e.margen)}</Celda>
                    <Celda tono={e.vs_mes === null ? 'suave' : undefined}><Variacion v={e.vs_mes} /></Celda>
                    <Celda tono={e.vs_anio === null ? 'suave' : undefined}><Variacion v={e.vs_anio} /></Celda>
                    <Celda>
                      <Link to={`/rentabilidad/${e.id}`} aria-label={`Ver áreas de ${e.nombre}`} className="rounded-full border border-slate-200 bg-white p-[9px] transition hover:border-slate-400"><img src={iconoChevronDerecha} alt="" className="size-4" /></Link>
                    </Celda>
                  </Fila>
                ))}
                <Fila plantilla={COLUMNAS} total>
                  <div role="cell" className="min-w-0"><Nombre titulo="Total grupo" detalle={`${d.empresas.length} empresa${d.empresas.length === 1 ? '' : 's'}`} /></div>
                  <Celda fuerte>{monto(d.total.ingresos)}</Celda>
                  <Celda fuerte>{monto(d.total.costos)}</Celda>
                  <Celda fuerte>{d.total.personal === null ? <Insignia tono="alerta" punto>Falta</Insignia> : monto(d.total.personal)}</Celda>
                  <Celda fuerte>{d.total.utilidad === null ? <Insignia tono="alerta" punto>Incompleto</Insignia> : monto(d.total.utilidad)}</Celda>
                  <Celda fuerte>{d.total.margen === null ? '—' : porcentaje(d.total.margen)}</Celda>
                  <Celda><Variacion v={d.total.vs_mes} /></Celda>
                  <Celda><Variacion v={d.total.vs_anio} /></Celda>
                  <Celda>{''}</Celda>
                </Fila>
              </div>
            </div>
          </Tarjeta>
        </>
      )}
    </div>
  )
}

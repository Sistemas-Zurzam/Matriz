import { useState } from 'react'
import { Link, Navigate, useParams } from 'react-router-dom'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { Avatar, Celda, Cabecera, Fila, Filtro, Insignia, Nombre, Tarjeta } from '@/components/rentabilidad'
import { DETALLES, EMPRESAS, miles, monto, porcentaje, soles, tonoVariacion, variacion, type Tono } from '@/lib/rentabilidadMuestra'
import { cn } from '@/lib/utils'
import iconoDescargar from '@/assets/icons/descargar.svg'
import iconoPdf from '@/assets/icons/pdf.svg'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoArea from '@/assets/icons/area.svg'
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

function Kpi({ icono, titulo, valor, vs, tono }: { icono: string; titulo: string; valor: number; vs: number; tono: Tono }) {
  return (
    <div className="flex min-w-[200px] flex-1 flex-col gap-3 rounded-[20px] border border-slate-100 bg-white p-5">
      <div className="flex items-center gap-2.5">
        <span className="grid size-[34px] place-items-center rounded-[10px] bg-azul-50"><img src={icono} alt="" className="size-[18px]" /></span>
        <span className="text-sm leading-5 font-medium text-slate-600">{titulo}</span>
      </div>
      <div className="text-[28px] leading-10 font-semibold tracking-[-0.01em] whitespace-nowrap text-marino-950 tabular-nums">{soles(valor)}</div>
      <div className="flex items-center gap-2">
        <Insignia tono={tono}>{variacion(vs)}</Insignia>
        <small className="text-xs leading-4 text-slate-400">vs. oct. 2026</small>
      </div>
    </div>
  )
}

/** Pantalla "02 · Rentabilidad por empresa y área" del diseño. Datos de muestra. */
export default function RentabilidadEmpresa() {
  const { empresa = '' } = useParams()
  const [periodo, setPeriodo] = useState<'mes' | 'trimestre' | 'anio'>('mes')
  const [vista, setVista] = useState<'tabla' | 'grafico'>('tabla')
  const d = DETALLES[empresa]
  if (!d) {
    const existe = EMPRESAS.some((e) => e.slug === empresa)
    return existe ? <SinMuestra nombre={EMPRESAS.find((e) => e.slug === empresa)!.nombre} /> : <Navigate to="/rentabilidad" replace />
  }
  const maxMes = Math.max(...d.utilidadMensual.map((m) => m.valor))
  const maxArea = Math.max(...d.areas.map((a) => Math.abs(a.utilidad)))
  const { composicion: c } = d
  const pct = (v: number) => porcentaje((v / c.total) * 100)

  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Análisis · Rentabilidad" titulo={d.nombre} subtitulo="Rentabilidad por área. Ingresos, costos directos, personal y gastos en soles.">
        <Boton variante="borde" className="inline-flex items-center gap-2"><img src={iconoDescargar} alt="" className="icono-tinta size-[18px]" />Excel</Boton>
        <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => window.print()}><img src={iconoPdf} alt="" className="icono-tinta size-[18px]" />PDF</Boton>
      </EncabezadoPagina>

      <Aviso tipo="info">Datos de muestra del diseño. Todavía no se calculan con lo registrado en el sistema. <Link to="/rentabilidad" className="font-medium underline">Volver al grupo</Link></Aviso>

      <div className="flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={d.nombre} />
        <Filtro icono={iconoArea} etiqueta="Área" valor="Todas" />
        <Filtro icono={iconoCalendario} etiqueta="Periodo" valor="Noviembre 2026" />
        <Filtro icono={iconoComparar} etiqueta="Comparar con" valor="Octubre 2026" />
        <span className="ml-auto"><Pestanas etiqueta="Periodo" valor={periodo} onChange={setPeriodo} opciones={[['mes', 'Mes'], ['trimestre', 'Trimestre'], ['anio', 'Año']]} /></span>
      </div>

      <section aria-label="Indicadores" className="flex flex-wrap gap-4">
        <Kpi icono={iconoCobros} titulo="Ingresos" valor={d.kpis.ingresos.monto} vs={d.kpis.ingresos.vs} tono={d.kpis.ingresos.tono} />
        <Kpi icono={iconoCostos} titulo="Costos directos" valor={d.kpis.costos.monto} vs={d.kpis.costos.vs} tono={d.kpis.costos.tono} />
        <Kpi icono={iconoPersonal} titulo="Costo de personal" valor={d.kpis.personal.monto} vs={d.kpis.personal.vs} tono={d.kpis.personal.tono} />
        <Kpi icono={iconoUtilidad} titulo={`Utilidad · margen ${porcentaje(d.kpis.utilidad.margen)}`} valor={d.kpis.utilidad.monto} vs={d.kpis.utilidad.vs} tono={d.kpis.utilidad.tono} />
      </section>

      <Tarjeta
        titulo="Rentabilidad por área"
        subtitulo={`Noviembre 2026 comparado con ${d.comparar}`}
        derecha={<Pestanas etiqueta="Vista" valor={vista} onChange={setVista} opciones={[['tabla', 'Tabla'], ['grafico', 'Gráfico']]} />}
      >
        {vista === 'tabla' ? (
          <div role="table" aria-label="Rentabilidad por área" className="overflow-x-auto">
            <div className="min-w-[860px]">
              <Cabecera plantilla={COLUMNAS} columnas={['Área', 'Ingresos', 'Costos directos', 'Personal', 'Gastos', 'Utilidad', 'Margen', 'vs. oct.']} />
              {d.areas.map((a) => (
                <Fila key={a.sigla} plantilla={COLUMNAS}>
                  <div role="cell" className="flex min-w-0 items-center gap-2.5"><Avatar sigla={a.sigla} /><Nombre titulo={a.nombre} detalle={a.detalle} /></div>
                  <Celda tono={a.ingresos === null ? 'suave' : undefined}>{a.ingresos === null ? '—' : monto(a.ingresos)}</Celda>
                  <Celda tono={a.costos === null ? 'suave' : undefined}>{a.costos === null ? '—' : monto(a.costos)}</Celda>
                  <Celda>{monto(a.personal)}</Celda>
                  <Celda>{monto(a.gastos)}</Celda>
                  <Celda fuerte tono={a.utilidad < 0 ? 'error' : undefined}>{monto(a.utilidad)}</Celda>
                  <Celda>{a.margen === null ? <Insignia tono="neutro">Área de soporte</Insignia> : porcentaje(a.margen)}</Celda>
                  <Celda><Insignia tono={tonoVariacion(a.vsMes)}>{variacion(a.vsMes)}</Insignia></Celda>
                </Fila>
              ))}
              <Fila plantilla={COLUMNAS} total>
                <div role="cell" className="min-w-0"><Nombre titulo={`Total ${d.nombre}`} detalle={`${d.areas.length} áreas`} /></div>
                <Celda fuerte>{monto(d.total.ingresos)}</Celda>
                <Celda fuerte>{monto(d.total.costos)}</Celda>
                <Celda fuerte>{monto(d.total.personal)}</Celda>
                <Celda fuerte>{monto(d.total.gastos)}</Celda>
                <Celda fuerte>{monto(d.total.utilidad)}</Celda>
                <Celda fuerte>{porcentaje(d.total.margen)}</Celda>
                <Celda><Insignia tono="exito">{variacion(d.total.vsMes)}</Insignia></Celda>
              </Fila>
            </div>
          </div>
        ) : (
          <ul className="flex flex-col gap-3">
            {d.areas.map((a) => (
              <li key={a.sigla} className="flex flex-col gap-2">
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
          className="min-w-[420px] flex-1"
          derecha={
            <div className="flex items-center gap-4 text-xs leading-4 font-medium text-slate-600">
              <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-600" />Mes elegido</span>
              <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-300" />Comparación</span>
              <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-100" />Otros meses</span>
            </div>
          }
        >
          <div role="img" aria-label="Utilidad de los últimos seis meses, en miles de soles" className="mt-auto flex items-end justify-between px-2">
            {d.utilidadMensual.map((m) => (
              <div key={m.mes} className="flex flex-col items-center gap-2">
                <span className={cn('text-[11px] leading-4 font-semibold', m.elegido || m.comparacion ? 'text-marino-950' : 'text-slate-400')}>{miles(m.valor)}</span>
                <div className={cn('w-12 rounded-t-[8px] rounded-b-[3px]', m.elegido ? 'bg-azul-600' : m.comparacion ? 'bg-azul-300' : 'bg-azul-100')} style={{ height: Math.round((m.valor / maxMes) * ALTO_BARRA) }} />
                <span className="text-xs leading-4 font-medium text-slate-600">{m.mes}</span>
              </div>
            ))}
          </div>
        </Tarjeta>

        <Tarjeta titulo="Composición del costo" subtitulo={`Total ${soles(c.total)}`} className="w-[400px] gap-5">
          <div className="flex gap-1" role="img" aria-label="Composición del costo: costos directos, personal y gastos">
            <div className="h-3.5 rounded-[4px] bg-marino-950" style={{ flex: `${c.costos} 1 0` }} />
            <div className="h-3.5 rounded-[4px] bg-azul-600" style={{ flex: `${c.personal} 1 0` }} />
            <div className="h-3.5 rounded-[4px] bg-azul-300" style={{ flex: `${c.gastos} 1 0` }} />
          </div>
          {[['Costos directos', c.costos, 'bg-marino-950'], ['Costo de personal', c.personal, 'bg-azul-600'], ['Gastos', c.gastos, 'bg-azul-300']].map(([nombre, v, color]) => (
            <div key={nombre as string} className="flex items-center gap-2.5 py-1">
              <span className={cn('size-2.5 rounded-[3px]', color as string)} />
              <span className="mr-auto text-[13px] leading-5 text-slate-800">{nombre as string}</span>
              <span className="text-[13px] leading-5 font-semibold whitespace-nowrap text-marino-950 tabular-nums">{soles(v as number)}</span>
              <span className="text-xs leading-4 font-medium text-slate-400 tabular-nums">{pct(v as number)}</span>
            </div>
          ))}
          <div className="flex items-center gap-2.5 rounded-xl bg-azul-600/10 px-4 py-3">
            <img src={iconoAlerta} alt="" className="size-[18px] shrink-0" />
            <p className="text-[13px] leading-5 text-slate-800">{d.aviso}</p>
          </div>
        </Tarjeta>
      </div>
    </div>
  )
}

function SinMuestra({ nombre }: { nombre: string }) {
  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Análisis · Rentabilidad" titulo={nombre} />
      <Aviso tipo="info">El diseño solo trae datos de muestra de LIVEX AGENCY. <Link to="/rentabilidad" className="font-medium underline">Volver al grupo</Link></Aviso>
    </div>
  )
}

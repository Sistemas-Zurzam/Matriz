import { Link } from 'react-router-dom'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { Avatar, Celda, Cabecera, Fila, Filtro, Insignia, Nombre, Tarjeta } from '@/components/rentabilidad'
import { DETALLES, EMPRESAS, GRAFICO_EMPRESAS, GRUPO, miles, monto, porcentaje, soles, tonoVariacion, variacion } from '@/lib/rentabilidadMuestra'
import { cn } from '@/lib/utils'
import iconoCampana from '@/assets/icons/campana.svg'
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
const MAX_INGRESO = Math.max(...EMPRESAS.map((e) => e.ingresos))
/** Un margen de 30 % llena la pista de la barra. */
const TOPE_MARGEN = 30

function Resumen({ titulo, monto: valor, vs }: { titulo: string; monto: number; vs: number }) {
  return (
    <div className="flex w-[200px] shrink-0 flex-col gap-1.5 rounded-2xl border border-white/[0.14] bg-white/[0.07] p-[18px]">
      <div className="text-xs leading-4 font-medium text-azul-200">{titulo}</div>
      <div className="text-[22px] leading-10 font-semibold tracking-[-0.01em] text-white tabular-nums">{soles(valor)}</div>
      <div className="flex items-center gap-1">
        <img src={iconoSube} alt="" className="size-3.5" />
        <span className="text-[11px] leading-4 font-medium text-azul-300">{variacion(vs)} vs. oct.</span>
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

/** Pantalla "01 · Inicio" del diseño: rentabilidad de todo el grupo. Datos de muestra. */
export default function RentabilidadGrupo() {
  const mayorMargen = Math.max(...EMPRESAS.map((e) => e.margen ?? -Infinity))
  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Análisis · Inicio" titulo="Rentabilidad del grupo" subtitulo="Ingresos, costos y utilidad de todas las empresas. Montos en soles.">
        <button type="button" aria-label="Notificaciones" className="rounded-full border border-slate-200 bg-white p-[9px] transition hover:border-slate-400"><img src={iconoCampana} alt="" className="icono-tinta size-4" /></button>
        <Boton variante="borde" className="inline-flex items-center gap-2"><img src={iconoDescargar} alt="" className="icono-tinta size-[18px]" />Exportar</Boton>
      </EncabezadoPagina>

      <Aviso tipo="info">Datos de muestra del diseño. Todavía no se calculan con lo registrado en el sistema.</Aviso>

      <div className="flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor="Todas" />
        <Filtro icono={iconoArea} etiqueta="Área" valor="Todas" />
        <Filtro icono={iconoCalendario} etiqueta="Periodo" valor="Noviembre 2026" />
        <span className="ml-auto text-xs leading-4 text-slate-400">Cifras de muestra · sin conexión a CRM LIVEX, Zazu ni ERP</span>
      </div>

      <section aria-label="Resumen del grupo" className="relative flex flex-wrap items-center gap-4 overflow-hidden rounded-[24px] bg-marino-950 p-7">
        <img src={anillo1} alt="" aria-hidden className="pointer-events-none absolute -top-[150px] -right-5 size-[280px] max-w-none" />
        <img src={anillo2} alt="" aria-hidden className="pointer-events-none absolute top-[60px] -right-[100px] size-[220px] max-w-none" />
        <div className="relative flex min-w-[280px] flex-1 flex-col gap-2.5">
          <p className="text-sm leading-5 font-medium text-azul-200">Utilidad del grupo · {GRUPO.periodo}</p>
          <p className="font-titulo text-[46px] leading-[72px] font-extrabold tracking-[-0.02em] whitespace-nowrap text-white">{soles(GRUPO.utilidad)}</p>
          <div className="flex flex-wrap items-center gap-2">
            <Insignia className="bg-exito/[0.22] text-white">{variacion(GRUPO.vsMes)} vs. oct. 2026</Insignia>
            <Insignia className="bg-exito/[0.22] text-white">{variacion(GRUPO.vsAnio)} vs. nov. 2025</Insignia>
          </div>
          <p className="text-xs leading-4 text-azul-200">Margen {porcentaje(GRUPO.margen)}. {GRUPO.nota}</p>
        </div>
        <div className="relative flex flex-wrap gap-4">
          <Resumen titulo="Ingresos" monto={GRUPO.ingresos.monto} vs={GRUPO.ingresos.vs} />
          <Resumen titulo="Costos y gastos" monto={GRUPO.costos.monto} vs={GRUPO.costos.vs} />
          <Resumen titulo="Costo de personal" monto={GRUPO.personal.monto} vs={GRUPO.personal.vs} />
        </div>
      </section>

      <div className="flex flex-wrap items-stretch gap-6">
        <Tarjeta
          titulo="Ingresos vs. costos por empresa"
          subtitulo={`Miles de soles · ${GRUPO.periodo}`}
          className="min-w-[420px] flex-1"
          derecha={
            <div className="flex items-center gap-4 text-xs leading-4 font-medium text-slate-600">
              <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-600" />Ingresos</span>
              <span className="flex items-center gap-1.5"><span className="size-2.5 rounded-[3px] bg-azul-200" />Costos + personal</span>
            </div>
          }
        >
          <div role="img" aria-label="Ingresos y costos más personal por empresa, en miles de soles" className="mt-auto flex items-end justify-between px-2">
            {GRAFICO_EMPRESAS.map((g) => (
              <div key={g.nombre} className="flex flex-col items-center gap-2">
                <span className="text-[11px] leading-4 font-semibold text-slate-600">{miles(g.ingresos)}</span>
                <div className="flex items-end gap-1.5">
                  <div className="w-7 rounded-t-[8px] rounded-b-[3px] bg-azul-600" style={{ height: Math.max(10, Math.round((g.ingresos / MAX_INGRESO) * ALTO_GRAFICO)) }} />
                  <div className="w-7 rounded-t-[8px] rounded-b-[3px] bg-azul-200" style={{ height: Math.max(10, Math.round((g.costos / MAX_INGRESO) * ALTO_GRAFICO)) }} />
                </div>
                <span className="text-xs leading-4 font-medium text-slate-600">{g.nombre}</span>
              </div>
            ))}
          </div>
        </Tarjeta>

        <Tarjeta titulo="Margen por empresa" subtitulo="Utilidad ÷ ingresos" className="w-[380px] gap-[18px]">
          {[...EMPRESAS].sort((a, b) => (b.margen ?? -Infinity) - (a.margen ?? -Infinity)).map((e) => (
            <div key={e.slug} className="flex flex-col gap-2">
              <div className="flex items-center text-[13px] leading-5">
                <span className="mr-auto font-medium text-slate-800">{e.nombre}</span>
                {e.margen === null
                  ? <Insignia tono="alerta" punto>Incompleto</Insignia>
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
        derecha={<Link to="/rentabilidad/livex-agency" className="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2.5 text-sm leading-5 font-semibold text-marino-950 transition hover:border-slate-400 hover:bg-slate-50"><img src={iconoFlecha} alt="" className="icono-tinta size-[18px]" />Ver rentabilidad por área</Link>}
      >
        <div role="table" aria-label="Detalle por empresa" className="overflow-x-auto">
          <div className="min-w-[860px]">
            <Cabecera plantilla={COLUMNAS} columnas={['Empresa', 'Ingresos', 'Costos', 'Personal', 'Utilidad', 'Margen', 'vs. mes', 'vs. año', '']} />
            {EMPRESAS.map((e) => (
              <Fila key={e.slug} plantilla={COLUMNAS}>
                <div role="cell" className="flex min-w-0 items-center gap-2.5">
                  <Avatar sigla={e.sigla} tono={e.personal === null ? 'alerta' : undefined} />
                  <Nombre titulo={e.nombre} detalle={e.detalle} />
                </div>
                <Celda>{monto(e.ingresos)}</Celda>
                <Celda>{monto(e.costos)}</Celda>
                <Celda tono={e.personal === null ? 'alerta' : undefined}>{e.personal === null ? 'Falta' : monto(e.personal)}</Celda>
                <Celda fuerte tono={e.utilidad !== null && e.utilidad < 0 ? 'error' : undefined}>{e.utilidad === null ? <Insignia tono="alerta" punto>Incompleto</Insignia> : monto(e.utilidad)}</Celda>
                <Celda tono={e.margen === null ? 'suave' : e.margen < 0 ? 'error' : undefined}>{e.margen === null ? '—' : porcentaje(e.margen)}</Celda>
                <Celda tono={e.vsMes === null ? 'suave' : undefined}>{e.vsMes === null ? '—' : <Insignia tono={tonoVariacion(e.vsMes)}>{variacion(e.vsMes)}</Insignia>}</Celda>
                <Celda tono={e.vsAnio === null ? 'suave' : undefined}>{e.vsAnio === null ? '—' : <Insignia tono={tonoVariacion(e.vsAnio)}>{variacion(e.vsAnio)}</Insignia>}</Celda>
                <Celda>
                  {DETALLES[e.slug]
                    ? <Link to={`/rentabilidad/${e.slug}`} aria-label={`Ver áreas de ${e.nombre}`} className="rounded-full border border-slate-200 bg-white p-[9px] transition hover:border-slate-400"><img src={iconoChevronDerecha} alt="" className="size-4" /></Link>
                    : <span title="Sin datos de muestra para esta empresa" className="rounded-full border border-slate-200 bg-white p-[9px] opacity-50"><img src={iconoChevronDerecha} alt="" className="size-4" /></span>}
                </Celda>
              </Fila>
            ))}
            <Fila plantilla={COLUMNAS} total>
              <div role="cell" className="min-w-0">
                <Nombre titulo="Total grupo" detalle={`${EMPRESAS.length} empresas`} />
              </div>
              <Celda fuerte>{monto(GRUPO.total.ingresos)}</Celda>
              <Celda fuerte>{monto(GRUPO.total.costos)}</Celda>
              <Celda fuerte>{monto(GRUPO.total.personal)}</Celda>
              <Celda fuerte>{monto(GRUPO.total.utilidad)}</Celda>
              <Celda fuerte>{porcentaje(GRUPO.total.margen)}</Celda>
              <Celda><Insignia tono="exito">{variacion(GRUPO.total.vsMes)}</Insignia></Celda>
              <Celda><Insignia tono="exito">{variacion(GRUPO.total.vsAnio)}</Insignia></Celda>
              <Celda>{''}</Celda>
            </Fila>
          </div>
        </div>
      </Tarjeta>
    </div>
  )
}

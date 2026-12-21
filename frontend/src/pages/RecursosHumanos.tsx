import { Clock, FileClock, MapPinOff, Percent, ShieldCheck, TrendingUp, TriangleAlert, UserMinus, UserRound, Users, Wallet } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Filtro, Insignia, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { Aviso, EncabezadoPagina, Pestanas } from '@/components/ui'
import { RegistrosTabla } from '@/pages/Registros'
import { api } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoCalendario from '@/assets/icons/calendario.svg'

interface Grupo { grupo: string; personas: number; costo: number; incompletas: number }
interface Obligacion { id: number; empresa: string; categoria: string; caso: string; prioridad: string | null; monto: number | null; vence: string | null; dias: number | null }
interface Datos {
  anio: number; mes: string | null; ultimo_periodo: string | null; estado: 'Validado' | 'Preliminar'
  totales: { costo: number; incompletas: number; personas: number; planilla: number; terceros: number; por_verificar: number }
  por_empresa: Grupo[]; por_departamento: Grupo[]; por_modalidad: Grupo[]
  mensual: { periodo: string; costo: number; incompletas: number }[]
  obligaciones: { pendientes: number; criticas: number; lista: Obligacion[] } | null
  contratos: Record<'vencidos' | 'hasta_30' | 'hasta_60' | 'hasta_90', { casos: number; personas: number }> & { sin_fecha: number } | null
  cumplimiento: { vencidas: number; atendidas: number; porcentaje: number | null; por_categoria: { categoria: string; vencidas: number; atendidas: number; porcentaje: number | null }[] } | null
  beneficios: { pendientes: { categoria: string; casos: number; confirmado: number; estimado: number; por_determinar: number }[]; provision_registrada: number | null; filas_sin_provision: number } | null
  indicadores: { ultimo_periodo: string | null; ausentismo: number | null; rotacion: number | null; por_empresa: { empresa: string; ausentismo: number | null; rotacion: number | null }[]; mensual: { periodo: string; ausentismo: number | null; rotacion: number | null; empresas: number }[] } | null
  cuadre: { periodo: string | null; con_diferencia: number; por_empresa: { empresa: string; rrhh: number | null; contabilidad: number | null; diferencia: number | null; estado: string }[] }
  productividad: { periodo: string | null; ingresos_por_trabajador: number | null; empresas_con_dato?: number; por_empresa: { empresa: string; personas: number; ingresos: number | null; ingresos_por_trabajador: number | null }[] } | null
}

type Pestana = 'resumen' | 'dotacion' | 'obligaciones' | 'alertas' | 'indicadores' | 'expedientes'
const PESTANAS: { clave: Pestana; texto: string; recurso: string }[] = [
  { clave: 'resumen', texto: 'Resumen de costos', recurso: 'dotacion' },
  { clave: 'dotacion', texto: 'Dotación y costo mensual', recurso: 'dotacion' },
  { clave: 'obligaciones', texto: 'Obligaciones y contingencias', recurso: 'rh-obligaciones' },
  { clave: 'alertas', texto: 'Alertas y cumplimiento', recurso: 'rh-obligaciones' },
  { clave: 'indicadores', texto: 'Ausentismo y rotación', recurso: 'rh-indicadores' },
  { clave: 'expedientes', texto: 'Expedientes y asistencia', recurso: 'dotacion' },
]
const MESES = ['Todo el año', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
const soles = (n: number) => `S/ ${importe(n)}`
const pct = (n: number | null) => (n === null ? 'Sin datos' : `${n.toFixed(1)}%`)
const fecha = (f: string) => f.split('-').reverse().join('/')
const mesCorto = (p: string) => MESES[Number(p.slice(5))].slice(0, 3)

function TablaGrupo({ titulo, filas }: { titulo: string; filas: Grupo[] }) {
  return (
    <Tarjeta titulo={titulo}>
      <div className="overflow-x-auto">
        <table className="w-full text-[13px]">
          <thead className="text-left uppercase">
            <tr><th className="px-4 py-2.5">Grupo</th><th className="px-3 py-2.5 text-right">Personas</th><th className="px-3 py-2.5 text-right">Costo total</th><th className="px-4 py-2.5 text-right">Filas incompletas</th></tr>
          </thead>
          <tbody>
            {filas.map((f) => (
              <tr key={f.grupo} className="border-b border-slate-100">
                <td className="px-4 py-2.5 font-semibold text-marino-950">{f.grupo}</td>
                <td className="px-3 py-2.5 text-right tabular-nums">{f.personas}</td>
                <td className="px-3 py-2.5 text-right font-semibold tabular-nums text-marino-950">{importe(f.costo)}</td>
                <td className={cn('px-4 py-2.5 text-right tabular-nums', f.incompletas > 0 && 'font-semibold text-error')}>{f.incompletas || '—'}</td>
              </tr>
            ))}
            {filas.length === 0 && <tr><td colSpan={4} className="px-4 py-6 text-center text-slate-400">Sin datos.</td></tr>}
          </tbody>
        </table>
      </div>
    </Tarjeta>
  )
}

function alertaDe(dias: number | null) {
  if (dias === null) return <Insignia tono="neutro" punto>Sin fecha</Insignia>
  if (dias < 0) return <Insignia tono="error" punto>Vencida hace {-dias} {-dias === 1 ? 'día' : 'días'}</Insignia>
  if (dias <= 7) return <Insignia tono="alerta" punto>{dias === 0 ? 'Vence hoy' : `Vence en ${dias} ${dias === 1 ? 'día' : 'días'}`}</Insignia>
  return <Insignia tono="neutro" punto>Vence en {dias} días</Insignia>
}

/** Recursos Humanos: costo laboral y obligaciones laborales por empresa, solo con datos agregados. */
export default function RecursosHumanos() {
  const { user } = useAuth()
  const anioActual = new Date().getFullYear()
  const [params, setParams] = useSearchParams()
  const visibles = PESTANAS.filter((p) => user?.menu.includes(p.recurso))
  const pestana: Pestana = visibles.find((p) => p.clave === params.get('pestana'))?.clave ?? visibles[0]?.clave ?? 'resumen'
  const cambiar = (p: Pestana) => setParams(p === visibles[0]?.clave ? {} : { pestana: p }, { replace: true })
  const [anio, setAnio] = useState(String(anioActual))
  const [mes, setMes] = useState('')
  const [d, setD] = useState<Datos | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const usaResumen = pestana === 'resumen' || pestana === 'alertas' || pestana === 'indicadores'

  useEffect(() => {
    if (!usaResumen && d) return
    const q = new URLSearchParams({ anio }); if (mes) q.set('mes', mes)
    setCargando(true)
    api<Datos>(`/recursos-humanos/resumen?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [anio, mes, usaResumen])

  const anios = Array.from({ length: 5 }, (_, i) => String(anioActual + 1 - i))
  const icono = (I: typeof Users) => <I size={18} className="text-azul-600" aria-hidden />

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && usaResumen && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Personas" titulo="Recursos humanos" subtitulo="Costo laboral y obligaciones laborales por empresa. Solo datos agregados: sin datos personales ni de salud." />
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={cambiar} opciones={visibles.map((p) => [p.clave, p.texto])} />

      {pestana === 'dotacion' && <RegistrosTabla recurso="dotacion" incrustada />}
      {pestana === 'obligaciones' && <RegistrosTabla recurso="rh-obligaciones" incrustada />}
      {pestana === 'indicadores' && d?.indicadores && (
        <>
          <Aviso tipo="info">Ausentismo y rotación los registra RR. HH. por empresa y mes, como porcentaje. No se guardan datos por persona ni de salud. El promedio es simple, solo de las empresas que informaron.</Aviso>
          <div className="grid grid-cols-2 gap-4 md:max-w-xl">
            <TarjetaKpi icono={icono(UserMinus)} titulo="Ausentismo" valor={pct(d.indicadores.ausentismo)} nota={d.indicadores.ultimo_periodo ? `Último mes: ${d.indicadores.ultimo_periodo}` : 'Sin registros'} />
            <TarjetaKpi icono={icono(TrendingUp)} titulo="Rotación" valor={pct(d.indicadores.rotacion)} nota={d.indicadores.ultimo_periodo ? `Último mes: ${d.indicadores.ultimo_periodo}` : 'Sin registros'} />
          </div>
        </>
      )}
      {pestana === 'indicadores' && <RegistrosTabla recurso="rh-indicadores" incrustada />}

      {pestana === 'expedientes' && (
        <Tarjeta titulo="Expediente digital por persona">
          <div className="flex flex-col gap-3 px-1 pb-1 text-sm leading-6 text-slate-600">
            <Aviso tipo="info">El expediente nominal (datos personales, contratos, boletas, vacaciones, liquidaciones) se administra en el módulo RR. HH. Corporativo del ERP de Outsourcing. Este sistema recibe la información agregada por empresa, área y modalidad, sin DNI ni datos de salud.</Aviso>
            <ul className="list-disc pl-5">
              <li>Planilla y prestadores independientes se registran por separado. A los locadores se les registran servicios, entregables, honorarios y contratos; no se les aplican asistencia, subordinación ni sanciones propias de una relación laboral.</li>
              <li className="flex items-start gap-2 list-none -ml-5"><MapPinOff size={16} className="mt-1 shrink-0 text-slate-400" aria-hidden /><span>Asistencia con GPS y geocerca: <b>deshabilitada</b>. Solo para modalidades autorizadas, tras validación laboral y de protección de datos; registra el punto de marcación, sin seguimiento permanente de ubicación.</span></li>
              <li>Integración prevista: costo por trabajador, alertas de contratos y obligaciones aprobadas para pago. No se activa sin autorización de Gerencia.</li>
            </ul>
          </div>
        </Tarjeta>
      )}

      {usaResumen && (
        <>
          <div className="filtros-movil flex flex-wrap items-center gap-2.5">
            <Filtro icono={iconoCalendario} etiqueta="Año" valor={anio} onChange={setAnio} opciones={anios.map((a) => ({ valor: a, texto: a }))} />
            {pestana === 'resumen' && <Filtro icono={iconoCalendario} etiqueta="Mes" valor={mes} onChange={setMes} opciones={MESES.map((t, i) => ({ valor: i === 0 ? '' : String(i).padStart(2, '0'), texto: t }))} />}
            {d && pestana === 'resumen' && <span className="ml-auto text-xs leading-4 text-slate-400">Estado de la información: {d.estado}</span>}
          </div>
          {error && <Aviso>{error}</Aviso>}
        </>
      )}

      {pestana === 'resumen' && d && (
        <>
          {d.estado === 'Preliminar' && d.mensual.length > 0 && <Aviso tipo="info">Hay registros de dotación sin validar: las cifras son preliminares.</Aviso>}
          {d.mensual.length === 0 && <Aviso tipo="info">Sin registros de dotación en {d.anio}{d.mes ? `-${d.mes}` : ''}.</Aviso>}
          <section aria-label="Resumen" className="grid grid-cols-2 gap-4 md:grid-cols-3 2xl:grid-cols-5">
            <TarjetaKpi icono={icono(Wallet)} titulo="Costo laboral total" valor={soles(d.totales.costo)} nota={d.totales.incompletas > 0 ? `${d.totales.incompletas} fila(s) incompletas` : 'Todas las filas completas'} aviso={d.totales.incompletas > 0 ? 'Faltan importes: el total no incluye esas filas' : undefined} />
            <TarjetaKpi icono={icono(Users)} titulo="Personas" valor={String(d.totales.personas)} nota={d.ultimo_periodo ? `Último mes: ${d.ultimo_periodo}` : undefined} />
            <TarjetaKpi icono={icono(UserRound)} titulo="En planilla" valor={String(d.totales.planilla)} />
            <TarjetaKpi icono={icono(Clock)} titulo="Honorarios y terceros" valor={String(d.totales.terceros)} />
            <TarjetaKpi icono={icono(TriangleAlert)} titulo="Modalidad por verificar" valor={String(d.totales.por_verificar)} nota="Revisar con el abogado laboral" tonoValor={d.totales.por_verificar > 0 ? 'error' : undefined} />
          </section>
          {d.cuadre && d.cuadre.por_empresa.length > 0 && (
            <Tarjeta titulo="Cuadre con contabilidad" subtitulo={`Costo laboral de RR. HH. frente al gasto de personal contable (cuentas 62) de ${d.cuadre.periodo}. Es una comparación: la rentabilidad toma el personal de la contabilidad. Una diferencia puede ser de fechas o de criterio; revísela con el Contador.`}>
              {d.cuadre.con_diferencia > 0 && <Aviso tipo="info">{d.cuadre.con_diferencia} empresa(s) con diferencia mayor a S/ 1.</Aviso>}
              <div className="overflow-x-auto">
                <table className="w-full text-[13px]">
                  <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Empresa</th><th className="px-3 py-2.5 text-right">RR. HH.</th><th className="px-3 py-2.5 text-right">Contabilidad</th><th className="px-3 py-2.5 text-right">Diferencia</th><th className="px-4 py-2.5">Estado</th></tr></thead>
                  <tbody>
                    {d.cuadre.por_empresa.map((f) => (
                      <tr key={f.empresa} className="border-b border-slate-100">
                        <td className="px-4 py-2.5 font-semibold text-marino-950">{f.empresa}</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{f.rrhh === null ? 'Sin datos' : importe(f.rrhh)}</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{f.contabilidad === null ? 'Sin datos' : importe(f.contabilidad)}</td>
                        <td className={cn('px-3 py-2.5 text-right tabular-nums', f.estado === 'Diferencia' && 'font-semibold text-error')}>{f.diferencia === null ? '—' : importe(f.diferencia)}</td>
                        <td className="px-4 py-2.5"><Insignia tono={f.estado === 'Cuadra' ? 'exito' : f.estado === 'Diferencia' ? 'error' : 'neutro'} punto>{f.estado}</Insignia></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Tarjeta>
          )}
          {d.productividad && (
            <Tarjeta titulo="Productividad: ingresos por trabajador" subtitulo={d.productividad.periodo ? `Ingresos propios de ${d.productividad.periodo} (sin ventas entre empresas del grupo) ÷ personas del mes. Una empresa sin ingresos o sin personas queda sin dato.` : 'Sin dotación registrada en el periodo.'}>
              <div className="flex flex-col gap-4">
                <TarjetaKpi icono={icono(TrendingUp)} titulo="Grupo" valor={d.productividad.ingresos_por_trabajador === null ? 'Sin datos' : soles(d.productividad.ingresos_por_trabajador)} nota={d.productividad.empresas_con_dato ? `${d.productividad.empresas_con_dato} empresa(s) con dato` : undefined} className="md:max-w-sm" />
                <div className="overflow-x-auto">
                  <table className="w-full text-[13px]">
                    <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Empresa</th><th className="px-3 py-2.5 text-right">Personas</th><th className="px-3 py-2.5 text-right">Ingresos propios</th><th className="px-4 py-2.5 text-right">Por trabajador</th></tr></thead>
                    <tbody>
                      {d.productividad.por_empresa.map((f) => (
                        <tr key={f.empresa} className="border-b border-slate-100"><td className="px-4 py-2.5 font-semibold text-marino-950">{f.empresa}</td><td className="px-3 py-2.5 text-right tabular-nums">{f.personas}</td><td className="px-3 py-2.5 text-right tabular-nums">{f.ingresos === null ? 'Sin datos' : importe(f.ingresos)}</td><td className="px-4 py-2.5 text-right font-semibold tabular-nums text-marino-950">{f.ingresos_por_trabajador === null ? 'Sin datos' : importe(f.ingresos_por_trabajador)}</td></tr>
                      ))}
                      {d.productividad.por_empresa.length === 0 && <tr><td colSpan={4} className="px-4 py-6 text-center text-slate-400">Sin datos.</td></tr>}
                    </tbody>
                  </table>
                </div>
              </div>
            </Tarjeta>
          )}
          <div className="grid gap-4 xl:grid-cols-2">
            <TablaGrupo titulo="Por empresa" filas={d.por_empresa} />
            <TablaGrupo titulo="Por departamento" filas={d.por_departamento} />
            <TablaGrupo titulo="Por modalidad contractual" filas={d.por_modalidad} />
            <Tarjeta titulo="Costo laboral mensual">
              <table className="w-full text-[13px]">
                <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Mes</th><th className="px-4 py-2.5 text-right">Costo</th></tr></thead>
                <tbody>
                  {d.mensual.map((m) => (
                    <tr key={m.periodo} className="border-b border-slate-100"><td className="px-4 py-2.5">{mesCorto(m.periodo)} {m.periodo.slice(0, 4)}</td><td className="px-4 py-2.5 text-right tabular-nums">{importe(m.costo)}{m.incompletas > 0 && <span className="ml-2 text-xs text-error">+{m.incompletas} incompleta(s)</span>}</td></tr>
                  ))}
                </tbody>
              </table>
            </Tarjeta>
          </div>
        </>
      )}

      {pestana === 'alertas' && d && (
        <>
          {d.obligaciones && (
            <div className="grid grid-cols-2 gap-4 md:max-w-xl">
              <TarjetaKpi icono={icono(ShieldCheck)} titulo="Obligaciones pendientes" valor={String(d.obligaciones.pendientes)} />
              <TarjetaKpi icono={icono(TriangleAlert)} titulo="Críticas" valor={String(d.obligaciones.criticas)} tonoValor={d.obligaciones.criticas > 0 ? 'error' : undefined} />
            </div>
          )}
          {d.cumplimiento && (
            <div className="grid grid-cols-2 gap-4 md:grid-cols-3 2xl:grid-cols-5">
              <TarjetaKpi icono={icono(Percent)} titulo="Cumplimiento" valor={pct(d.cumplimiento.porcentaje)} nota={d.cumplimiento.vencidas ? `${d.cumplimiento.atendidas} de ${d.cumplimiento.vencidas} vencidas, atendidas` : 'Aún no hay obligaciones vencidas'} />
              {d.contratos && ([['vencidos', 'Contratos vencidos'], ['hasta_30', 'Vencen en 30 días'], ['hasta_60', 'Vencen en 31-60 días'], ['hasta_90', 'Vencen en 61-90 días']] as const).map(([k, t]) => (
                <TarjetaKpi key={k} icono={icono(FileClock)} titulo={t} valor={String(d.contratos![k].casos)} nota={`${d.contratos![k].personas} persona(s)`} tonoValor={k === 'vencidos' && d.contratos![k].casos > 0 ? 'error' : undefined} />
              ))}
            </div>
          )}
          {d.contratos && d.contratos.sin_fecha > 0 && <Aviso tipo="info">{d.contratos.sin_fecha} contrato(s) sin fecha de vencimiento: no entran en estos tramos.</Aviso>}
          {d.beneficios && (
            <Tarjeta titulo="Liquidaciones y provisiones" subtitulo="Beneficios pendientes de atender. Lo confirmado y lo estimado van separados; lo que no tiene importe queda «por determinar», no en cero.">
              <div className="overflow-x-auto">
                <table className="w-full text-[13px]">
                  <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Beneficio</th><th className="px-3 py-2.5 text-right">Casos</th><th className="px-3 py-2.5 text-right">Confirmado</th><th className="px-3 py-2.5 text-right">Estimado</th><th className="px-4 py-2.5 text-right">Por determinar</th></tr></thead>
                  <tbody>
                    {d.beneficios.pendientes.map((b) => (
                      <tr key={b.categoria} className="border-b border-slate-100"><td className="px-4 py-2.5 font-semibold text-marino-950">{b.categoria}</td><td className="px-3 py-2.5 text-right tabular-nums">{b.casos}</td><td className="px-3 py-2.5 text-right tabular-nums">{importe(b.confirmado)}</td><td className="px-3 py-2.5 text-right tabular-nums">{importe(b.estimado)}</td><td className="px-4 py-2.5 text-right tabular-nums">{b.por_determinar || '—'}</td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <p className="px-1 text-sm text-slate-600">Provisión registrada en dotación ({d.anio}{d.mes ? `-${d.mes}` : ''}): <b className="text-marino-950">{d.beneficios.provision_registrada === null ? 'Sin datos' : soles(d.beneficios.provision_registrada)}</b>{d.beneficios.filas_sin_provision > 0 && ` · ${d.beneficios.filas_sin_provision} fila(s) sin provisión informada`}</p>
            </Tarjeta>
          )}
          <Tarjeta titulo="Obligaciones laborales próximas y vencidas" subtitulo="Sin atender: las críticas y las que vencen en los próximos 60 días o ya vencieron.">
            <div className="overflow-x-auto">
              <table className="w-full text-[13px]">
                <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Vence</th><th className="px-3 py-2.5">Obligación</th><th className="px-3 py-2.5">Empresa</th><th className="px-3 py-2.5">Prioridad</th><th className="px-3 py-2.5 text-right">Importe</th><th className="px-4 py-2.5">Alerta</th></tr></thead>
                <tbody>
                  {(d.obligaciones?.lista ?? []).map((o) => (
                    <tr key={o.id} className="border-b border-slate-100">
                      <td className="px-4 py-2.5 tabular-nums">{o.vence ? fecha(o.vence) : '—'}</td>
                      <td className="px-3 py-2.5"><b className="text-marino-950">{o.categoria}</b> · {o.caso}</td>
                      <td className="px-3 py-2.5">{o.empresa}</td>
                      <td className="px-3 py-2.5">{o.prioridad ?? '—'}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{o.monto === null ? 'Por determinar' : importe(o.monto)}</td>
                      <td className="px-4 py-2.5">{alertaDe(o.dias)}</td>
                    </tr>
                  ))}
                  {(d.obligaciones?.lista ?? []).length === 0 && <tr><td colSpan={6} className="px-4 py-6 text-center text-slate-400">No hay obligaciones laborales por atender.</td></tr>}
                </tbody>
              </table>
            </div>
          </Tarjeta>
        </>
      )}
    </div>
  )
}

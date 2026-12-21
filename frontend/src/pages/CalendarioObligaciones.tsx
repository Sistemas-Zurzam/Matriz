import { CalendarClock, CircleAlert, Clock3, ListChecks } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Filtro, Insignia, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { Paginador } from '@/components/Paginador'
import { Aviso, EncabezadoPagina } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'

interface Evento { fecha: string; dias: number; tipo: string; obligacion: string; empresa: string | null; importe: number | null; responsable: string; alerta: string; escalado: boolean; ruta: string }
interface Totales { cantidad: number; importe: number }
interface Datos extends Pagina<Evento> {
  totales: { vencidas: Totales; siete_dias: Totales; treinta_dias: Totales; total: number }
  tipos: string[]; alertas: number[]
}

const soles = (n: number) => `S/ ${importe(n)}`
const fecha = (f: string) => f.split('-').reverse().join('/')
const MOSTRAR = [{ valor: 'alerta', texto: 'Con alerta' }, { valor: 'vencidos', texto: 'Vencidos' }, { valor: 'todos', texto: 'Todos' }]

function insignia(e: Evento) {
  if (e.dias < 0) return <Insignia tono="error" punto>Vencido hace {-e.dias} {-e.dias === 1 ? 'día' : 'días'}</Insignia>
  if (e.alerta === 'Vence en 7 días') return <Insignia tono="alerta" punto>{e.dias === 0 ? 'Vence hoy' : `Vence en ${e.dias} ${e.dias === 1 ? 'día' : 'días'}`}</Insignia>
  return <Insignia tono="neutro" punto>{e.alerta === 'Programado' ? 'Programado' : `Vence en ${e.dias} días`}</Insignia>
}

/** Calendario corporativo de obligaciones: se arma solo con los registros de cada área; lo vencido se escala a Procesos y control. */
export default function CalendarioObligaciones() {
  const [empresa, setEmpresa] = useState('')
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [tipo, setTipo] = useState('')
  const [mostrar, setMostrar] = useState('alerta')
  const [pagina, setPagina] = useState(1)
  const [d, setD] = useState<Datos | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => { setPagina(1) }, [empresa, tipo, mostrar])
  useEffect(() => {
    const q = new URLSearchParams({ mostrar, pagina: String(pagina) }); if (empresa) q.set('empresa_id', empresa); if (tipo) q.set('tipo', tipo)
    setCargando(true)
    api<Datos>(`/calendario/obligaciones?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }, [empresa, tipo, mostrar, pagina])

  const icono = (I: typeof CalendarClock) => <I size={18} className="text-azul-600" aria-hidden />

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Dirección" titulo="Calendario de obligaciones" subtitulo="Tributos, cuotas, cobros y pagos, obligaciones laborales, plazos legales, riesgos y planes de acción en un solo calendario." />
      {error && <Aviso>{error}</Aviso>}
      {d && (
        <section aria-label="Resumen" className="grid grid-cols-2 gap-4 md:grid-cols-4">
          <TarjetaKpi icono={icono(CircleAlert)} titulo="Vencidas" valor={String(d.totales.vencidas.cantidad)} tonoValor={d.totales.vencidas.cantidad > 0 ? 'error' : undefined} nota={`${soles(d.totales.vencidas.importe)} · escaladas a Procesos y control`} />
          <TarjetaKpi icono={icono(Clock3)} titulo="Vencen en 7 días" valor={String(d.totales.siete_dias.cantidad)} nota={soles(d.totales.siete_dias.importe)} />
          <TarjetaKpi icono={icono(CalendarClock)} titulo="Vencen en 30 días" valor={String(d.totales.treinta_dias.cantidad)} nota={soles(d.totales.treinta_dias.importe)} />
          <TarjetaKpi icono={icono(ListChecks)} titulo="Obligaciones en calendario" valor={String(d.totales.total)} />
        </section>
      )}
      <div className="filtros-movil flex flex-wrap items-center gap-2.5">
        <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
        <Filtro icono={iconoEmpresa} etiqueta="Tipo" valor={tipo} onChange={setTipo} opciones={[{ valor: '', texto: 'Todos' }, ...(d?.tipos ?? []).map((t) => ({ valor: t, texto: t }))]} />
        <Filtro icono={iconoEmpresa} etiqueta="Mostrar" valor={mostrar} onChange={setMostrar} opciones={MOSTRAR} />
        {d && <span className="ml-auto text-xs leading-4 text-slate-400">Alertas con {d.alertas.join(', ')} días de anticipación</span>}
      </div>
      <Tarjeta titulo="Calendario corporativo de obligaciones">
        <div className="overflow-x-auto">
          <table className="w-full text-[13px]">
            <thead className="text-left uppercase">
              <tr><th className="px-4 py-2.5">Fecha</th><th className="px-3 py-2.5 text-right">Días</th><th className="px-3 py-2.5">Tipo</th><th className="px-3 py-2.5">Obligación</th><th className="px-3 py-2.5">Empresa</th><th className="px-3 py-2.5 text-right">Importe</th><th className="px-3 py-2.5">Responsable</th><th className="px-3 py-2.5">Alerta</th><th className="px-4 py-2.5">Escalamiento</th></tr>
            </thead>
            <tbody>
              {(d?.data ?? []).map((e, i) => (
                <tr key={`${e.tipo}-${e.fecha}-${i}`} className="border-b border-slate-100">
                  <td className="px-4 py-2.5 tabular-nums">{fecha(e.fecha)}</td>
                  <td className={cn('px-3 py-2.5 text-right tabular-nums', e.dias < 0 && 'text-error')}>{e.dias}</td>
                  <td className="px-3 py-2.5">{e.tipo}</td>
                  <td className="px-3 py-2.5"><Link to={e.ruta} className="font-semibold text-marino-950 hover:underline">{e.obligacion}</Link></td>
                  <td className="px-3 py-2.5">{e.empresa ?? '—'}</td>
                  <td className="px-3 py-2.5 text-right tabular-nums">{e.importe === null ? '—' : importe(e.importe)}</td>
                  <td className="px-3 py-2.5">{e.responsable}</td>
                  <td className="px-3 py-2.5">{insignia(e)}</td>
                  <td className="px-4 py-2.5 text-slate-600">{e.escalado ? 'Escalado a Procesos y control' : ''}</td>
                </tr>
              ))}
              {d && d.data.length === 0 && <tr><td colSpan={9} className="px-4 py-6 text-center text-slate-400">No hay obligaciones para estos filtros.</td></tr>}
            </tbody>
          </table>
        </div>
      </Tarjeta>
      {d && <Paginador actual={d.current_page} ultima={d.last_page} total={d.total} desde={d.from} hasta={d.to} onCambio={setPagina} />}
      <p className="text-xs leading-5 text-slate-500">El calendario se arma solo a partir de los registros de cada área. Un importe sin dato se muestra en blanco, no en cero. Las alertas se muestran aquí; el envío por correo o mensajería requiere una integración que Gerencia debe autorizar.</p>
    </div>
  )
}

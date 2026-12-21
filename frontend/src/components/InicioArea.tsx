import { ChartColumn, CircleCheck, Plus, ShieldCheck, Upload } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { RECURSOS } from '@/components/ui'
import { api, type Fila, type Pagina } from '@/lib/api'
import { cargarEsquema } from '@/pages/Registros'
import { cn } from '@/lib/utils'

interface Condicion { texto: string; cumple: boolean }
interface EmpresaCierre { empresa_id: number; nombre: string; cerrado: boolean; condiciones: Condicion[] }
interface Pendiente { recurso: string; fila: Fila }

const mesAnterior = (hoy = new Date()) => {
  const d = new Date(hoy.getFullYear(), hoy.getMonth() - 1, 1)
  return { periodo: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`, nombre: d.toLocaleDateString('es-PE', { month: 'long' }).toLowerCase(), anio: d.getFullYear() }
}
const mayuscula = (t: string) => t.charAt(0).toUpperCase() + t.slice(1)
const nombreEmpresa = (f: Fila) => {
  const e = f.empresa as { nombre_comercial?: string; razon_social?: string } | undefined
  return e?.nombre_comercial || e?.razon_social || ''
}

/** Recursos donde el usuario registra datos que luego pasan por revisión. */
export function recursosDelArea(permisos: Record<string, string[]> | undefined) {
  return Object.entries(permisos ?? {}).filter(([r, a]) => r !== 'alertas' && (a.includes('crear') || a.includes('editar'))).map(([r]) => r)
}

// Las condiciones llegan siempre en este orden (backend: CierreMensual::condiciones).
const estadoResultados = (c: Condicion[]) => (!c[0]?.cumple ? 'Sin dato' : c[1]?.cumple ? 'Completo' : 'Preliminar')
const estadoBalance = (c: Condicion[]) => (!c[2]?.cumple ? 'Sin dato' : !c[3]?.cumple ? 'Preliminar' : c[4]?.cumple ? 'Completo' : 'Incompleto')
const listo = (e: EmpresaCierre) => e.cerrado || e.condiciones.every((c) => c.cumple)
const QUE_FALTA = ['Faltan los resultados del mes', 'Falta validar resultados', 'Falta el balance del mes', 'Falta validar el balance', 'El balance no cuadra']
const queFalta = (e: EmpresaCierre) => (e.cerrado ? 'Mes cerrado' : (QUE_FALTA[e.condiciones.findIndex((c) => !c.cumple)] ?? 'Listo para cerrar'))

/** Mismos colores que el resto del sistema: verde completo, azul preliminar, ámbar incompleto, gris sin dato. */
function EstadoDato({ valor }: { valor: string }) {
  const color: Record<string, string> = { Completo: 'Validado', Preliminar: 'Aprobado', Incompleto: 'Pendiente', Cerrado: 'Cerrado', 'Listo para cerrar': 'Validado' }
  return <Chip valor={color[valor] ?? 'Sin dato'} etiqueta={valor} />
}

function TarjetaPendiente({ cifra, tono, titulo, detalle, accion }: { cifra: string; tono: string; titulo: string; detalle: string; accion?: ReactNode }) {
  return (
    <section aria-label={titulo} className="flex flex-col gap-3 rounded-[20px] border border-slate-100 bg-white p-6">
      <p className={cn('font-titulo text-[34px] leading-10 font-extrabold tabular-nums', tono)}>{cifra}</p>
      <h2 className="text-lg leading-7">{titulo}</h2>
      <p className="text-base leading-6 text-slate-600">{detalle}</p>
      {accion && <div className="mt-auto pt-1">{accion}</div>}
    </section>
  )
}

const botonEnlace = 'inline-flex min-h-11 items-center rounded-full px-5 text-sm font-semibold transition'
const primario = cn(botonEnlace, 'bg-azul-600 text-white hover:bg-[#0e4d8c]')
const borde = cn(botonEnlace, 'border-[1.5px] border-borde-campo bg-white text-marino-950 hover:border-marino-950 hover:bg-slate-50')

/**
 * Inicio de quien registra (Contabilidad, Tesorería, RR. HH.): lo que tiene pendiente hoy, accesos rápidos y
 * qué tan completos están los datos del mes que toca cerrar. Todo sale de endpoints que ya existen.
 */
export function InicioArea({ recursos }: { recursos: string[] }) {
  const { user } = useAuth()
  const [porEnviar, setPorEnviar] = useState<Pendiente[] | null>(null)
  const [devueltos, setDevueltos] = useState<Pendiente[]>([])
  const [cierre, setCierre] = useState<EmpresaCierre[] | null>(null)
  const mes = mesAnterior()
  const veContabilidad = (user?.permisos?.['contab-resultados'] ?? []).includes('ver')

  useEffect(() => {
    if (!user) return
    let vivo = true
    void (async () => {
      const esquema = await cargarEsquema().catch(() => null)
      const conRevision = recursos.filter((r) => esquema?.[r]?.valida)
      const traer = (estado: string) => Promise.all(conRevision.map((r) =>
        api<Pagina<Fila>>(`/${r}?estado=${encodeURIComponent(estado)}&por_pagina=100`)
          .then((p) => p.data.filter((f) => f.creado_por === user.id).map((fila) => ({ recurso: r, fila })))
          .catch(() => [] as Pendiente[]))).then((l) => l.flat())
      const [a, b] = await Promise.all([traer('Registrado'), traer('Observado')])
      if (vivo) { setPorEnviar(a); setDevueltos(b) }
    })()
    if (veContabilidad) api<{ empresas: EmpresaCierre[] }>(`/contabilidad/cierres?periodo=${mes.periodo}`).then((d) => vivo && setCierre(d.empresas)).catch(() => vivo && setCierre([]))
    return () => { vivo = false }
  }, [user, recursos, veContabilidad, mes.periodo])

  if (!user) return null
  const hoy = new Date()
  const primerNombre = user.name.split(' ')[0]
  // Lleva al registro donde hay más pendientes, ya filtrado por estado.
  const destino = (l: Pendiente[], estado: string) => {
    const cuenta = new Map<string, number>()
    for (const p of l) cuenta.set(p.recurso, (cuenta.get(p.recurso) ?? 0) + 1)
    const r = [...cuenta.entries()].sort((x, y) => y[1] - x[1])[0]?.[0] ?? recursos[0]
    return `/r/${r}?estado=${encodeURIComponent(estado)}`
  }
  const listas = cierre?.filter(listo).length ?? 0
  const faltan = cierre?.filter((e) => !listo(e)) ?? []
  const principal = recursos.includes('contab-resultados') ? 'contab-resultados' : recursos.find((r) => !['plan-cuentas', 'empresas', 'catalogos'].includes(r)) ?? recursos[0]
  const puedeCrear = (user.permisos?.[principal] ?? []).includes('crear')

  const accesos = [
    puedeCrear && { to: `/r/${principal}?nuevo=1`, icono: Plus, texto: 'Nuevo registro', nota: RECURSOS[principal] ?? principal },
    puedeCrear && { to: '/importar', icono: Upload, texto: 'Cargar Excel', nota: 'Varios registros a la vez' },
    veContabilidad && { to: '/contabilidad/resultados', icono: ChartColumn, texto: 'Estado de resultados', nota: 'Por empresa y mes' },
    veContabilidad && { to: '/contabilidad/cierre', icono: ShieldCheck, texto: 'Cierre del mes', nota: 'Qué falta para cerrar' },
  ].filter((x): x is { to: string; icono: typeof Plus; texto: string; nota: string } => !!x)

  return (
    <div className="flex flex-col gap-6">
      <header className="flex flex-col gap-1.5">
        <div className="text-xs leading-4 font-semibold tracking-[0.06em] text-azul-600 uppercase">{user.role_nombre} · {mayuscula(hoy.toLocaleDateString('es-PE', { month: 'long', year: 'numeric' }).toLowerCase())}</div>
        <h1 className="text-[28px] leading-9">Hola, {primerNombre}</h1>
        <p className="text-base leading-6 text-slate-600">Esto es lo que tiene pendiente hoy.</p>
      </header>

      <div className="grid gap-5 md:grid-cols-3">
        {porEnviar === null ? (
          <p className="text-slate-600 md:col-span-3">Revisando sus pendientes…</p>
        ) : (
          <>
            <TarjetaPendiente cifra={String(porEnviar.length)} tono="text-azul-600"
              titulo={porEnviar.length === 1 ? 'Registro por enviar a revisión' : 'Registros por enviar a revisión'}
              detalle={porEnviar.length ? 'Nadie los revisa hasta que usted los envíe.' : 'Todo lo que registró ya está enviado.'}
              accion={porEnviar.length ? <Link to={destino(porEnviar, 'Registrado')} className={primario}>Revisar y enviar</Link> : undefined} />
            <TarjetaPendiente cifra={String(devueltos.length)} tono={devueltos.length ? 'text-error' : 'text-exito'}
              titulo={devueltos.length === 1 ? 'Registro devuelto para corregir' : 'Registros devueltos para corregir'}
              detalle={devueltos.length ? devueltos.slice(0, 2).map((d) => [nombreEmpresa(d.fila), `${RECURSOS[d.recurso] ?? d.recurso} #${d.fila.id}`].filter(Boolean).join(' · ')).join('; ') : 'No tiene registros observados.'}
              accion={devueltos.length ? <Link to={destino(devueltos, 'Observado')} className={borde}>Corregir</Link> : undefined} />
            {veContabilidad && cierre && cierre.length > 0 ? (
              <TarjetaPendiente cifra={`${listas} de ${cierre.length}`} tono={listas === cierre.length ? 'text-exito' : 'text-amber-800'}
                titulo={`Empresas listas para cerrar ${mes.nombre}`}
                detalle={faltan.length ? `Faltan: ${faltan.slice(0, 3).map((e) => e.nombre).join(', ')}${faltan.length > 3 ? ` y ${faltan.length - 3} más` : ''}.` : 'Todas cumplen las condiciones de cierre.'}
                accion={<Link to="/contabilidad/cierre" className={borde}>Ver qué falta</Link>} />
            ) : (
              <TarjetaPendiente cifra={String(porEnviar.length + devueltos.length)} tono="text-marino-950" titulo="Pendientes en total" detalle="Suma de los registros por enviar y los devueltos." />
            )}
          </>
        )}
      </div>

      {accesos.length > 0 && (
        <section aria-labelledby="accesos" className="flex flex-col gap-4 rounded-[20px] border border-slate-100 bg-white p-6">
          <h2 id="accesos" className="text-lg leading-7">Accesos rápidos</h2>
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {accesos.map((a) => (
              <Link key={a.to} to={a.to} className="flex min-h-16 items-center gap-3 rounded-[14px] bg-azul-50 px-4 py-3 text-marino-950 transition hover:bg-azul-100">
                <a.icono size={22} className="shrink-0 text-azul-600" aria-hidden />
                <span className="flex flex-col"><span className="text-base leading-6 font-semibold">{a.texto}</span><span className="text-sm leading-5 text-slate-600">{a.nota}</span></span>
              </Link>
            ))}
          </div>
        </section>
      )}

      {veContabilidad && cierre && cierre.length > 0 && (
        <section aria-labelledby="estado-datos" className="flex flex-col gap-4 rounded-[20px] border border-slate-100 bg-white p-6">
          <div>
            <h2 id="estado-datos" className="text-lg leading-7">Estado de los datos de {mes.nombre} de {mes.anio}</h2>
            <p className="text-[15px] leading-5 text-slate-600">Qué tan completa está la información de cada empresa para el cierre.</p>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="text-left"><tr><th className="p-3">Empresa</th><th className="p-3">Resultados</th><th className="p-3">Balance</th><th className="p-3">Cierre</th><th className="p-3">Qué falta</th></tr></thead>
              <tbody>
                {cierre.map((e) => (
                  <tr key={e.empresa_id} className="border-b border-slate-100">
                    <td className="p-3 font-semibold whitespace-nowrap">{e.nombre}</td>
                    <td className="p-3"><EstadoDato valor={estadoResultados(e.condiciones)} /></td>
                    <td className="p-3"><EstadoDato valor={estadoBalance(e.condiciones)} /></td>
                    <td className="p-3"><EstadoDato valor={e.cerrado ? 'Cerrado' : listo(e) ? 'Listo para cerrar' : 'Abierto'} /></td>
                    <td className="p-3 text-slate-700">
                      <span className="inline-flex items-center gap-1.5">{listo(e) && <CircleCheck size={16} className="text-exito" aria-hidden />}{queFalta(e)}</span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}
    </div>
  )
}

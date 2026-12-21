import { ArrowLeftRight, FileWarning, ReceiptText, Wallet } from 'lucide-react'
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

interface Grupo {
  clave: string; origen_id: number; destino_id: number; prestadora: string; receptora: string; servicio: string; operaciones: number
  base: number; costo: number; sin_costo: number; margen: number | null; cotizacion: number | null; diferencia: number; pendiente: number; hallazgos: string[]
}
interface Datos {
  anio: number; mes: string | null; estado: 'Validado' | 'Preliminar'
  totales: { facturado: number; sin_contrato: number; sin_evidencia: number; sin_comprobante: number; diferencias: number; pendiente: number }
  grupos: Grupo[]; sin_movimiento: { cantidad: number } | null
}

type Pestana = 'resumen' | 'operaciones' | 'movimientos'
const PESTANAS: { clave: Pestana; texto: string; recurso: string }[] = [
  { clave: 'resumen', texto: 'Resumen y hallazgos', recurso: 'operaciones-vinculadas' },
  { clave: 'operaciones', texto: 'Operaciones vinculadas', recurso: 'operaciones-vinculadas' },
  { clave: 'movimientos', texto: 'Movimientos de tesorería', recurso: 'transferencias-internas' },
]
const MESES = ['Todo el año', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
const soles = (n: number) => `S/ ${importe(n)}`

/** Operaciones entre empresas del grupo: lo facturado, el costo real y los hallazgos. No asume precios de mercado. */
export default function Vinculadas() {
  const { user } = useAuth()
  const anioActual = new Date().getFullYear()
  const [params, setParams] = useSearchParams()
  const visibles = PESTANAS.filter((p) => user?.menu.includes(p.recurso))
  const pestana: Pestana = visibles.find((p) => p.clave === params.get('pestana'))?.clave ?? visibles[0]?.clave ?? 'resumen'
  const [anio, setAnio] = useState(String(anioActual))
  const [mes, setMes] = useState('')
  const [d, setD] = useState<Datos | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const [cotizando, setCotizando] = useState<Record<string, string>>({})
  const puedeEditar = (user?.permisos?.['operaciones-vinculadas'] ?? []).includes('editar')

  const cargar = () => {
    const q = new URLSearchParams({ anio }); if (mes) q.set('mes', mes)
    setCargando(true)
    api<Datos>(`/vinculadas/resumen?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }
  useEffect(() => { if (pestana === 'resumen') cargar() }, [anio, mes, pestana]) // eslint-disable-line react-hooks/exhaustive-deps

  const guardarCotizacion = (g: Grupo) => {
    const v = cotizando[g.clave]
    if (v === undefined) return
    api('/vinculadas/cotizacion', { method: 'PUT', body: JSON.stringify({ empresa_origen_id: g.origen_id, empresa_destino_id: g.destino_id, servicio: g.servicio, monto: v === '' ? null : Number(v) }) })
      .then(cargar).catch((e: Error) => setError(e.message))
  }
  const icono = (I: typeof Wallet) => <I size={18} className="text-azul-600" aria-hidden />
  const rojo = (n: number) => (n > 0 ? 'error' as const : undefined)

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && pestana === 'resumen' && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Grupo" titulo="Operaciones vinculadas" subtitulo="Servicios y operaciones entre empresas del grupo: lo facturado, el costo real y lo que falta sustentar." />
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={(p) => setParams(p === visibles[0]?.clave ? {} : { pestana: p }, { replace: true })} opciones={visibles.map((p) => [p.clave, p.texto])} />

      {pestana === 'operaciones' && <RegistrosTabla recurso="operaciones-vinculadas" incrustada />}
      {pestana === 'movimientos' && <RegistrosTabla recurso="transferencias-internas" incrustada />}

      {pestana === 'resumen' && (
        <>
          <div className="filtros-movil flex flex-wrap items-center gap-2.5">
            <Filtro icono={iconoCalendario} etiqueta="Año" valor={anio} onChange={setAnio} opciones={Array.from({ length: 5 }, (_, i) => String(anioActual + 1 - i)).map((a) => ({ valor: a, texto: a }))} />
            <Filtro icono={iconoCalendario} etiqueta="Mes" valor={mes} onChange={setMes} opciones={MESES.map((t, i) => ({ valor: i === 0 ? '' : String(i).padStart(2, '0'), texto: t }))} />
            {d && <span className="ml-auto text-xs leading-4 text-slate-400">Estado de la información: {d.estado}</span>}
          </div>
          {error && <Aviso>{error}</Aviso>}
          {d && (
            <>
              {d.estado === 'Preliminar' && d.grupos.length > 0 && <Aviso tipo="info">Hay operaciones sin validar: las cifras son preliminares.</Aviso>}
              {d.grupos.length === 0 && <Aviso tipo="info">Sin operaciones vinculadas en {d.anio}{d.mes ? `-${d.mes}` : ''}.</Aviso>}
              <section aria-label="Resumen" className="grid grid-cols-2 gap-4 md:grid-cols-3 2xl:grid-cols-6">
                <TarjetaKpi icono={icono(ArrowLeftRight)} titulo="Facturado entre empresas" valor={soles(d.totales.facturado)} />
                <TarjetaKpi icono={icono(FileWarning)} titulo="Sin contrato" valor={String(d.totales.sin_contrato)} nota="operaciones" tonoValor={rojo(d.totales.sin_contrato)} />
                <TarjetaKpi icono={icono(FileWarning)} titulo="Sin evidencia de prestación" valor={String(d.totales.sin_evidencia)} nota="operaciones" tonoValor={rojo(d.totales.sin_evidencia)} />
                <TarjetaKpi icono={icono(ReceiptText)} titulo="Sin comprobante" valor={String(d.totales.sin_comprobante)} nota="operaciones" tonoValor={rojo(d.totales.sin_comprobante)} />
                <TarjetaKpi icono={icono(ArrowLeftRight)} titulo="Diferencias entre empresas" valor={soles(d.totales.diferencias)} nota="Prestadora frente a receptora" tonoValor={d.totales.diferencias > 1 ? 'error' : undefined} />
                <TarjetaKpi icono={icono(Wallet)} titulo="Pendiente de pago" valor={soles(d.totales.pendiente)} />
              </section>
              {d.sin_movimiento && d.sin_movimiento.cantidad > 0 && <Aviso tipo="info">{d.sin_movimiento.cantidad} factura(s) figuran como pagadas pero no se encuentra su comprobante en las transferencias internas de Tesorería: conciliar por referencia bancaria.</Aviso>}
              <Tarjeta titulo="Servicios internos: costo, precio y alternativa externa" subtitulo="Sin cotización externa el sistema no asume un precio de mercado.">
                <div className="overflow-x-auto">
                  <table className="w-full text-[13px]">
                    <thead className="text-left uppercase">
                      <tr><th className="px-4 py-2.5">Prestadora</th><th className="px-3 py-2.5">Receptora</th><th className="px-3 py-2.5">Servicio</th><th className="px-3 py-2.5 text-right">Oper.</th><th className="px-3 py-2.5 text-right">Costo real</th><th className="px-3 py-2.5 text-right">Precio facturado</th><th className="px-3 py-2.5 text-right">Margen</th><th className="px-3 py-2.5">Alternativa externa (S/)</th><th className="px-3 py-2.5">Interno frente a externo</th><th className="px-4 py-2.5">Hallazgos</th></tr>
                    </thead>
                    <tbody>
                      {d.grupos.map((g) => (
                        <tr key={g.clave} className="border-b border-slate-100 align-top">
                          <td className="px-4 py-2.5 font-semibold text-marino-950">{g.prestadora}</td>
                          <td className="px-3 py-2.5">{g.receptora}</td>
                          <td className="px-3 py-2.5">{g.servicio}</td>
                          <td className="px-3 py-2.5 text-right tabular-nums">{g.operaciones}</td>
                          <td className="px-3 py-2.5 text-right tabular-nums">{g.sin_costo > 0 ? <span className="text-slate-400">Incompleto ({g.sin_costo})</span> : importe(g.costo)}</td>
                          <td className="px-3 py-2.5 text-right tabular-nums">{importe(g.base)}</td>
                          <td className={cn('px-3 py-2.5 text-right tabular-nums', g.margen !== null && g.margen < 0 && 'text-error')}>{g.margen === null ? '—' : importe(g.margen)}</td>
                          <td className="px-3 py-2.5">
                            {puedeEditar
                              ? <input type="number" min="0" step="0.01" aria-label={`Alternativa externa ${g.servicio}`} placeholder="Cotización" className="h-9 w-28 rounded-lg border border-slate-200 px-2 text-xs" value={cotizando[g.clave] ?? (g.cotizacion ?? '')} onChange={(e) => setCotizando((c) => ({ ...c, [g.clave]: e.target.value }))} onBlur={() => guardarCotizacion(g)} />
                              : (g.cotizacion === null ? '—' : importe(g.cotizacion))}
                          </td>
                          <td className="px-3 py-2.5">
                            {g.cotizacion === null ? <span className="text-slate-400">Sin cotización</span>
                              : g.base > g.cotizacion ? <Insignia tono="alerta">Interno más caro en {importe(g.base - g.cotizacion)}</Insignia>
                              : <Insignia tono="exito">Interno más barato en {importe(g.cotizacion - g.base)}</Insignia>}
                          </td>
                          <td className="px-4 py-2.5 text-slate-600">{g.hallazgos.join(', ') || '—'}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </Tarjeta>
            </>
          )}
        </>
      )}
    </div>
  )
}

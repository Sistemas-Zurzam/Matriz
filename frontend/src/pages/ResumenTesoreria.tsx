import { useEffect, useState } from 'react'
import { Aviso } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

type Semaforo = 'Cubierto' | 'Ajustado' | 'Descubierto'
interface CxP { monto: number; cantidad: number; vencido: number; vencidas: number; sin_vencimiento: number; vinculadas_excluidas: number }
interface Horizonte { hasta: string; entradas: number; salidas: number; saldo_final: number; saldo_minimo: number; semaforo: Semaforo }
interface Resumen {
  hoy: string; grupo: boolean
  tarjetas: {
    liquidez: { total_soles: number; fecha: string; cuentas: number; sin_saldo: number; cierre_diario: { fecha: string; estado: string; total_soles: number } | null } | null
    deuda: { monto: number; cantidad: number; dolares: number } | null
    costo_financiero: { monto: number; sin_tasa: number } | null
    por_cobrar: CxP | null; por_pagar: CxP | null
    capital_trabajo: number | null
    cobertura: { semaforo: Semaforo; saldo_minimo: number } | null
    caja_minima: { piso: number; saldo_minimo: number; cruza: boolean; fecha_cruce: string | null; holgura: number } | null
    presupuesto: null
  }
  alertas: { nivel: 'alta' | 'media'; tipo: string; detalle: string }[]
  proyeccion: {
    saldo_inicial: number; horizontes: Record<string, Horizonte>; supuestos: string[]
    excluidas: { sin_fecha: number; dolares: number; cobros_vencidos: number }
    movimientos: { fecha: string; tipo: string; detalle: string; importe: number; empresa_id: number | null }[]
  } | null
  graficos: { periodos: string[]; periodo: string | null; egresos_por_categoria: { categoria: string; total: number }[]; saldo_mensual: { periodo: string; entradas: number; salidas: number; neto: number }[] } | null
}

const s = (n: number) => `S/ ${importe(n)}`
const fecha = (f: string) => f.split('-').reverse().join('/')
const COLOR: Record<Semaforo, string> = { Cubierto: 'bg-emerald-100 text-emerald-800', Ajustado: 'bg-amber-100 text-amber-800', Descubierto: 'bg-red-100 text-red-800' }

function Tarjeta({ titulo, valor, nota, aviso }: { titulo: string; valor: string; nota?: string; aviso?: string }) {
  return (
    <div className="rounded-[20px] border border-slate-100 bg-white p-5">
      <div className="text-sm text-slate-500">{titulo}</div>
      <div className="mt-1.5 text-2xl font-semibold tabular-nums">{valor}</div>
      {nota && <div className="text-xs text-slate-400">{nota}</div>}
      {aviso && <div className="mt-1 text-xs text-amber-700">{aviso}</div>}
    </div>
  )
}

function Barras({ datos, etiqueta }: { datos: { k: string; v: number }[]; etiqueta: string }) {
  const max = Math.max(1, ...datos.map((d) => d.v))
  return (
    <ul aria-label={etiqueta} className="space-y-2">
      {datos.map((d) => (
        <li key={d.k} className="grid grid-cols-[9rem_1fr_6rem] items-center gap-2 text-sm">
          <span className="truncate text-slate-600" title={d.k}>{d.k}</span>
          <span className="h-3 rounded bg-slate-100"><span className="block h-3 rounded bg-corp" style={{ width: `${(d.v / max) * 100}%` }} /></span>
          <span className="text-right tabular-nums">{importe(d.v)}</span>
        </li>
      ))}
    </ul>
  )
}

export default function ResumenTesoreria() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [periodo, setPeriodo] = useState('')
  const [horizonte, setHorizonte] = useState('30')
  const [d, setD] = useState<Resumen | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    const q = new URLSearchParams(); if (empresa) q.set('empresa_id', empresa); if (periodo) q.set('periodo', periodo)
    api<Resumen>(`/tesoreria/resumen?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, periodo])

  const t = d?.tarjetas
  const proy = d?.proyeccion
  const hz = proy?.horizontes[horizonte]
  const movs = proy && hz ? proy.movimientos.filter((m) => m.fecha <= hz.hasta) : []

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto">
          <div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div>
          <h1 className="text-2xl font-semibold">Resumen y flujo proyectado</h1>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2">
            <option value="">Todo el grupo</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}
          </select></label>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {d && t && (
        <>
          {d.grupo && <Aviso tipo="info">Vista de todo el grupo: las cuentas por cobrar y pagar entre vinculadas no se cuentan. Elija una empresa para verlas.</Aviso>}
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {t.liquidez && <Tarjeta titulo="Liquidez" valor={s(t.liquidez.total_soles)} nota={`Disponible al corte del ${fecha(t.liquidez.fecha)} (Bancos y caja, ${t.liquidez.cuentas} cuenta(s))${t.liquidez.cierre_diario ? ` · Último cierre diario: ${fecha(t.liquidez.cierre_diario.fecha)}, ${s(t.liquidez.cierre_diario.total_soles)}` : ''}`} aviso={t.liquidez.sin_saldo ? `${t.liquidez.sin_saldo} cuenta(s) sin disponible calculable` : undefined} />}
            {t.deuda && <Tarjeta titulo="Deuda financiera" valor={s(t.deuda.monto)} nota={`${t.deuda.cantidad} préstamo(s) vigentes${t.deuda.dolares ? ` · US$ ${importe(t.deuda.dolares)} aparte` : ''}`} />}
            {t.costo_financiero && <Tarjeta titulo="Costo financiero mensual" valor={s(t.costo_financiero.monto)} nota="Interés mensual de los préstamos con tasa" aviso={t.costo_financiero.sin_tasa ? `${t.costo_financiero.sin_tasa} préstamo(s) sin tasa no suman` : undefined} />}
            {t.por_cobrar && <Tarjeta titulo="Por cobrar" valor={s(t.por_cobrar.monto)} nota={`${t.por_cobrar.cantidad} documento(s) · vencido ${s(t.por_cobrar.vencido)}`} aviso={t.por_cobrar.sin_vencimiento ? `${t.por_cobrar.sin_vencimiento} sin fecha de vencimiento` : undefined} />}
            {t.por_pagar && <Tarjeta titulo="Por pagar" valor={s(t.por_pagar.monto)} nota={`${t.por_pagar.cantidad} documento(s) · vencido ${s(t.por_pagar.vencido)}`} aviso={t.por_pagar.sin_vencimiento ? `${t.por_pagar.sin_vencimiento} sin fecha de vencimiento` : undefined} />}
            {t.capital_trabajo !== null && <Tarjeta titulo="Capital de trabajo" valor={s(t.capital_trabajo)} nota="Liquidez + por cobrar − por pagar" />}
            {t.cobertura && (
              <div className="rounded-[20px] border border-slate-100 bg-white p-5">
                <div className="text-sm text-slate-500">Cobertura a 30 días</div>
                <div className="mt-2"><span className={cn('rounded-full px-3 py-1 text-sm font-semibold', COLOR[t.cobertura.semaforo])}>{t.cobertura.semaforo}</span></div>
                <div className="mt-2 text-xs text-slate-400">Saldo mínimo proyectado {s(t.cobertura.saldo_minimo)}</div>
                {t.caja_minima && <div className={cn('mt-1 text-xs', t.caja_minima.cruza ? 'font-semibold text-red-700' : 'text-slate-400')}>{t.caja_minima.cruza ? `Cruza la caja mínima de ${s(t.caja_minima.piso)} el ${t.caja_minima.fecha_cruce}` : `Holgura sobre la caja mínima de ${s(t.caja_minima.piso)}: ${s(t.caja_minima.holgura)}`}</div>}
              </div>
            )}
            <Tarjeta titulo="Ejecución del presupuesto" valor="—" nota="Pendiente de cargar el presupuesto 2027" />
          </div>

          <section className="rounded-xl border border-slate-100 bg-white p-4">
            <h2 className="mb-2 text-sm font-semibold text-slate-700">Alertas</h2>
            {d.alertas.length === 0 ? <p className="text-sm text-slate-500">Sin alertas con los datos registrados.</p> : (
              <ul className="space-y-1.5 text-sm">
                {d.alertas.map((a, i) => (
                  <li key={i} className="flex gap-2"><span className={cn('mt-0.5 h-fit shrink-0 rounded px-1.5 py-0.5 text-[11px] font-semibold uppercase', a.nivel === 'alta' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800')}>{a.nivel}</span><span><b>{a.tipo}.</b> {a.detalle}</span></li>
                ))}
              </ul>
            )}
          </section>

          {proy ? (
            <section className="rounded-xl border border-slate-100 bg-white p-4">
              <div className="mb-3 flex flex-wrap items-center gap-3">
                <h2 className="text-sm font-semibold text-slate-700">Flujo proyectado</h2>
                <span className="rounded bg-slate-100 px-2 py-0.5 text-[11px] font-semibold tracking-wide text-slate-600 uppercase">Proyección, no es dato real</span>
                <span className="text-xs text-slate-500">Saldo inicial {s(proy.saldo_inicial)}</span>
              </div>
              <div className="grid gap-3 sm:grid-cols-3">
                {Object.entries(proy.horizontes).map(([dias, h]) => (
                  <button key={dias} onClick={() => setHorizonte(dias)} aria-pressed={horizonte === dias}
                    className={cn('rounded-lg border p-3 text-left text-sm transition', horizonte === dias ? 'border-corp ring-1 ring-corp' : 'border-slate-200 hover:bg-slate-50')}>
                    <div className="flex items-center justify-between"><b>{dias} días</b><span className={cn('rounded-full px-2.5 py-0.5 text-xs font-semibold', COLOR[h.semaforo])}>{h.semaforo}</span></div>
                    <dl className="mt-2 grid grid-cols-2 gap-x-2 text-xs text-slate-600">
                      <dt>Entradas</dt><dd className="text-right tabular-nums">{importe(h.entradas)}</dd>
                      <dt>Salidas</dt><dd className="text-right tabular-nums">{importe(h.salidas)}</dd>
                      <dt>Saldo mínimo</dt><dd className="text-right tabular-nums">{importe(h.saldo_minimo)}</dd>
                      <dt className="font-semibold">Saldo final</dt><dd className="text-right font-semibold tabular-nums">{importe(h.saldo_final)}</dd>
                    </dl>
                  </button>
                ))}
              </div>
              <details className="mt-3 text-sm"><summary className="cursor-pointer font-medium text-corp">Supuestos y partidas que no entran</summary>
                <ul className="mt-2 list-disc space-y-1 pl-5 text-slate-600">{proy.supuestos.map((x) => <li key={x}>{x}</li>)}</ul>
                <p className="mt-2 text-xs text-slate-500">Fuera de la proyección: {proy.excluidas.cobros_vencidos} cobro(s) vencido(s), {proy.excluidas.sin_fecha} partida(s) sin fecha o importe, {proy.excluidas.dolares} en dólares.</p>
              </details>
              <details className="mt-2 text-sm"><summary className="cursor-pointer font-medium text-corp">Detalle de movimientos proyectados a {horizonte} días ({movs.length})</summary>
                <div className="mt-2 max-h-72 overflow-auto rounded border border-slate-200">
                  <table className="w-full text-xs">
                    <thead className="sticky top-0 bg-slate-50 text-left text-slate-500"><tr><th className="px-2 py-1.5">Fecha</th><th className="px-2 py-1.5">Tipo</th><th className="px-2 py-1.5">Detalle</th><th className="px-2 py-1.5 text-right">Importe (S/)</th></tr></thead>
                    <tbody>{movs.map((m, i) => (
                      <tr key={i} className="border-t border-slate-100"><td className="px-2 py-1.5">{fecha(m.fecha)}</td><td className="px-2 py-1.5">{m.tipo}</td><td className="px-2 py-1.5">{m.detalle}</td>
                        <td className={cn('px-2 py-1.5 text-right tabular-nums', m.importe < 0 ? 'text-red-700' : 'text-emerald-700')}>{importe(m.importe)}</td></tr>
                    ))}</tbody>
                  </table>
                </div>
              </details>
            </section>
          ) : (
            <Aviso tipo="info">El flujo proyectado necesita un cierre de caja registrado y permiso para ver préstamos, cobros y pagos y obligaciones laborales.</Aviso>
          )}

          {d.graficos && (
            <div className="grid gap-4 lg:grid-cols-2">
              <section className="rounded-xl border border-slate-100 bg-white p-4">
                <div className="mb-3 flex items-center justify-between"><h2 className="text-sm font-semibold text-slate-700">Egresos por categoría</h2>
                  <select aria-label="Periodo" value={d.graficos.periodo ?? ''} onChange={(e) => setPeriodo(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-2 py-1 text-xs">
                    {d.graficos.periodos.map((p) => <option key={p} value={p}>{p}</option>)}</select></div>
                {d.graficos.egresos_por_categoria.length ? <Barras etiqueta="Egresos por categoría" datos={d.graficos.egresos_por_categoria.map((x) => ({ k: x.categoria, v: x.total }))} /> : <p className="text-sm text-slate-500">Sin egresos registrados.</p>}
                <p className="mt-2 text-xs text-slate-400">No incluye transferencias internas.</p>
              </section>
              <section className="rounded-xl border border-slate-100 bg-white p-4">
                <h2 className="mb-3 text-sm font-semibold text-slate-700">Saldo de caja mensual (entradas − salidas)</h2>
                {d.graficos.saldo_mensual.length ? (
                  <ul aria-label="Saldo de caja mensual" className="space-y-3">
                    {d.graficos.saldo_mensual.map((x) => {
                      const m = Math.max(1, ...d.graficos!.saldo_mensual.flatMap((y) => [y.entradas, y.salidas]))
                      return (
                        <li key={x.periodo} className="text-sm">
                          <div className="flex justify-between"><span className="text-slate-600">{x.periodo}</span><span className={x.neto < 0 ? 'font-semibold text-red-700' : 'font-semibold text-emerald-700'}>Neto {x.neto < 0 ? '−' : ''}{importe(Math.abs(x.neto))}</span></div>
                          <div className="mt-1 grid grid-cols-[4.5rem_1fr_6rem] items-center gap-2 text-xs"><span className="text-slate-500">Entradas</span><span className="h-2.5 rounded bg-slate-100"><span className="block h-2.5 rounded bg-emerald-500" style={{ width: `${(x.entradas / m) * 100}%` }} /></span><span className="text-right tabular-nums">{importe(x.entradas)}</span></div>
                          <div className="mt-0.5 grid grid-cols-[4.5rem_1fr_6rem] items-center gap-2 text-xs"><span className="text-slate-500">Salidas</span><span className="h-2.5 rounded bg-slate-100"><span className="block h-2.5 rounded bg-red-400" style={{ width: `${(x.salidas / m) * 100}%` }} /></span><span className="text-right tabular-nums">{importe(x.salidas)}</span></div>
                        </li>
                      )
                    })}
                  </ul>
                ) : <p className="text-sm text-slate-500">Sin ingresos y egresos registrados.</p>}
              </section>
            </div>
          )}
        </>
      )}
    </div>
  )
}

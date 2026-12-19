import { useEffect, useState } from 'react'
import { Aviso } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Evento { fecha: string; tipo: string; detalle: string; importe: number; moneda: string; empresa: string | null }
interface Dia { fecha: string; entradas: number; salidas: number; eventos: Evento[] }
interface Datos { periodo: string; hoy: string; dias: Dia[]; totales: { cobros: number; pagos: number; cuotas: number; obligaciones: number }; en_dolares: number; nota: string }

const COLOR: Record<string, string> = { Cobro: 'bg-emerald-100 text-emerald-800', Pago: 'bg-red-100 text-red-800', Cuota: 'bg-amber-100 text-amber-800', 'Obligación laboral': 'bg-violet-100 text-violet-800' }
const SEMANA = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom']

export default function Calendario() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [periodo, setPeriodo] = useState(new Date().toLocaleDateString('en-CA').slice(0, 7))
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  const [sel, setSel] = useState<string | null>(null)

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    const q = new URLSearchParams({ periodo, ...(empresa ? { empresa_id: empresa } : {}) })
    api<Datos>(`/tesoreria/calendario?${q}`).then((r) => { setD(r); setError(''); setSel(null) }).catch((e: Error) => setError(e.message))
  }, [empresa, periodo])

  const porDia = new Map((d?.dias ?? []).map((x) => [x.fecha, x]))
  const [a, m] = periodo.split('-').map(Number)
  const nDias = new Date(a, m, 0).getDate()
  const vacios = (new Date(a, m - 1, 1).getDay() + 6) % 7
  const celdas = [...Array(vacios).fill(null), ...Array.from({ length: nDias }, (_, i) => `${periodo}-${String(i + 1).padStart(2, '0')}`)]
  const lista = sel ? (porDia.get(sel)?.eventos ?? []) : (d?.dias.flatMap((x) => x.eventos) ?? [])

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto"><div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div><h1 className="text-2xl font-semibold">Calendario de vencimientos</h1>
          <p className="text-sm text-slate-500">Cobros, pagos, cuotas de préstamos y obligaciones laborales del mes, en una sola vista.</p></div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todas</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Mes</span><input type="month" value={periodo} onChange={(e) => e.target.value && setPeriodo(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2" /></label>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {d && (
        <>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {([['Cobros', d.totales.cobros], ['Pagos a proveedores', d.totales.pagos], ['Cuotas de préstamos', d.totales.cuotas], ['Obligaciones laborales', d.totales.obligaciones]] as const).map(([t, v]) => (
              <div key={t} className="rounded-[20px] border border-slate-100 bg-white p-5"><div className="text-xs font-semibold tracking-wide text-slate-500 uppercase">{t}</div><div className="mt-1 text-xl font-semibold tabular-nums">S/ {importe(v)}</div></div>
            ))}
          </div>
          <div className="grid grid-cols-7 gap-1 rounded-xl border border-slate-100 bg-white p-2" role="grid" aria-label="Calendario del mes">
            {SEMANA.map((x) => <div key={x} className="px-1 py-1 text-center text-xs font-semibold text-slate-500">{x}</div>)}
            {celdas.map((f, i) => {
              if (!f) return <div key={`v${i}`} />
              const x = porDia.get(f)
              return (
                <button key={f} type="button" aria-label={`Día ${f}`} onClick={() => setSel(sel === f ? null : f)}
                  className={cn('min-h-20 rounded-md border p-1.5 text-left text-xs', sel === f ? 'border-corp bg-blue-50' : 'border-slate-100 hover:bg-slate-50', f === d.hoy && 'ring-1 ring-corp')}>
                  <div className="font-semibold text-slate-700">{Number(f.slice(8))}</div>
                  {x && <div className="mt-1 space-y-0.5 tabular-nums">
                    {x.entradas > 0 && <div className="text-emerald-700">+{importe(x.entradas)}</div>}
                    {x.salidas > 0 && <div className="text-red-700">−{importe(x.salidas)}</div>}
                    <div className="text-slate-400">{x.eventos.length} venc.</div>
                  </div>}
                </button>
              )
            })}
          </div>
          <section className="rounded-xl border border-slate-100 bg-white">
            <h2 className="px-4 pt-3 text-sm font-semibold text-slate-700">{sel ? `Vencimientos del ${sel.split('-').reverse().join('/')}` : 'Todos los vencimientos del mes'} ({lista.length})</h2>
            <div className="max-h-96 overflow-auto p-2">
              <table className="w-full text-sm">
                <thead className="text-left text-xs text-slate-500 uppercase"><tr><th className="px-3 py-1.5">Fecha</th><th className="px-3 py-1.5">Tipo</th><th className="px-3 py-1.5">Detalle</th><th className="px-3 py-1.5">Empresa</th><th className="px-3 py-1.5 text-right">Importe</th></tr></thead>
                <tbody>
                  {lista.map((e, i) => (
                    <tr key={i} className="border-t border-slate-100"><td className="px-3 py-1.5">{e.fecha.split('-').reverse().join('/')}</td>
                      <td className="px-3 py-1.5"><span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold', COLOR[e.tipo])}>{e.tipo}</span></td>
                      <td className="px-3 py-1.5">{e.detalle}</td><td className="px-3 py-1.5 text-slate-500">{e.empresa}</td>
                      <td className="px-3 py-1.5 text-right tabular-nums">{e.moneda === 'PEN' ? 'S/' : e.moneda} {importe(e.importe)}</td></tr>
                  ))}
                  {lista.length === 0 && <tr><td colSpan={5} className="px-3 py-6 text-center text-slate-500">Sin vencimientos.</td></tr>}
                </tbody>
              </table>
            </div>
          </section>
          <p className="text-xs text-slate-500">{d.nota}{d.en_dolares > 0 && ` Hay ${d.en_dolares} partida(s) en dólares fuera de los totales.`}</p>
        </>
      )}
    </div>
  )
}

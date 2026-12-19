import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Spinner } from '@/components/Cargando'
import { BotonesExportar, EncabezadoImpresion } from '@/components/Exportar'
import { soles } from '@/components/EstadoContable'
import { Aviso, Boton } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { cn } from '@/lib/utils'

interface Cruce { clave: string; nombre: string; contable: number | null; tesoreria: number | null; diferencia: number | null; estado: string; nota: string | null }
interface Datos { fecha: string | null; cortes: string[]; sin_acceso: boolean; empresas: { id: number; nombre: string; cruces: Cruce[] }[] }

const COLOR: Record<string, string> = { Coincide: 'bg-emerald-100 text-emerald-800', Difiere: 'bg-red-100 text-red-800' }
const fecha = (f: string) => f.split('-').reverse().join('/')
const monto = (n: number | null) => (n === null ? '—' : soles(n))

export default function CrucesTesoreria() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [corte, setCorte] = useState('')
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  const cargar = useCallback(() => {
    const q = new URLSearchParams({ ...(corte ? { fecha: corte } : {}), ...(empresa ? { empresa_id: empresa } : {}) })
    api<Datos>(`/contabilidad/cruces?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, corte])
  useEffect(() => { setD(null); cargar() }, [cargar])

  const abrirAlerta = async (empresaId: number, cruce: string) => {
    setError(''); setOk('')
    try { await api('/contabilidad/cruces/alerta', { method: 'POST', body: JSON.stringify({ empresa_id: empresaId, fecha: d?.fecha, cruce }) }); setOk('Alerta abierta en Alertas y planes de acción.') } catch (e) { setError((e as Error).message) }
  }

  return (
    <div className="space-y-5">
      <EncabezadoImpresion titulo="Cruce con Tesorería" detalle={`Balance ${d?.fecha ? `al ${fecha(d.fecha)}` : ''}${empresa ? ` · ${empresas.find((e) => String(e.id) === empresa)?.razon_social ?? ''}` : ' · Todas las empresas'}`} />
      <header className="flex flex-wrap items-end gap-3 print:hidden">
        <div className="mr-auto">
          <div className="text-[11px] font-semibold tracking-widest text-corp uppercase">Contabilidad</div>
          <h1 className="text-2xl font-semibold">Cruce con Tesorería</h1>
          <p className="text-sm text-slate-500">Compara el balance contable con Bancos y caja, Por cobrar y pagar y Préstamos. Una diferencia mayor a S/ 1 indica que las dos áreas no registran lo mismo.</p>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select aria-label="Empresa" value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2"><option value="">Todas</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Fecha de corte</span>
          <select aria-label="Fecha de corte" value={corte || d?.fecha || ''} onChange={(e) => setCorte(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2">{(d?.cortes ?? []).map((c) => <option key={c} value={c}>{fecha(c)}</option>)}</select></label>
        <BotonesExportar excel={`/contabilidad/exportar/cruces?${new URLSearchParams({ ...(corte || d?.fecha ? { fecha: corte || d?.fecha || '' } : {}), ...(empresa ? { empresa_id: empresa } : {}) })}`} archivo={`cruce-tesoreria-${corte || d?.fecha || ''}.xlsx`} onError={setError} />
      </header>
      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}
      {!d && !error && <Spinner />}
      {d?.sin_acceso && <Aviso tipo="info">Su perfil no puede ver los registros de Tesorería, por eso no se muestran los cruces.</Aviso>}
      {d && !d.fecha && <Aviso tipo="info">Aún no hay balances registrados. Cárguelos en el <Link to="/r/contab-balances" className="underline">Registro de balance</Link>.</Aviso>}
      <div className="space-y-4" data-testid="cruces">
        {d?.empresas.map((e) => (
          <section key={e.id} aria-label={e.nombre} className="overflow-x-auto rounded-xl border border-slate-200 bg-white p-4">
            <h2 className="mb-2 font-semibold">{e.nombre}</h2>
            <table className="w-full text-sm">
              <thead><tr className="text-left text-xs text-slate-500 uppercase"><th className="p-2">Cruce</th><th className="p-2 text-right">Contabilidad</th><th className="p-2 text-right">Tesorería</th><th className="p-2 text-right">Diferencia</th><th className="p-2">Resultado</th><th /></tr></thead>
              <tbody>
                {e.cruces.map((c) => (
                  <tr key={c.clave} className="border-t border-slate-100 align-top">
                    <td className="p-2">{c.nombre}{c.nota && <div className="text-xs text-slate-500">{c.nota}</div>}</td>
                    <td className="p-2 text-right tabular-nums">{monto(c.contable)}</td>
                    <td className="p-2 text-right tabular-nums">{monto(c.tesoreria)}</td>
                    <td className={cn('p-2 text-right tabular-nums', c.estado === 'Difiere' && 'font-semibold text-red-700')}>{monto(c.diferencia)}</td>
                    <td className="p-2"><span className={cn('rounded-full px-2 py-0.5 text-xs font-semibold', COLOR[c.estado] ?? 'bg-slate-100 text-slate-600')}>{c.estado}</span></td>
                    <td className="p-2 text-right">{c.estado === 'Difiere' && <Boton variante="borde" onClick={() => void abrirAlerta(e.id, c.clave)}>Abrir alerta</Boton>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </section>
        ))}
      </div>
    </div>
  )
}

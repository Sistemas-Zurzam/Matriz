import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Spinner } from '@/components/Cargando'
import { BotonesExportar, EncabezadoImpresion } from '@/components/Exportar'
import { EtiquetaEstado, soles, type EstadoContable } from '@/components/EstadoContable'
import { Aviso } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { cn } from '@/lib/utils'

interface Fila { activo: number; pasivo: number; patrimonio: number; cuadre: number; endeudamiento: number | null; estado: EstadoContable }
interface Datos {
  fecha: string | null
  cortes: string[]
  columnas: (Fila & { id: number; nombre: string })[]
  eliminaciones: { activo: number; pasivo: number } | null
  grupo: Fila | null
  avisos: string[]
}

const pct = new Intl.NumberFormat('es-PE', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const fecha = (f: string) => f.split('-').reverse().join('/')

function Fila({ nombre, f, resaltar }: { nombre: string; f: Fila; resaltar?: boolean }) {
  const sin = f.estado === 'Sin datos'
  return (
    <tr className={cn('border-t border-slate-100', resaltar && 'bg-slate-50 font-semibold')}>
      <td className="p-2">{nombre}</td>
      <td className="p-2 text-right tabular-nums">{soles(f.activo)}</td>
      <td className="p-2 text-right tabular-nums">{soles(f.pasivo)}</td>
      <td className="p-2 text-right tabular-nums">{soles(f.patrimonio)}</td>
      <td className={cn('p-2 text-right tabular-nums', !sin && Math.abs(f.cuadre) > 0.5 && 'font-semibold text-red-700')}>{soles(f.cuadre)}</td>
      <td className="p-2 text-right tabular-nums">{f.endeudamiento === null ? '—' : `${pct.format(f.endeudamiento)} %`}</td>
      <td className="p-2"><EtiquetaEstado e={f.estado} /></td>
    </tr>
  )
}

export default function SituacionFinanciera() {
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [corte, setCorte] = useState('')
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')

  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => {
    setD(null)
    const q = new URLSearchParams({ ...(corte ? { fecha: corte } : {}), ...(empresa ? { empresa_id: empresa } : {}) })
    api<Datos>(`/contabilidad/situacion-financiera?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [empresa, corte])

  return (
    <div className="space-y-5">
      <EncabezadoImpresion titulo="Situación financiera" detalle={`${d?.fecha ? `Al ${fecha(d.fecha)}` : ''}${empresa ? ` · ${empresas.find((e) => String(e.id) === empresa)?.razon_social ?? ''}` : ' · Todo el grupo'}`} />
      <header className="flex flex-wrap items-end gap-3 print:hidden">
        <div className="mr-auto">
          <div className="text-[11px] font-semibold tracking-widest text-corp uppercase">Contabilidad</div>
          <h1 className="text-2xl font-semibold">Situación financiera</h1>
          <p className="text-sm text-slate-500">Activo, pasivo y patrimonio por empresa. El cuadre (activo − pasivo − patrimonio) debe ser cero. En el grupo se quitan las cuentas por cobrar y por pagar entre vinculadas.</p>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select aria-label="Empresa" value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2"><option value="">Todo el grupo</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Fecha de corte</span>
          <select aria-label="Fecha de corte" value={corte || d?.fecha || ''} onChange={(e) => setCorte(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2">{(d?.cortes ?? []).map((c) => <option key={c} value={c}>{fecha(c)}</option>)}</select></label>
        <BotonesExportar excel={`/contabilidad/exportar/situacion-financiera?${new URLSearchParams({ ...(corte || d?.fecha ? { fecha: corte || d?.fecha || '' } : {}), ...(empresa ? { empresa_id: empresa } : {}) })}`} archivo={`situacion-financiera-${corte || d?.fecha || ''}.xlsx`} onError={setError} />
      </header>
      {error && <Aviso>{error}</Aviso>}
      {!d && !error && <Spinner />}
      {d && !d.fecha && <Aviso tipo="info">Aún no hay balances registrados. Cárguelos en el <Link to="/r/contab-balances" className="underline">Registro de balance</Link> o desde la hoja C_Balance del Excel.</Aviso>}
      {d && d.fecha && (
        <>
          {d.avisos.map((a) => <Aviso key={a} tipo="info">{a}</Aviso>)}
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white p-4">
            <h2 className="mb-3 font-semibold">Estado de situación financiera al {fecha(d.fecha)}</h2>
            <table className="w-full text-sm" data-testid="situacion-financiera">
              <thead><tr className="text-left text-xs text-slate-500 uppercase"><th className="p-2">Empresa</th><th className="p-2 text-right">Activo</th><th className="p-2 text-right">Pasivo</th><th className="p-2 text-right">Patrimonio</th><th className="p-2 text-right normal-case">Cuadre (A − P − Pt)</th><th className="p-2 text-right normal-case">Endeudamiento (P ÷ A)</th><th className="p-2">Estado</th></tr></thead>
              <tbody>
                {d.columnas.map((c) => <Fila key={c.id} nombre={c.nombre} f={c} />)}
                {d.eliminaciones && (
                  <tr className="border-t border-slate-100 text-slate-600">
                    <td className="p-2">Eliminaciones (saldos entre vinculadas)</td>
                    <td className="p-2 text-right tabular-nums">{soles(d.eliminaciones.activo)}</td><td className="p-2 text-right tabular-nums">{soles(d.eliminaciones.pasivo)}</td><td className="p-2" colSpan={4} />
                  </tr>
                )}
                {d.grupo && <Fila nombre="Grupo (gerencial, sin saldos entre vinculadas)" f={d.grupo} resaltar />}
              </tbody>
            </table>
            <p className="mt-3 text-xs text-slate-500">En la fila del grupo se eliminan cuentas por cobrar y pagar entre vinculadas. Si el cuadre no es cero, falta conciliar los saldos internos. Salen del <Link to="/r/contab-balances" className="text-corp underline">Registro de balance</Link>.</p>
          </div>
        </>
      )}
    </div>
  )
}

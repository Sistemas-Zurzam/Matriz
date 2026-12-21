import { Gavel, Scale, ShieldAlert, Wallet } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Filtro, Insignia, Tarjeta, TarjetaKpi } from '@/components/rentabilidad'
import { Aviso, EncabezadoPagina, Pestanas } from '@/components/ui'
import { RegistrosTabla } from '@/pages/Registros'
import { api } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'

interface Plazo { id: number; codigo: string; empresa: string; tipo: string; plazo: string; dias: number; actuacion: string | null; impacto: number | null }
interface Checklist {
  empresas: { id: number; nombre: string }[]; respuestas_posibles: string[]
  requisitos: { requisito: string; respuestas: Record<string, string> }[]
}
interface Datos { abiertos: number; impacto: number; sin_impacto: number; provisionado: number; sin_evaluar: number; plazos: Plazo[]; checklist: Checklist }

type Pestana = 'expedientes' | 'plazos' | 'checklist'
const PESTANAS: { clave: Pestana; texto: string }[] = [
  { clave: 'expedientes', texto: 'Expedientes' }, { clave: 'plazos', texto: 'Plazos y alertas' }, { clave: 'checklist', texto: 'Checklist de cumplimiento' },
]
const soles = (n: number) => `S/ ${importe(n)}`
const fecha = (f: string) => f.split('-').reverse().join('/')
const tonoDe = (r: string) => (r === 'Cumple' ? 'exito' : r === 'No cumple' ? 'error' : r === 'Por revisar' || r === 'No aplica' ? 'neutro' : 'alerta') as 'exito' | 'error' | 'neutro' | 'alerta'

function alertaDe(dias: number) {
  if (dias < 0) return <Insignia tono="error" punto>Vencido hace {-dias} {-dias === 1 ? 'día' : 'días'}</Insignia>
  if (dias <= 7) return <Insignia tono="alerta" punto>{dias === 0 ? 'Vence hoy' : `Vence en ${dias} ${dias === 1 ? 'día' : 'días'}`}</Insignia>
  return <Insignia tono="neutro" punto>Vence en {dias} días</Insignia>
}

/** Legal y contingencias: expedientes, plazos y el checklist de cumplimiento. Probabilidad, impacto y cumplimiento los fija el profesional. */
export default function Legal() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const pestana: Pestana = PESTANAS.find((p) => p.clave === params.get('pestana'))?.clave ?? 'expedientes'
  const [empresa, setEmpresa] = useState('')
  const [d, setD] = useState<Datos | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const puedeEditar = (user?.permisos?.legal ?? []).includes('editar')

  const cargar = () => {
    const q = new URLSearchParams(); if (empresa) q.set('empresa_id', empresa)
    setCargando(true)
    api<Datos>(`/legal/resumen?${q}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message)).finally(() => setCargando(false))
  }
  useEffect(cargar, [empresa]) // eslint-disable-line react-hooks/exhaustive-deps

  const responder = (empresaId: number, requisito: string, respuesta: string) => {
    api('/legal/checklist', { method: 'PUT', body: JSON.stringify({ empresa_id: empresaId, requisito, respuesta }) })
      .then(() => setD((x) => x && { ...x, checklist: { ...x.checklist, requisitos: x.checklist.requisitos.map((r) => (r.requisito === requisito ? { ...r, respuestas: { ...r.respuestas, [empresaId]: respuesta } } : r)) } }))
      .catch((e: Error) => setError(e.message))
  }
  const icono = (I: typeof Gavel) => <I size={18} className="text-azul-600" aria-hidden />
  const filtro = d && (
    <div className="filtros-movil flex flex-wrap items-center gap-2.5">
      <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={empresa} onChange={setEmpresa} opciones={[{ valor: '', texto: 'Todas' }, ...d.checklist.empresas.map((e) => ({ valor: String(e.id), texto: e.nombre }))]} />
    </div>
  )

  return (
    <div className={cn('flex flex-col gap-6 transition-opacity', cargando && 'opacity-60')} aria-busy={cargando}>
      <EncabezadoPagina eyebrow="Cumplimiento" titulo="Legal y contingencias" subtitulo="Expedientes, plazos y cumplimiento por empresa. La probabilidad, el impacto y el cumplimiento los determina el abogado: el sistema no los califica." />
      <Pestanas etiqueta="Secciones" valor={pestana} onChange={(p) => setParams(p === 'expedientes' ? {} : { pestana: p }, { replace: true })} opciones={PESTANAS.map((p) => [p.clave, p.texto])} />
      {error && <Aviso>{error}</Aviso>}

      {pestana === 'expedientes' && d && (
        <>
          <section aria-label="Resumen" className="grid grid-cols-2 gap-4 md:grid-cols-4">
            <TarjetaKpi icono={icono(Gavel)} titulo="Expedientes abiertos" valor={String(d.abiertos)} />
            <TarjetaKpi icono={icono(Scale)} titulo="Impacto económico estimado" valor={soles(d.impacto)} nota="Evaluado por el profesional" aviso={d.sin_impacto > 0 ? `${d.sin_impacto} expediente(s) sin impacto estimado` : undefined} />
            <TarjetaKpi icono={icono(Wallet)} titulo="Provisionado" valor={soles(d.provisionado)} />
            <TarjetaKpi icono={icono(ShieldAlert)} titulo="Sin evaluar" valor={String(d.sin_evaluar)} nota="Probabilidad pendiente" tonoValor={d.sin_evaluar > 0 ? 'error' : undefined} />
          </section>
          <RegistrosTabla recurso="legal" incrustada />
        </>
      )}

      {pestana === 'plazos' && d && (
        <>
          {filtro}
          <Tarjeta titulo="Plazos legales" subtitulo="Expedientes sin cerrar con plazo vencido o dentro de los próximos 60 días.">
            <div className="overflow-x-auto">
              <table className="w-full text-[13px]">
                <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Plazo</th><th className="px-3 py-2.5">Expediente</th><th className="px-3 py-2.5">Empresa</th><th className="px-3 py-2.5">Próxima actuación</th><th className="px-3 py-2.5 text-right">Impacto</th><th className="px-4 py-2.5">Alerta</th></tr></thead>
                <tbody>
                  {d.plazos.map((p) => (
                    <tr key={p.id} className="border-b border-slate-100">
                      <td className="px-4 py-2.5 tabular-nums">{fecha(p.plazo)}</td>
                      <td className="px-3 py-2.5"><b className="text-marino-950">{p.codigo}</b> · {p.tipo}</td>
                      <td className="px-3 py-2.5">{p.empresa}</td>
                      <td className="px-3 py-2.5">{p.actuacion ?? '—'}</td>
                      <td className="px-3 py-2.5 text-right tabular-nums">{p.impacto === null ? 'Por evaluar' : importe(p.impacto)}</td>
                      <td className="px-4 py-2.5">{alertaDe(p.dias)}</td>
                    </tr>
                  ))}
                  {d.plazos.length === 0 && <tr><td colSpan={6} className="px-4 py-6 text-center text-slate-400">No hay plazos legales próximos ni vencidos.</td></tr>}
                </tbody>
              </table>
            </div>
          </Tarjeta>
        </>
      )}

      {pestana === 'checklist' && d && (
        <>
          {filtro}
          <Aviso tipo="info">Lista de control. El contenido y cada respuesta deben ser validados por el abogado; el sistema no califica el cumplimiento por sí mismo.{puedeEditar ? '' : ' Su perfil solo puede consultarla.'}</Aviso>
          <Tarjeta titulo="Checklist de cumplimiento laboral y legal por empresa">
            <div className="overflow-x-auto">
              <table className="w-full text-[13px]">
                <thead className="text-left uppercase"><tr><th className="px-4 py-2.5">Requisito</th>{d.checklist.empresas.map((e) => <th key={e.id} className="px-3 py-2.5">{e.nombre}</th>)}</tr></thead>
                <tbody>
                  {d.checklist.requisitos.map((r) => (
                    <tr key={r.requisito} className="border-b border-slate-100">
                      <td className="min-w-56 px-4 py-2.5 text-marino-950">{r.requisito}</td>
                      {d.checklist.empresas.map((e) => {
                        const v = r.respuestas[e.id] ?? 'Por revisar'
                        return (
                          <td key={e.id} className="px-3 py-2.5">
                            {puedeEditar
                              ? <select aria-label={`${r.requisito} · ${e.nombre}`} value={v} onChange={(ev) => responder(e.id, r.requisito, ev.target.value)} className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs">{d.checklist.respuestas_posibles.map((o) => <option key={o}>{o}</option>)}</select>
                              : <Insignia tono={tonoDe(v)} punto>{v}</Insignia>}
                          </td>
                        )
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Tarjeta>
        </>
      )}
    </div>
  )
}

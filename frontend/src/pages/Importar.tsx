import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api, type Lote, type ResultadoCarga } from '@/lib/api'

export default function Importar() {
  const { user } = useAuth()
  const [archivo, setArchivo] = useState<File | null>(null)
  const [revision, setRevision] = useState<ResultadoCarga | null>(null)
  const [final, setFinal] = useState<ResultadoCarga | null>(null)
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState(false)
  const [lotes, setLotes] = useState<Lote[]>([])

  const cargarLotes = useCallback(() => { api<Lote[]>('/importaciones').then(setLotes).catch(() => undefined) }, [])
  useEffect(() => { cargarLotes() }, [cargarLotes])

  async function enviar(simular: boolean) {
    if (!archivo) return
    setError(''); setOcupado(true)
    const fd = new FormData()
    fd.append('archivo', archivo)
    fd.append('simular', simular ? '1' : '0')
    try {
      const r = await api<ResultadoCarga>('/importaciones', { method: 'POST', body: fd })
      if (simular) { setRevision(r); setFinal(null) } else { setFinal(r); setRevision(null); setArchivo(null); cargarLotes() }
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo procesar el archivo')
    } finally { setOcupado(false) }
  }

  async function revertir(l: Lote) {
    if (!confirm(`¿Revertir la carga «${l.archivo}»? Se eliminarán los registros que creó.`)) return
    setError('')
    try { await api(`/importaciones/${l.id}/revertir`, { method: 'POST' }); cargarLotes() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo revertir') }
  }

  const r = revision ?? final
  return (
    <div className="space-y-6">
      <EncabezadoPagina eyebrow="Administración · Importación" titulo="Cargar desde Excel" subtitulo="Lo que se sube en Excel: primero se revisa y solo si no hay errores se carga." />
      <Aviso tipo="info">
        Use la plantilla «Zurzam Matriz Maestra 2027» (encabezados en la fila 7, datos desde la fila 8). Primero se <b>revisa</b> el archivo sin guardar nada;
        si hay un solo error no se carga nada y se indica la fila. {user?.role !== 'gerencia' && 'Solo se cargan las hojas de su área; las demás se omiten.'}
      </Aviso>
      {error && <Aviso>{error}</Aviso>}

      <div className="flex flex-wrap items-center gap-3 rounded-[20px] border border-slate-100 bg-white p-4">
        <input type="file" accept=".xlsx" aria-label="Archivo Excel" onChange={(e) => { setArchivo(e.target.files?.[0] ?? null); setRevision(null); setFinal(null) }} />
        <Boton variante="borde" disabled={!archivo || ocupado} onClick={() => void enviar(true)}>{ocupado ? 'Procesando…' : '1. Revisar archivo'}</Boton>
        <Boton disabled={!archivo || ocupado || !revision?.ok || revision.total_creadas === 0} onClick={() => void enviar(false)}>2. Importar</Boton>
      </div>

      {r && (
        <div className="space-y-3">
          {r.ok
            ? <Aviso tipo="ok">{r.simulacion ? `Revisión correcta: se cargarían ${r.total_creadas} registro(s). Todavía no se guardó nada.` : `Carga completada: ${r.total_creadas} registro(s) guardados.`}</Aviso>
            : <Aviso>Se encontraron {r.total_errores} error(es). No se guardó nada. Corrija el Excel y vuelva a revisar.</Aviso>}
          <div className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white">
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-left text-slate-600"><tr><th className="p-3">Hoja</th><th className="p-3">Resultado</th><th className="p-3">Registros</th><th className="p-3">Errores</th></tr></thead>
              <tbody>
                {r.hojas.map((h) => (
                  <tr key={h.hoja} className="border-t border-slate-100 align-top">
                    <td className="p-3 font-medium">{h.hoja}</td>
                    <td className="p-3">{h.omitida ? <span className="text-slate-500">{h.omitida}</span> : h.total_errores ? <span className="text-red-700">Con errores</span> : <span className="text-emerald-700">Correcta</span>}</td>
                    <td className="p-3">{h.creadas}</td>
                    <td className="p-3">
                      {h.errores.length > 0 && (
                        <ul className="space-y-1 text-red-800">
                          {h.errores.map((e) => <li key={e.fila}><b>Fila {e.fila}:</b> {e.mensajes.join(' ')}</li>)}
                          {h.total_errores > h.errores.length && <li>… y {h.total_errores - h.errores.length} más.</li>}
                        </ul>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      <div>
        <h2 className="mb-2 font-semibold">Cargas anteriores</h2>
        <div className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white">
          <table className="w-full text-sm">
            <thead className="bg-slate-50 text-left text-slate-600"><tr><th className="p-3">Fecha</th><th className="p-3">Archivo</th><th className="p-3">Por</th><th className="p-3">Registros</th><th className="p-3" /></tr></thead>
            <tbody>
              {lotes.map((l) => (
                <tr key={l.id} className="border-t border-slate-100">
                  <td className="p-3 whitespace-nowrap">{new Date(l.created_at).toLocaleString('es-PE')}</td>
                  <td className="p-3">{l.archivo}</td>
                  <td className="p-3">{l.user?.name ?? '—'}</td>
                  <td className="p-3">{Object.values(l.resumen).reduce((a, b) => a + b, 0)}</td>
                  <td className="p-3">{l.revertida_at ? <span className="text-slate-500">Revertida</span> : <Boton variante="peligro" onClick={() => void revertir(l)}>Revertir</Boton>}</td>
                </tr>
              ))}
              {lotes.length === 0 && <tr><td colSpan={5} className="p-6 text-center text-slate-400">Sin cargas todavía</td></tr>}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}

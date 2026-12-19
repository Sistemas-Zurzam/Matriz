import { CheckCircle2, Circle, Lock, LockOpen } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Spinner } from '@/components/Cargando'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api } from '@/lib/api'
import { cn } from '@/lib/utils'

interface Fila {
  empresa_id: number; nombre: string; cerrado: boolean; cerrado_por: string | null; cerrado_en: string | null
  reaperturas: number; ultimo_motivo: string | null; reabierto_por: string | null
  condiciones: { texto: string; cumple: boolean }[]; puede_cerrar: boolean
}
interface Datos { periodo: string; puede_gestionar: boolean; empresas: Fila[] }

const mesActual = () => new Date().toISOString().slice(0, 7)
const hora = (f: string) => new Date(f).toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })

export default function CierreContable() {
  const { user } = useAuth()
  const [periodo, setPeriodo] = useState(mesActual())
  const [d, setD] = useState<Datos | null>(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [reabrir, setReabrir] = useState<Fila | null>(null)
  const [motivo, setMotivo] = useState('')

  const cargar = useCallback(() => {
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(periodo)) return
    api<Datos>(`/contabilidad/cierres?periodo=${periodo}`).then((r) => { setD(r); setError('') }).catch((e: Error) => setError(e.message))
  }, [periodo])
  useEffect(() => { setD(null); cargar() }, [cargar])

  const enviar = async (url: string, cuerpo: object, mensaje: string) => {
    setError(''); setOk('')
    try { await api(url, { method: 'POST', body: JSON.stringify(cuerpo) }); setOk(mensaje); cargar() } catch (e) { setError((e as Error).message) }
  }

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto">
          <div className="text-[11px] font-semibold tracking-widest text-corp uppercase">Contabilidad</div>
          <h1 className="text-2xl font-semibold">Cierre mensual</h1>
          <p className="text-sm text-slate-500">Al cerrar un mes, sus resultados y balances quedan en Cerrado: no se editan ni se agregan otros. Reabrirlo exige el motivo y queda en la bitácora.</p>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Mes</span>
          <input aria-label="Mes" type="month" value={periodo} onChange={(e) => setPeriodo(e.target.value)} className="rounded-md border border-slate-300 bg-white px-3 py-2" /></label>
      </header>
      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}
      {!d && !error && <Spinner />}
      <div className="grid gap-4 md:grid-cols-2" data-testid="cierres">
        {d?.empresas.map((e) => (
          <section key={e.empresa_id} className="rounded-xl border border-slate-200 bg-white p-4" aria-label={e.nombre}>
            <div className="mb-2 flex items-center gap-2">
              <h2 className="mr-auto font-semibold">{e.nombre}</h2>
              <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold', e.cerrado ? 'bg-slate-800 text-white' : 'bg-amber-100 text-amber-800')}>
                {e.cerrado ? <Lock className="size-3" aria-hidden /> : <LockOpen className="size-3" aria-hidden />}{e.cerrado ? 'Cerrado' : 'Abierto'}
              </span>
            </div>
            {!e.cerrado && !e.condiciones[0].cumple && !e.condiciones[2].cumple ? (
              <p className="rounded-md bg-slate-50 p-3 text-sm text-slate-500">Sin información cargada este mes. Registre los resultados y el balance para poder cerrarlo.</p>
            ) : (
            <ul className="space-y-1 text-sm">
              {e.condiciones.map((c) => (
                <li key={c.texto} className={cn('flex items-start gap-2', c.cumple ? 'text-slate-700' : 'text-slate-500')}>
                  {c.cumple ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" aria-hidden /> : <Circle className="mt-0.5 size-4 shrink-0 text-slate-300" aria-hidden />}{c.texto}
                </li>
              ))}
            </ul>
            )}
            {e.cerrado && e.cerrado_en && <p className="mt-2 text-xs text-slate-500">Cerrado por {e.cerrado_por} el {hora(e.cerrado_en)}.</p>}
            {!e.cerrado && e.reaperturas > 0 && <p className="mt-2 text-xs text-slate-500">Reabierto por {e.reabierto_por} ({e.reaperturas} {e.reaperturas === 1 ? 'vez' : 'veces'}). Último motivo: {e.ultimo_motivo}</p>}
            <div className="mt-3 flex gap-2">
              {!e.cerrado && d.puede_gestionar && <Boton disabled={!e.puede_cerrar} onClick={() => void enviar('/contabilidad/cierres', { empresa_id: e.empresa_id, periodo }, `${e.nombre}: mes cerrado.`)}>Cerrar mes</Boton>}
              {e.cerrado && user?.role === 'gerencia' && <Boton variante="borde" onClick={() => { setMotivo(''); setReabrir(e) }}>Reabrir…</Boton>}
            </div>
          </section>
        ))}
      </div>
      {reabrir && (
        <Modal titulo={`Reabrir ${periodo} — ${reabrir.nombre}`} subtitulo="Los registros del mes vuelven a Validado y podrán corregirse. Quedará registrado quién y por qué." onClose={() => setReabrir(null)} ancho="max-w-lg"
          pie={<><Boton variante="borde" onClick={() => setReabrir(null)}>Cancelar</Boton><Boton disabled={motivo.trim().length < 10} onClick={() => { const f = reabrir; setReabrir(null); void enviar('/contabilidad/cierres/reabrir', { empresa_id: f.empresa_id, periodo, motivo }, `${f.nombre}: mes reabierto.`) }}>Reabrir mes</Boton></>}>
          <label className="block text-sm"><span className="mb-1 block text-slate-600">Motivo (mínimo 10 caracteres)</span>
            <textarea aria-label="Motivo" value={motivo} onChange={(e) => setMotivo(e.target.value)} rows={3} className="w-full rounded-md border border-slate-300 px-3 py-2" /></label>
        </Modal>
      )}
    </div>
  )
}

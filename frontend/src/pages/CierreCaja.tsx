import { CalendarDays, CircleAlert, Coins, TrendingDown, TrendingUp, Wallet } from 'lucide-react'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, type EmpresaMin, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface FilaCuenta {
  cuenta_id: number; cuenta: string; entidad: string | null; moneda: 'PEN' | 'USD'; tipo_saldo: string; activa: boolean
  empresa: string | null; columna: 'banco' | 'dolares' | 'efectivo' | 'pasarela' | 'web'
  saldo: number | null; estado: string | null; variacion: number | null; anterior: number | null
}
interface Cierre {
  fecha: string; fecha_anterior: string | null; fechas: string[]; estado: 'Sin registrar' | 'Incompleto' | 'Registrado' | 'En revisión' | 'Observado' | 'Aprobado' | 'Validado' | 'Cerrado'
  total_soles: number; total_dolares: number; totales: Record<string, number>
  variacion: number | null; variacion_completa: boolean
  sin_saldo: { cuenta_id: number; nombre: string }[]; por_validar: number
  cuentas: FilaCuenta[]; serie: { fecha: string; total: number; cuentas: number }[]
}

const COLUMNAS: [FilaCuenta['columna'], string][] = [['banco', 'Banco (S/)'], ['dolares', 'Dólares (US$)'], ['efectivo', 'Efectivo (S/)'], ['pasarela', 'Ligo / pasarela (S/)'], ['web', 'Página web (S/)']]
const fecha = (f: string) => f.split('-').reverse().join('/')
const hoy = () => new Date().toLocaleDateString('en-CA')

const ESTADO_ESTILO: Record<Cierre['estado'], string> = {
  'Sin registrar': 'bg-slate-100 text-slate-600', Incompleto: 'bg-amber-100 text-amber-800', Registrado: 'bg-blue-100 text-blue-800', 'En revisión': 'bg-amber-100 text-amber-800', Observado: 'bg-red-100 text-red-800', Aprobado: 'bg-sky-100 text-sky-800', Validado: 'bg-emerald-100 text-emerald-800', Cerrado: 'bg-emerald-100 text-emerald-800',
}

function Tarjeta({ titulo, valor, nota, icono: Icono, tono }: { titulo: string; valor: string; nota?: string; icono: typeof Wallet; tono?: 'bien' | 'mal' | 'aviso' }) {
  return (
    <div className="flex flex-col gap-3 rounded-[20px] border border-slate-100 bg-white p-5">
      <div className="flex items-center gap-2.5 text-sm font-medium text-slate-600"><span className="grid size-[34px] place-items-center rounded-[10px] bg-azul-50"><Icono size={18} className="text-azul-600" aria-hidden /></span>{titulo}</div>
      <div className={cn('text-[28px] leading-10 font-semibold tracking-[-0.01em] tabular-nums text-marino-950', tono === 'bien' && 'text-emerald-700', tono === 'mal' && 'text-red-700', tono === 'aviso' && 'text-amber-700')}>{valor}</div>
      {nota && <div className="text-xs text-slate-400">{nota}</div>}
    </div>
  )
}

function Linea({ serie, actual }: { serie: Cierre['serie']; actual: string }) {
  if (serie.length < 2) return <p className="py-8 text-center text-sm text-slate-400">Se dibuja con dos o más días de cierre registrados.</p>
  const W = 640, H = 170, P = 12
  const max = Math.max(...serie.map((s) => s.total)), min = Math.min(...serie.map((s) => s.total))
  const x = (i: number) => P + (i * (W - 2 * P)) / (serie.length - 1)
  const y = (v: number) => (max === min ? H / 2 : H - P - ((v - min) / (max - min)) * (H - 2 * P))
  return (
    <svg viewBox={`0 0 ${W} ${H + 18}`} role="img" aria-label="Total en soles por día de cierre" className="w-full">
      <polyline fill="none" stroke="#1b4f9c" strokeWidth="2" points={serie.map((s, i) => `${x(i)},${y(s.total)}`).join(' ')} />
      {serie.map((s, i) => (
        <circle key={s.fecha} cx={x(i)} cy={y(s.total)} r={s.fecha === actual ? 5 : 3} fill={s.fecha === actual ? '#1b4f9c' : '#fff'} stroke="#1b4f9c" strokeWidth="2">
          <title>{`${fecha(s.fecha)} · S/ ${importe(s.total)} · ${s.cuentas} cuentas`}</title>
        </circle>
      ))}
      <text x={P} y={H + 14} fontSize="10" fill="#64748b">{fecha(serie[0].fecha)}</text>
      <text x={W - P} y={H + 14} fontSize="10" fill="#64748b" textAnchor="end">{fecha(serie[serie.length - 1].fecha)}</text>
    </svg>
  )
}

function Registrar({ fecha: f, filas, onClose, onGuardado }: { fecha: string; filas: FilaCuenta[]; onClose: () => void; onGuardado: (m: string) => void }) {
  const [dia] = useState(f)
  const [vals, setVals] = useState<Record<number, string>>(() => Object.fromEntries(filas.map((c) => [c.cuenta_id, c.saldo === null ? '' : String(c.saldo)])))
  const [error, setError] = useState('')
  const [guardando, setGuardando] = useState(false)
  const editables = filas.filter((c) => c.estado === null || c.estado === 'Registrado' || c.estado === 'Observado')

  async function guardar() {
    setError(''); setGuardando(true)
    try {
      const r = await api<{ creados: number; actualizados: number }>('/cierre-caja/saldos', {
        method: 'POST', body: JSON.stringify({ fecha: dia, saldos: editables.map((c) => ({ cuenta_id: c.cuenta_id, saldo: vals[c.cuenta_id] === '' ? null : vals[c.cuenta_id] })) }),
      })
      onGuardado(`Saldos del ${fecha(dia)} guardados: ${r.creados} nuevos, ${r.actualizados} corregidos.`)
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar') } finally { setGuardando(false) }
  }

  return (
    <Modal eyebrow="Tesorería" titulo={`Registrar saldos del ${fecha(dia)}`} subtitulo="Saldo de cada cuenta al cierre. Deje en blanco lo que aún no tiene: no se toma como cero." onClose={onClose} ancho="max-w-2xl"
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => void guardar()} disabled={guardando}>{guardando ? 'Guardando…' : 'Guardar saldos'}</Boton></>}>
      <div className="space-y-4">
        {error && <Aviso>{error}</Aviso>}
        <div className="divide-y divide-slate-100 rounded-lg border border-slate-200">
          {editables.map((c) => (
            <label key={c.cuenta_id} className="flex items-center gap-3 px-3 py-2 text-sm">
              <span className="min-w-0 flex-1"><span className="block truncate font-medium">{c.cuenta}</span><span className="block truncate text-xs text-slate-500">{c.empresa} · {c.tipo_saldo}</span></span>
              <span className="text-xs text-slate-500">{c.moneda === 'USD' ? 'US$' : 'S/'}</span>
              <input type="number" step="0.01" inputMode="decimal" value={vals[c.cuenta_id] ?? ''} onChange={(e) => setVals({ ...vals, [c.cuenta_id]: e.target.value })}
                aria-label={`Saldo de ${c.cuenta}`} className="w-36 rounded-[10px] border border-slate-200 bg-white px-2 py-1.5 text-right tabular-nums" />
            </label>
          ))}
          {editables.length === 0 && <p className="p-4 text-sm text-slate-500">No hay cuentas activas. Créelas en «Cuentas».</p>}
        </div>
        {filas.length !== editables.length && <p className="text-xs text-slate-500">Las cuentas en revisión, aprobadas o validadas no se editan; pida observar o reabrir el cierre.</p>}
      </div>
    </Modal>
  )
}

export default function CierreCaja() {
  const { user } = useAuth()
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [empresa, setEmpresa] = useState('')
  const [dia, setDia] = useState('')
  const [d, setD] = useState<Cierre | null>(null)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [registrando, setRegistrando] = useState<string | null>(null)
  const p = user?.permisos?.['saldos-diarios'] ?? []

  const cargar = useCallback((f: string, e: string) => {
    const q = new URLSearchParams(); if (f) q.set('fecha', f); if (e) q.set('empresa_id', e)
    api<Cierre>(`/cierre-caja?${q}`).then((r) => { setD(r); setError('') }).catch((x: Error) => setError(x.message))
  }, [])
  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined) }, [])
  useEffect(() => { cargar(dia, empresa) }, [cargar, dia, empresa])

  async function accion(ruta: 'enviar' | 'aprobar' | 'observar' | 'validar' | 'reabrir') {
    if (!d) return
    setError(''); setOk('')
    const texto = ruta === 'reabrir' ? window.prompt('Motivo de la reapertura (mínimo 10 caracteres):') : ruta === 'observar' ? window.prompt('¿Qué debe corregirse? (mínimo 10 caracteres; se abre una alerta para quien registró)') : undefined
    if ((ruta === 'reabrir' || ruta === 'observar') && !texto) return
    try {
      const cuerpo = { fecha: d.fecha, empresa_id: empresa || null, ...(ruta === 'reabrir' ? { motivo: texto } : {}), ...(ruta === 'observar' ? { comentario: texto } : {}) }
      const r = await api<Record<string, number>>(`/cierre-caja/${ruta}`, { method: 'POST', body: JSON.stringify(cuerpo) })
      setOk(({
        enviar: `${r.enviados} saldos enviados a revisión.`, aprobar: `${r.aprobados} saldos aprobados.`, observar: `${r.observados} saldos observados: se abrió una alerta para quien los registró.`,
        validar: `${r.validados} saldos validados.${r.propios_sin_validar ? ` ${r.propios_sin_validar} los registró usted: los valida otra persona.` : ''}`, reabrir: `${r.reabiertos} saldos reabiertos.`,
      } as Record<string, string>)[ruta])
      cargar(d.fecha, empresa)
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }

  const grupos = useMemo(() => {
    if (!d) return []
    const por = new Map<string, FilaCuenta[]>()
    d.cuentas.forEach((c) => por.set(c.empresa ?? '—', [...(por.get(c.empresa ?? '—') ?? []), c]))
    return [...por.entries()]
  }, [d])
  if (!user) return null
  const puedeRegistrar = p.includes('crear') || p.includes('editar')
  const v = d?.variacion ?? null

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto">
          <div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div>
          <h1 className="text-2xl font-semibold">Cierre de caja diario</h1>
        </div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={empresa} onChange={(e) => setEmpresa(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2">
            <option value="">Todas</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}
          </select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Día de cierre</span>
          <select value={d?.fecha ?? ''} onChange={(e) => setDia(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2">
            {d && !d.fechas.includes(d.fecha) && <option value={d.fecha}>{fecha(d.fecha)}</option>}
            {d?.fechas.map((f) => <option key={f} value={f}>{fecha(f)}</option>)}
          </select></label>
        {puedeRegistrar && d && !d.fechas.includes(hoy()) && <Boton variante="borde" onClick={() => { setDia(hoy()); setRegistrando(hoy()) }}>Abrir cierre de hoy ({fecha(hoy())})</Boton>}
        {puedeRegistrar && <>
          <label className="text-sm"><span className="mb-1 block text-slate-600">Registrar el día</span>
            <input type="date" max={hoy()} defaultValue={hoy()} id="dia-nuevo" className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2" /></label>
          <Boton onClick={() => setRegistrando((document.getElementById('dia-nuevo') as HTMLInputElement).value || hoy())}>Registrar saldos</Boton>
        </>}
      </header>

      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}

      {d && (
        <>
          <div className="flex flex-wrap items-center gap-3 text-sm">
            <span className={cn('rounded-full px-3 py-1 text-xs font-semibold', ESTADO_ESTILO[d.estado])}>{d.estado}</span>
            <span className="inline-flex items-center gap-1.5 text-slate-500"><CalendarDays size={15} aria-hidden />{fecha(d.fecha)}{d.fecha_anterior && <> · anterior: {fecha(d.fecha_anterior)}</>}</span>
            <span className="ml-auto flex gap-2">
              {puedeRegistrar && ['Registrado', 'Observado', 'Incompleto'].includes(d.estado) && <Boton disabled={d.sin_saldo.length > 0 || d.estado === 'Incompleto'} title={d.sin_saldo.length ? 'Faltan saldos: no se envía un cierre incompleto (no se asume cero)' : ''} onClick={() => void accion('enviar')}>{d.estado === 'Observado' ? 'Reenviar a revisión' : 'Enviar a revisión'}</Boton>}
              {p.includes('aprobar') && ['En revisión', 'Aprobado'].includes(d.estado) && <Boton variante="borde" onClick={() => void accion('observar')}>Observar</Boton>}
              {p.includes('aprobar') && d.estado === 'En revisión' && <Boton variante="borde" onClick={() => void accion('aprobar')}>Aprobar</Boton>}
              {p.includes('validar') && d.por_validar > 0 && d.estado !== 'Observado' && <Boton onClick={() => void accion('validar')}>Validar cierre ({d.por_validar})</Boton>}
              {p.includes('validar') && ['Validado', 'Cerrado'].includes(d.estado) && <Boton variante="borde" onClick={() => void accion('reabrir')}>Reabrir</Boton>}
            </span>
          </div>

          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Tarjeta titulo="Total en soles" valor={`S/ ${importe(d.total_soles)}`} nota={d.sin_saldo.length ? 'Sin las cuentas que faltan' : 'Banco, efectivo, pasarela y web'} icono={Wallet} />
            <Tarjeta titulo="Dólares (aparte)" valor={`US$ ${importe(d.total_dolares)}`} nota="No se convierte a soles" icono={Coins} />
            <Tarjeta titulo="Variación vs. cierre anterior" valor={v === null ? '—' : `${v > 0 ? '+' : ''}S/ ${importe(v)}`} tono={v === null ? undefined : v >= 0 ? 'bien' : 'mal'}
              nota={v === null ? 'No hay un cierre anterior' : d.variacion_completa ? `Frente al ${fecha(d.fecha_anterior!)}` : 'Parcial: faltan saldos para comparar'} icono={v !== null && v < 0 ? TrendingDown : TrendingUp} />
            <Tarjeta titulo="Cuentas sin saldo" valor={String(d.sin_saldo.length)} tono={d.sin_saldo.length ? 'aviso' : undefined}
              nota={d.sin_saldo.length ? d.sin_saldo.map((s) => s.nombre).slice(0, 3).join(', ') + (d.sin_saldo.length > 3 ? '…' : '') : 'Todas las cuentas activas tienen saldo'} icono={CircleAlert} />
          </div>

          {d.cuentas.length === 0 ? (
            <div className="rounded-xl border border-slate-100 bg-white p-8 text-center text-sm text-slate-500">
              Aún no hay cuentas. <Link to="/r/cuentas" className="font-medium text-corp underline">Cree las cuentas</Link> (bancos, caja, pasarelas) y luego registre sus saldos.
            </div>
          ) : (
            <div className="overflow-x-auto rounded-xl border border-slate-100 bg-white">
              <table className="w-full text-sm">
                <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase">
                  <tr><th className="px-3 py-2.5">Cuenta</th>{COLUMNAS.map(([, t]) => <th key={t} className="px-3 py-2.5 text-right">{t}</th>)}<th className="px-3 py-2.5 text-right">Variación</th><th className="px-3 py-2.5">Estado</th></tr>
                </thead>
                <tbody>
                  {grupos.map(([nombre, filas]) => [
                    <tr key={`g-${nombre}`} className="bg-slate-50/60"><td colSpan={COLUMNAS.length + 3} className="px-3 py-1.5 text-xs font-semibold text-marino-900">{nombre}</td></tr>,
                    ...filas.map((c) => (
                      <tr key={c.cuenta_id} className="border-t border-slate-100">
                        <td className="px-3 py-2"><div className="font-medium">{c.cuenta}</div><div className="text-xs text-slate-500">{c.entidad ?? c.tipo_saldo}{!c.activa && ' · inactiva'}</div></td>
                        {COLUMNAS.map(([k]) => <td key={k} className="px-3 py-2 text-right tabular-nums">{c.columna === k ? (c.saldo === null ? <span className="text-amber-700">Sin registrar</span> : importe(c.saldo)) : ''}</td>)}
                        <td className={cn('px-3 py-2 text-right tabular-nums', c.variacion !== null && (c.variacion < 0 ? 'text-red-700' : 'text-emerald-700'))}>{c.variacion === null ? '—' : `${c.variacion > 0 ? '+' : ''}${importe(c.variacion)}`}</td>
                        <td className="px-3 py-2">{c.estado ? <Chip valor={c.estado} /> : <span className="text-xs text-slate-400">—</span>}</td>
                      </tr>
                    )),
                  ])}
                </tbody>
                <tfoot className="border-t-2 border-slate-200 bg-slate-50 font-semibold">
                  <tr><td className="px-3 py-2.5">Total del día</td>{COLUMNAS.map(([k]) => <td key={k} className="px-3 py-2.5 text-right tabular-nums">{importe(d.totales[k] ?? 0)}</td>)}<td /><td /></tr>
                </tfoot>
              </table>
            </div>
          )}

          <section className="rounded-xl border border-slate-100 bg-white p-4">
            <h2 className="mb-2 text-sm font-semibold text-slate-700">Total en soles por día de cierre</h2>
            <Linea serie={d.serie} actual={d.fecha} />
          </section>
        </>
      )}

      {registrando && d && (
        <RegistrarDia dia={registrando} empresa={empresa} onClose={() => setRegistrando(null)}
          onGuardado={(m, f) => { setRegistrando(null); setOk(m); setDia(f); cargar(f, empresa) }} />
      )}
    </div>
  )
}

/** Carga los saldos que ya hay en el día elegido (para corregir) y abre la ventana de captura. */
function RegistrarDia({ dia, empresa, onClose, onGuardado }: { dia: string; empresa: string; onClose: () => void; onGuardado: (m: string, f: string) => void }) {
  const [d, setD] = useState<Cierre | null>(null)
  const [error, setError] = useState('')
  useEffect(() => {
    const q = new URLSearchParams({ fecha: dia }); if (empresa) q.set('empresa_id', empresa)
    api<Cierre>(`/cierre-caja?${q}`).then(setD).catch((e: Error) => setError(e.message))
  }, [dia, empresa])
  if (error) return <Modal titulo="Registrar saldos" onClose={onClose}><Aviso>{error}</Aviso></Modal>
  if (!d) return null
  return <Registrar fecha={dia} filas={d.cuentas.filter((c) => c.activa || c.saldo !== null)} onClose={onClose} onGuardado={(m) => onGuardado(m, dia)} />
}

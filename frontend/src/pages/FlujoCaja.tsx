import { useCallback, useEffect, useMemo, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Modal } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, type EmpresaMin, type Fila, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { cn } from '@/lib/utils'

interface Mov { id: number; fecha: string; nro_documento: string | null; codigo: string | null; concepto: string; importe: string; categoria: string | null; beneficiario: string | null; estado: string }
interface Cat { categoria: string; total: number; movimientos: number; porcentaje: number | null }
interface Dia { fecha: string; dia: string; saldo_inicial: number | null; ingresos: number; egresos: number; neto: number; saldo: number | null; abonos: number; movimientos: number; mayor: { concepto: string; importe: number } | null }
interface Punto { importe: number; fecha: string }
interface Indicadores {
  saldo_mas_alto: Punto | null; saldo_mas_bajo: Punto | null; dia_mas_ingresos: Punto | null; dia_mas_egresos: Punto | null
  dias_con_movimiento: number; operaciones: number; dias_negativos: number; dias_positivos: number
  costo_bancario: { importe: number; porcentaje_egresos: number | null }; top4_ingresos: { importe: number; porcentaje: number | null }
  egreso_por_sol_ingresado: number | null; variacion_saldo: number | null
}
interface Flujo {
  cuenta: { id: number; nombre: string; moneda: string }; periodo: string; estado: 'Sin movimientos' | 'Registrado' | 'Validado'; movimientos_total: number
  saldo_inicial: number | null; saldo_inicial_fecha: string | null; ingresos: number; egresos: number; neto: number
  saldo_final_calculado: number | null; saldo_final_extracto: number | null; saldo_final_fecha: string | null; diferencia: number | null
  cuadre: { verificable: boolean; cuadra: boolean; sin_categoria: number; sin_categoria_importe: number; puede_cerrar: boolean }
  dias: Dia[]; indicadores: Indicadores | Record<string, never>
  ingresos_por_categoria: Cat[]; egresos_por_categoria: Cat[]; resumen_texto: string[]; movimientos: Mov[]
  categorias: { ingreso: string[]; egreso: string[]; otras: string[] }
}
interface Resultado { ok: boolean; simulacion: boolean; leidas: number; creadas: number; duplicadas: number; sin_categoria: number; errores: { fila: number; errores: string[] }[]; total_errores: number }

const fecha = (f: string) => f.split('-').reverse().join('/')
const mesActual = () => new Date().toLocaleDateString('en-CA').slice(0, 7)

function Tarjeta({ titulo, valor, nota, tono }: { titulo: string; valor: string; nota?: string; tono?: 'bien' | 'mal' | 'aviso' }) {
  return (
    <div className="rounded-[20px] border border-slate-100 bg-white p-5">
      <div className="text-sm text-slate-500">{titulo}</div>
      <div className={cn('mt-1.5 text-xl font-semibold tabular-nums', tono === 'bien' && 'text-emerald-700', tono === 'mal' && 'text-red-700', tono === 'aviso' && 'text-amber-700')}>{valor}</div>
      {nota && <div className="text-xs text-slate-400">{nota}</div>}
    </div>
  )
}

/** Flujo neto de cada día: barras hacia arriba (entró más) o hacia abajo (salió más). */
function BarrasNetas({ dias }: { dias: Dia[] }) {
  const W = 640, H = 180, L = 52, n = dias.length, mx = Math.max(1, ...dias.map((d) => Math.abs(d.neto))), bw = (W - L - 6) / n, y0 = H / 2 - 6, sc = (H / 2 - 22) / mx
  const corto = (v: number) => (Math.abs(v) >= 1000 ? `${(v / 1000).toFixed(v % 1000 === 0 ? 0 : 1)} mil` : String(Math.round(v)))
  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="w-full" role="img" aria-label="Flujo neto de cada día">
      <line x1={L} x2={W - 6} y1={y0} y2={y0} stroke="#cbd5e1" />
      <text x={L - 6} y={y0 + 3} textAnchor="end" fontSize="10" fill="#64748b">0</text>
      <text x={L - 6} y={y0 - mx * sc + 3} textAnchor="end" fontSize="10" fill="#64748b">{corto(mx)}</text>
      <text x={L - 6} y={y0 + mx * sc + 3} textAnchor="end" fontSize="10" fill="#64748b">−{corto(mx)}</text>
      {dias.map((d, i) => (
        <g key={d.fecha}>
          <rect x={L + i * bw + 1.5} y={d.neto >= 0 ? y0 - d.neto * sc : y0} width={Math.max(2, bw - 3)} height={Math.max(d.movimientos ? 1 : 0, Math.abs(d.neto) * sc)} rx="2" fill={d.neto >= 0 ? '#1b4f9c' : '#f59e0b'}><title>{`${fecha(d.fecha)}: flujo neto ${importe(d.neto)}`}</title></rect>
          {(n <= 16 || i % 5 === 0) && <text x={L + i * bw + bw / 2} y={H - 4} textAnchor="middle" fontSize="10" fill="#64748b">{d.fecha.slice(8)}</text>}
        </g>
      ))}
    </svg>
  )
}

/** Saldo al cierre de cada día (solo con saldo inicial conocido; si falta no se dibuja nada inventado). */
function LineaSaldo({ dias }: { dias: Dia[] }) {
  const pts = dias.filter((d) => d.saldo !== null) as (Dia & { saldo: number })[]
  if (pts.length < 2) return <p className="py-8 text-center text-sm text-slate-500">Falta el saldo del mes anterior para dibujar el saldo diario.</p>
  const W = 640, H = 180, L = 52, mn = Math.min(...pts.map((d) => d.saldo)), mx = Math.max(...pts.map((d) => d.saldo)), rg = mx - mn || 1
  const x = (i: number) => L + (i / (pts.length - 1)) * (W - L - 8), y = (v: number) => 14 + (1 - (v - mn) / rg) * (H - 40)
  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="w-full" role="img" aria-label="Saldo al cierre de cada día">
      {[mx, mn].map((v) => <g key={v}><line x1={L} x2={W - 8} y1={y(v)} y2={y(v)} stroke="#e2e8f0" /><text x={L - 6} y={y(v) + 3} textAnchor="end" fontSize="10" fill="#64748b">{importe(v)}</text></g>)}
      <polyline fill="none" stroke="#1b4f9c" strokeWidth="2" points={pts.map((d, i) => `${x(i)},${y(d.saldo)}`).join(' ')} />
      {pts.map((d, i) => <circle key={d.fecha} cx={x(i)} cy={y(d.saldo)} r="2.5" fill="#1b4f9c"><title>{`${fecha(d.fecha)}: saldo ${importe(d.saldo)}`}</title></circle>)}
      {pts.map((d, i) => (pts.length <= 16 || i % 5 === 0) && <text key={`t${d.fecha}`} x={x(i)} y={H - 6} textAnchor="middle" fontSize="10" fill="#64748b">{d.fecha.slice(8)}</text>)}
    </svg>
  )
}

function Indicadores({ i, d }: { i: Indicadores; d: Flujo }) {
  const f = (p: Punto | null) => (p ? [`S/ ${importe(p.importe)}`, fecha(p.fecha)] : ['—', 'Sin datos'])
  const filas: [string, string, string][] = [
    ['Saldo más alto', ...(f(i.saldo_mas_alto) as [string, string])], ['Saldo más bajo', ...(f(i.saldo_mas_bajo) as [string, string])],
    ['Día con más ingresos', ...(f(i.dia_mas_ingresos) as [string, string])], ['Día con más egresos', ...(f(i.dia_mas_egresos) as [string, string])],
    ['Días con movimiento', String(i.dias_con_movimiento), `${i.operaciones} operaciones en total`],
    ['Días con flujo negativo / positivo', `${i.dias_negativos} / ${i.dias_positivos}`, i.dias_negativos > i.dias_positivos ? 'Más días de pago que de cobro' : 'Más días de cobro que de pago'],
    ['Costo bancario (comisiones e ITF)', `S/ ${importe(i.costo_bancario.importe)}`, i.costo_bancario.porcentaje_egresos === null ? '' : `${i.costo_bancario.porcentaje_egresos} % de los egresos`],
    ['Ingresos de las 4 operaciones más grandes', `S/ ${importe(i.top4_ingresos.importe)}`, i.top4_ingresos.porcentaje === null ? '' : `${i.top4_ingresos.porcentaje} % del total de ingresos`],
  ]
  return (
    <section className="rounded-xl border border-slate-100 bg-white p-4 text-sm">
      <h2 className="mb-1 font-semibold">Indicadores del periodo</h2>
      <p className="mb-2 text-slate-700">
        {i.egreso_por_sol_ingresado !== null && <>Por cada S/ 1 que ingresó salieron S/ {i.egreso_por_sol_ingresado.toFixed(2)}. </>}
        {d.saldo_inicial !== null && d.saldo_final_calculado !== null && <>El saldo pasó de S/ {importe(d.saldo_inicial)} a S/ {importe(d.saldo_final_calculado)}{i.variacion_saldo !== null && ` (${i.variacion_saldo > 0 ? '+' : ''}${i.variacion_saldo} %)`}.</>}
      </p>
      <table className="w-full"><thead className="text-left text-xs text-slate-500 uppercase"><tr><th className="py-1">Indicador</th><th className="py-1 text-right">Valor</th><th className="py-1 pl-4">Fecha / detalle</th></tr></thead>
        <tbody>{filas.map(([a, b, c]) => <tr key={a} className="border-t border-slate-100"><td className="py-1.5">{a}</td><td className="py-1.5 text-right tabular-nums">{b}</td><td className="py-1.5 pl-4 text-slate-500">{c}</td></tr>)}</tbody></table>
    </section>
  )
}

function Cargar({ cuentaId, onClose, onListo }: { cuentaId: number; onClose: () => void; onListo: (m: string) => void }) {
  const [archivo, setArchivo] = useState<File | null>(null)
  const [res, setRes] = useState<Resultado | null>(null)
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState(false)

  async function enviar(simular: boolean) {
    if (!archivo) return
    setError(''); setOcupado(true)
    const fd = new FormData(); fd.append('archivo', archivo); fd.append('cuenta_id', String(cuentaId)); fd.append('simular', simular ? '1' : '0')
    try {
      const r = await api<Resultado>('/flujo-caja/importar', { method: 'POST', body: fd })
      if (simular || !r.ok) setRes(r)
      else onListo(`Extracto cargado: ${r.creadas} movimientos nuevos${r.duplicadas ? `, ${r.duplicadas} ya estaban cargados` : ''}${r.sin_categoria ? `, ${r.sin_categoria} sin categoría` : ''}.`)
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cargar') } finally { setOcupado(false) }
  }

  return (
    <Modal eyebrow="Tesorería" titulo="Cargar extracto del banco" subtitulo="Excel o CSV con fecha, concepto e importe (o cargo y abono). Se reconocen las columnas por su nombre." onClose={onClose} ancho="max-w-2xl"
      pie={<><Boton variante="borde" onClick={onClose}>Cerrar</Boton>
        <Boton variante="borde" disabled={!archivo || ocupado} onClick={() => void enviar(true)}>Revisar sin guardar</Boton>
        <Boton disabled={!archivo || ocupado || (res !== null && !res.ok)} onClick={() => void enviar(false)}>Cargar movimientos</Boton></>}>
      <div className="space-y-4">
        <input type="file" accept=".xlsx,.xls,.csv,.txt" aria-label="Archivo del extracto" onChange={(e) => { setArchivo(e.target.files?.[0] ?? null); setRes(null) }} className="block w-full text-sm" />
        {error && <Aviso>{error}</Aviso>}
        {res && (res.ok
          ? <Aviso tipo="ok">Revisado: {res.leidas} filas, {res.creadas} movimientos nuevos, {res.duplicadas} ya cargados, {res.sin_categoria} sin categoría. Si todo está bien, pulse «Cargar movimientos».</Aviso>
          : <div className="space-y-2"><Aviso>Hay {res.total_errores} fila(s) con error; no se guardó nada.</Aviso>
            <ul className="max-h-48 overflow-auto rounded border border-slate-200 p-2 text-xs">{res.errores.map((e) => <li key={e.fila}>Fila {e.fila}: {e.errores.join(', ')}</li>)}</ul></div>)}
      </div>
    </Modal>
  )
}

function Reglas({ onClose, onCambio }: { onClose: () => void; onCambio: () => void }) {
  const [reglas, setReglas] = useState<Fila[]>([])
  const [texto, setTexto] = useState('')
  const [categoria, setCategoria] = useState('')
  const [error, setError] = useState('')
  const cargar = useCallback(() => { api<Pagina<Fila>>('/reglas-categoria?por_pagina=200').then((p) => setReglas(p.data)).catch((e: Error) => setError(e.message)) }, [])
  useEffect(() => { cargar() }, [cargar])

  async function agregar() {
    setError('')
    try { await api('/reglas-categoria', { method: 'POST', body: JSON.stringify({ texto, categoria }) }); setTexto(''); setCategoria(''); cargar(); onCambio() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar') }
  }
  async function quitar(id: unknown) {
    try { await api(`/reglas-categoria/${id}`, { method: 'DELETE' }); cargar(); onCambio() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo quitar') }
  }

  return (
    <Modal eyebrow="Tesorería" titulo="Reglas de categoría" subtitulo="Si el concepto del banco contiene el texto, el movimiento toma esa categoría." onClose={onClose} ancho="max-w-2xl" pie={<Boton variante="borde" onClick={onClose}>Cerrar</Boton>}>
      <div className="space-y-4">
        {error && <Aviso>{error}</Aviso>}
        <div className="flex gap-2">
          <input value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="Texto, ej.: ABONO PLIN" aria-label="Texto del concepto" className="min-w-0 flex-1 rounded-[10px] border border-slate-200 bg-white px-3 py-2 text-sm" />
          <input value={categoria} onChange={(e) => setCategoria(e.target.value)} placeholder="Categoría" aria-label="Categoría de la regla" list="cats-flujo" className="min-w-0 flex-1 rounded-[10px] border border-slate-200 bg-white px-3 py-2 text-sm" />
          <Boton onClick={() => void agregar()} disabled={!texto || !categoria}>Agregar</Boton>
        </div>
        <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
          {reglas.map((r) => (
            <li key={String(r.id)} className="flex items-center gap-3 px-3 py-2"><span className="flex-1 truncate">«{String(r.texto)}»</span><span className="flex-1 truncate font-medium">{String(r.categoria)}</span>
              <button onClick={() => void quitar(r.id)} className="text-xs text-red-700 underline">Quitar</button></li>
          ))}
          {reglas.length === 0 && <li className="p-4 text-slate-500">Aún no hay reglas.</li>}
        </ul>
      </div>
    </Modal>
  )
}

export default function FlujoCaja() {
  const { user } = useAuth()
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [cuentas, setCuentas] = useState<Fila[]>([])
  const [empresa, setEmpresa] = useState('')
  const [cuenta, setCuenta] = useState('')
  const [periodo, setPeriodo] = useState(mesActual())
  const [d, setD] = useState<Flujo | null>(null)
  const [buscar, setBuscar] = useState('')
  const [soloSin, setSoloSin] = useState(false)
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [modal, setModal] = useState<'cargar' | 'reglas' | null>(null)
  const p = user?.permisos?.['movimientos-bancarios'] ?? []

  useEffect(() => {
    api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((r) => setEmpresas(r.data)).catch(() => undefined)
    api<Pagina<Fila>>('/cuentas?por_pagina=200').then((r) => setCuentas(r.data)).catch(() => undefined)
  }, [])
  const delaEmpresa = useMemo(() => cuentas.filter((c) => !empresa || String(c.empresa_id) === empresa), [cuentas, empresa])
  useEffect(() => { if (!cuenta && delaEmpresa.length) setCuenta(String(delaEmpresa[0].id)) }, [delaEmpresa, cuenta])

  const cargar = useCallback(() => {
    if (!cuenta) return
    api<Flujo>(`/flujo-caja?cuenta_id=${cuenta}&periodo=${periodo}`).then((r) => { setD(r); setError('') }).catch((e: Error) => { setD(null); setError(e.message) })
  }, [cuenta, periodo])
  useEffect(() => { cargar() }, [cargar])

  async function accion(ruta: string, cuerpo: Record<string, unknown> = {}, texto?: (r: Record<string, number>) => string) {
    setError(''); setOk('')
    try { const r = await api<Record<string, number>>(`/flujo-caja/${ruta}`, { method: 'POST', body: JSON.stringify({ cuenta_id: Number(cuenta), periodo, ...cuerpo }) }); texto && setOk(texto(r)); cargar() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }
  async function guardarMov(m: Mov, campo: 'categoria' | 'beneficiario', valor: string) {
    if ((m[campo] ?? '') === valor) return
    setError('')
    try { await api(`/movimientos-bancarios/${m.id}`, { method: 'PUT', body: JSON.stringify({ [campo]: valor || null }) }); cargar() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar'); cargar() }
  }

  const movs = useMemo(() => (d?.movimientos ?? []).filter((m) => (!soloSin || !m.categoria) && (!buscar || `${m.concepto} ${m.nro_documento ?? ''} ${m.beneficiario ?? ''} ${m.categoria ?? ''}`.toLowerCase().includes(buscar.toLowerCase()))), [d, buscar, soloSin])
  if (!user) return null
  const m = (v: number | null) => (v === null ? '—' : importe(v))
  const validado = d?.estado === 'Validado'
  const todasCats = d ? [...d.categorias.ingreso, ...d.categorias.egreso, ...d.categorias.otras] : []

  return (
    <div className="space-y-5">
      <header className="flex flex-wrap items-end gap-3">
        <div className="mr-auto"><div className="text-xs font-semibold tracking-[0.06em] text-azul-600 uppercase">Tesorería</div><h1 className="text-2xl font-semibold">Flujo de caja diario</h1></div>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Empresa</span>
          <select value={empresa} onChange={(e) => { setEmpresa(e.target.value); setCuenta('') }} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2"><option value="">Todas</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Cuenta</span>
          <select value={cuenta} onChange={(e) => setCuenta(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2">{delaEmpresa.map((c) => <option key={String(c.id)} value={String(c.id)}>{String(c.nombre)}</option>)}</select></label>
        <label className="text-sm"><span className="mb-1 block text-slate-600">Mes</span>
          <input type="month" value={periodo} onChange={(e) => e.target.value && setPeriodo(e.target.value)} className="rounded-[10px] border border-slate-200 bg-white bg-white px-3 py-2" /></label>
      </header>
      <datalist id="cats-flujo">{todasCats.map((c) => <option key={c} value={c} />)}</datalist>

      {error && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}
      {!cuenta && <Aviso tipo="info">Primero cree una cuenta en «Cuentas».</Aviso>}

      {d && (
        <>
          <div className="flex flex-wrap items-center gap-2 text-sm">
            <span className={cn('rounded-full px-3 py-1 text-xs font-semibold', validado ? 'bg-emerald-100 text-emerald-800' : d.estado === 'Registrado' ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-600')}>{d.estado}</span>
            <span className="text-slate-500">{d.movimientos_total} movimientos</span>
            <span className="ml-auto flex flex-wrap gap-2">
              {p.includes('crear') && !validado && <Boton onClick={() => setModal('cargar')}>Cargar extracto</Boton>}
              {p.includes('editar') && !validado && <Boton variante="borde" onClick={() => void accion('clasificar', {}, (r) => `${r.clasificados} movimientos clasificados con las reglas.`)}>Clasificar con reglas</Boton>}
              <Boton variante="borde" onClick={() => setModal('reglas')}>Reglas de categoría</Boton>
              {p.includes('validar') && !validado && d.movimientos_total > 0 && <Boton disabled={!d.cuadre.puede_cerrar} title={d.cuadre.puede_cerrar ? '' : 'Debe cuadrar con el extracto y no tener movimientos sin categoría'} onClick={() => void accion('cerrar', {}, (r) => `Periodo cerrado: ${r.validados} movimientos validados.${r.propios_sin_validar ? ` ${r.propios_sin_validar} los registró usted: los valida otra persona.` : ''}`)}>Cerrar periodo</Boton>}
              {p.includes('validar') && validado && <Boton variante="borde" onClick={() => { const motivo = window.prompt('Motivo de la reapertura (mínimo 10 caracteres):'); if (motivo) void accion('reabrir', { motivo }, (r) => `${r.reabiertos} movimientos reabiertos.`) }}>Reabrir</Boton>}
            </span>
          </div>

          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
            <Tarjeta titulo="Saldo inicial" valor={m(d.saldo_inicial)} nota={d.saldo_inicial_fecha ? `Cierre del ${fecha(d.saldo_inicial_fecha)}` : 'Falta el saldo del mes anterior'} tono={d.saldo_inicial === null ? 'aviso' : undefined} />
            <Tarjeta titulo="Ingresos" valor={importe(d.ingresos)} tono="bien" />
            <Tarjeta titulo="Egresos" valor={importe(d.egresos)} tono="mal" />
            <Tarjeta titulo="Flujo neto" valor={importe(d.neto)} tono={d.neto >= 0 ? 'bien' : 'mal'} />
            <Tarjeta titulo="Saldo final calculado" valor={m(d.saldo_final_calculado)} nota="Saldo inicial + flujo neto" />
          </div>

          <section className={cn('rounded-xl border p-4 text-sm', d.cuadre.puede_cerrar ? 'border-emerald-300 bg-emerald-50' : 'border-amber-300 bg-amber-50')}>
            <h2 className="mb-1 font-semibold">Control de cuadre con el extracto</h2>
            <ul className="space-y-0.5">
              <li>Saldo final del extracto: <b>{m(d.saldo_final_extracto)}</b>{d.saldo_final_fecha && ` (cierre del ${fecha(d.saldo_final_fecha)})`}</li>
              <li>Diferencia con el calculado: <b className={d.diferencia !== null && d.diferencia !== 0 ? 'text-red-700' : ''}>{d.cuadre.verificable ? importe(d.diferencia ?? 0) : 'No verificable: faltan saldos en el cierre de caja diario'}</b></li>
              <li>Movimientos sin categoría: <b>{d.cuadre.sin_categoria}</b>{d.cuadre.sin_categoria > 0 && ` · S/ ${importe(d.cuadre.sin_categoria_importe)}`}</li>
            </ul>
            <p className="mt-1 text-xs text-slate-600">{d.cuadre.puede_cerrar ? 'Listo para cerrar el periodo.' : 'Para cerrar el periodo la diferencia debe ser cero y no debe quedar nada sin categoría.'}</p>
          </section>

          {d.resumen_texto.length > 0 && (
            <section className="rounded-xl border border-slate-100 bg-white p-4 text-sm">
              <h2 className="mb-1 font-semibold">¿Cómo estuvo el periodo?</h2>
              <ul className="list-disc space-y-0.5 pl-5 text-slate-700">{d.resumen_texto.map((t) => <li key={t}>{t}</li>)}</ul>
              <p className="mt-1 text-xs text-slate-400">Frases armadas con reglas fijas a partir de las cifras del extracto.</p>
            </section>
          )}

          {'dias_con_movimiento' in d.indicadores && <Indicadores i={d.indicadores as Indicadores} d={d} />}

          {d.dias.length > 1 && (
            <div className="grid gap-4 lg:grid-cols-2">
              <section className="rounded-xl border border-slate-100 bg-white p-4"><h2 className="text-sm font-semibold text-slate-700">Flujo neto diario</h2><p className="mb-1 text-xs text-slate-400">Azul: entró más de lo que salió · naranja: salió más</p><BarrasNetas dias={d.dias} /></section>
              <section className="rounded-xl border border-slate-100 bg-white p-4"><h2 className="mb-1 text-sm font-semibold text-slate-700">Saldo final por día</h2><LineaSaldo dias={d.dias} /></section>
            </div>
          )}

          <div className="grid gap-4 lg:grid-cols-2">
            {([['Ingresos por categoría', d.ingresos_por_categoria], ['Egresos por categoría', d.egresos_por_categoria]] as const).map(([t, cats]) => (
              <section key={t} className="rounded-xl border border-slate-100 bg-white p-4"><h2 className="mb-2 text-sm font-semibold text-slate-700">{t}</h2>
                {cats.length === 0 ? <p className="text-sm text-slate-500">Sin movimientos.</p> : (
                  <table className="w-full text-sm"><tbody>{cats.map((c) => (
                    <tr key={c.categoria} className="border-t border-slate-100 first:border-0"><td className={cn('py-1.5', c.categoria === 'Sin categoría' && 'text-amber-700')}>{c.categoria}</td><td className="py-1.5 text-right text-xs text-slate-400">{c.movimientos} mov.</td><td className="py-1.5 pl-3 text-right tabular-nums">{importe(c.total)}</td><td className="py-1.5 pl-3 text-right text-xs text-slate-500 tabular-nums">{c.porcentaje === null ? '' : `${c.porcentaje} %`}</td></tr>
                  ))}</tbody></table>)}
              </section>
            ))}
          </div>

          <section className="overflow-x-auto rounded-xl border border-slate-100 bg-white">
            <h2 className="px-4 pt-3 text-sm font-semibold text-slate-700">Flujo de caja diario</h2>
            <table className="mt-2 w-full text-sm">
              <thead className="bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="px-3 py-2">Fecha</th><th className="px-3 py-2">Día</th><th className="px-3 py-2 text-right">Saldo inicial</th><th className="px-3 py-2 text-right">Ingresos</th><th className="px-3 py-2 text-right">Egresos</th><th className="px-3 py-2 text-right">Flujo neto</th><th className="px-3 py-2 text-right">Saldo final</th><th className="px-3 py-2 text-right">Abonos</th><th className="px-3 py-2 text-right">Mov.</th><th className="px-3 py-2">Comentario</th></tr></thead>
              <tbody>{d.dias.map((x) => {
                const marcas = [d.indicadores.saldo_mas_alto?.fecha === x.fecha && 'Saldo más alto', d.indicadores.saldo_mas_bajo?.fecha === x.fecha && 'Saldo más bajo', x.mayor && `${x.mayor.concepto} S/ ${importe(Math.abs(x.mayor.importe))}`].filter(Boolean).join(' · ')
                return (
                  <tr key={x.fecha} className={cn('border-t border-slate-100', x.movimientos === 0 && 'text-slate-400')}>
                    <td className="px-3 py-1.5 whitespace-nowrap">{fecha(x.fecha)}</td><td className="px-3 py-1.5 capitalize">{x.dia}</td><td className="px-3 py-1.5 text-right tabular-nums">{m(x.saldo_inicial)}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{x.ingresos ? importe(x.ingresos) : '—'}</td><td className="px-3 py-1.5 text-right tabular-nums">{x.egresos ? importe(x.egresos) : '—'}</td>
                    <td className={cn('px-3 py-1.5 text-right tabular-nums', x.neto < 0 ? 'text-red-700' : x.neto > 0 ? 'text-emerald-700' : '')}>{x.movimientos ? importe(x.neto) : '—'}</td><td className="px-3 py-1.5 text-right tabular-nums">{m(x.saldo)}</td>
                    <td className="px-3 py-1.5 text-right tabular-nums">{x.abonos || '—'}</td><td className="px-3 py-1.5 text-right tabular-nums">{x.movimientos || '—'}</td><td className="px-3 py-1.5 text-xs text-slate-600">{marcas}</td>
                  </tr>
                )
              })}{d.dias.length === 0 && <tr><td colSpan={10} className="px-3 py-6 text-center text-slate-500">Sin movimientos en el mes. Cargue el extracto del banco.</td></tr>}</tbody>
            </table>
            <p className="px-4 py-2 text-xs text-slate-400">Los días sin movimientos mantienen el saldo. El comentario señala la operación más grande del día cuando supera S/ 1,000.</p>
          </section>

          <section className="rounded-xl border border-slate-100 bg-white">
            <div className="flex flex-wrap items-center gap-3 px-4 pt-3"><h2 className="mr-auto text-sm font-semibold text-slate-700">Detalle de movimientos ({movs.length})</h2>
              <label className="flex items-center gap-1.5 text-xs text-slate-600"><input type="checkbox" checked={soloSin} onChange={(e) => setSoloSin(e.target.checked)} />Solo sin categoría</label>
              <input value={buscar} onChange={(e) => setBuscar(e.target.value)} placeholder="Buscar concepto, documento…" aria-label="Buscar movimiento" className="rounded-[10px] border border-slate-200 bg-white px-3 py-1.5 text-sm" /></div>
            <div className="max-h-[32rem] overflow-auto px-2 pb-2">
              <table className="mt-2 w-full text-sm">
                <thead className="sticky top-0 bg-slate-50 text-left text-xs text-slate-500 uppercase"><tr><th className="px-2 py-2">Fecha</th><th className="px-2 py-2">Documento</th><th className="px-2 py-2">Concepto</th><th className="px-2 py-2 text-right">Importe</th><th className="px-2 py-2">Categoría</th><th className="px-2 py-2">Beneficiario</th><th className="px-2 py-2">Estado</th></tr></thead>
                <tbody>{movs.map((x) => (
                  <tr key={x.id} className="border-t border-slate-100">
                    <td className="px-2 py-1.5 whitespace-nowrap">{fecha(x.fecha.slice(0, 10))}</td><td className="px-2 py-1.5">{x.nro_documento ?? '—'}</td><td className="px-2 py-1.5">{x.concepto}</td>
                    <td className={cn('px-2 py-1.5 text-right tabular-nums', Number(x.importe) < 0 ? 'text-red-700' : 'text-emerald-700')}>{importe(x.importe)}</td>
                    <td className="px-2 py-1.5"><input defaultValue={x.categoria ?? ''} key={`c${x.id}${x.categoria}`} list="cats-flujo" disabled={validado || !p.includes('editar')} aria-label={`Categoría del movimiento ${x.id}`} placeholder="Sin categoría" onBlur={(e) => void guardarMov(x, 'categoria', e.target.value.trim())} className={cn('w-44 rounded border px-2 py-1 text-xs', x.categoria ? 'border-slate-200' : 'border-amber-300 bg-amber-50')} /></td>
                    <td className="px-2 py-1.5"><input defaultValue={x.beneficiario ?? ''} key={`b${x.id}${x.beneficiario}`} disabled={validado || !p.includes('editar')} aria-label={`Beneficiario del movimiento ${x.id}`} onBlur={(e) => void guardarMov(x, 'beneficiario', e.target.value.trim())} className="w-40 rounded border border-slate-200 px-2 py-1 text-xs" /></td>
                    <td className="px-2 py-1.5 text-xs text-slate-600">{x.estado}</td>
                  </tr>
                ))}</tbody>
              </table>
            </div>
          </section>
        </>
      )}

      {modal === 'cargar' && <Cargar cuentaId={Number(cuenta)} onClose={() => setModal(null)} onListo={(t) => { setModal(null); setOk(t); cargar() }} />}
      {modal === 'reglas' && <Reglas onClose={() => setModal(null)} onCambio={cargar} />}
    </div>
  )
}

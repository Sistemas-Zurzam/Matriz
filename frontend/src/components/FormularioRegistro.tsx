import { useEffect, useRef, useState, type FormEvent } from 'react'
import { FileSearch, FileText, Paperclip, Plus, Trash2, Users } from 'lucide-react'
import { agrupar } from '@/components/Ficha'
import { Etapas } from '@/components/Etapas'
import { Modal, Seccion } from '@/components/Modal'
import { Aviso, Boton } from '@/components/ui'
import { api, ApiError, type Pagina, type CampoEsquema, type EmpresaMin, type Fila, type RecursoEsquema } from '@/lib/api'
import { opcionesDe, useListas, type Listas } from '@/lib/listas'
import { cn } from '@/lib/utils'

const base = 'w-full rounded-[20px] border border-slate-100 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-corp focus:ring-2 focus:ring-corp/20'

function Control({ c, valor, empresas, listas, empresaId, onChange }: { c: CampoEsquema; valor: unknown; empresas: EmpresaMin[]; listas: Listas; empresaId?: string; onChange: (v: string) => void }) {
  const v = valor === null || valor === undefined ? '' : typeof valor === 'boolean' ? (valor ? '1' : '0') : String(valor)
  const id = `f-${c.clave}`
  const comun = { id, value: v, required: c.requerido }
  switch (c.tipo) {
    case 'select':
      return <select {...comun} className={base} onChange={(e) => onChange(e.target.value)}><option value="">Seleccione…</option>{c.opciones?.map((o) => <option key={o}>{o}</option>)}</select>
    case 'empresa':
      return <select {...comun} className={base} onChange={(e) => onChange(e.target.value)}><option value="">Seleccione…</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social} ({e.ruc})</option>)}</select>
    case 'marca':
    case 'departamento':
    case 'centro_costo': {
      const ops = opcionesDe(c.tipo, listas, empresaId)
      const vacioMsg = c.tipo === 'marca' ? (empresaId ? 'Esta empresa no tiene marcas registradas' : 'Elija primero la empresa') : 'Sin opciones: agréguelas en Catálogos'
      return (
        <select {...comun} className={base} onChange={(e) => onChange(e.target.value)}>
          <option value="">{c.requerido ? 'Seleccione…' : 'Sin indicar'}</option>
          {ops.map((o) => <option key={String(o.id)} value={String(o.id)}>{String(o.nombre)}</option>)}
          {!ops.length && <option value="" disabled>{vacioMsg}</option>}
        </select>
      )
    }
    case 'bool':
      return <select id={id} value={v} className={base} onChange={(e) => onChange(e.target.value)}><option value="">Sin indicar</option><option value="1">Sí</option><option value="0">No</option></select>
    case 'largo':
      return <textarea id={id} value={v} rows={2} className={base} onChange={(e) => onChange(e.target.value)} />
    case 'numero': {
      const soles = c.etiqueta.includes('(S/)')
      return (
        <div className="relative">
          {soles && <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-slate-400">S/</span>}
          <input {...comun} type="number" step="any" className={cn(base, soles && 'pl-8', 'tabular-nums')} onChange={(e) => onChange(e.target.value)} />
        </div>
      )
    }
    case 'entero':
      return <input {...comun} type="number" step="1" min="0" className={base} onChange={(e) => onChange(e.target.value)} />
    case 'fecha':
      return <input {...comun} value={v.slice(0, 10)} type="date" className={base} onChange={(e) => onChange(e.target.value)} />
    case 'periodo':
      return <input {...comun} type="month" className={base} onChange={(e) => onChange(e.target.value)} />
    default: {
      const ruc = c.clave === 'ruc' || c.clave === 'ruc_contraparte'
      const digitos = ruc || c.clave === 'ultimos4'
      return <input {...comun} list={c.clave === 'contraparte' ? 'contrapartes' : c.clave === 'cuenta_contable' ? 'plan-cuentas-sug' : undefined} autoComplete={c.clave === 'contraparte' || c.clave === 'cuenta_contable' ? 'off' : undefined} type="text" maxLength={ruc ? 11 : c.clave === 'ultimos4' ? 4 : undefined} inputMode={digitos ? 'numeric' : undefined} placeholder={c.clave === 'ultimos4' ? '0000' : undefined} className={cn(base, digitos && 'font-mono')} onChange={(e) => onChange(digitos ? e.target.value.replace(/\D/g, '') : e.target.value)} />
    }
  }
}

/** Textos de ayuda bajo el campo y valores iniciales de un registro nuevo. */
const AYUDAS: Record<string, string> = {
  'bancos.fecha_corte': 'Día al que corresponden los saldos (normalmente el último día del mes).',
  'bancos.banco': 'Nombre del banco, de la caja o de la pasarela. Se completa solo si elige una cuenta registrada.',
  'bancos.ultimos4': 'Solo los 4 últimos dígitos. Sirve para reconocer la cuenta en el extracto y en los reportes.',
  'bancos.tipo_cambio': 'Soles por cada dólar al día del corte.',
  'bancos.saldo_extracto': 'Saldo que muestra el banco en su estado de cuenta.',
  'bancos.saldo_libros': 'Saldo según el registro de la empresa.',
  'bancos.fondos_restringidos': 'Dinero que no se puede usar (garantías, retenciones). Si no hay, escriba 0; si no se sabe, déjelo vacío.',
  'deudas.acreedor': 'Banco, financiera o persona a quien se le debe.',
  'deudas.tipo': 'Por ejemplo: Préstamo bancario, Leasing, Pagaré, Línea de crédito, Tarjeta empresarial.',
  'deudas.moneda': 'Moneda en que se pactó el préstamo. Los importes de abajo se escriben siempre en soles.',
  'deudas.fecha_corte': 'Día al que corresponde el saldo pendiente que está escribiendo.',
  'deudas.garantia': 'Aval, hipoteca, fianza o depósito que respalda el préstamo. Si no hay, déjelo vacío.',
  'deudas.estado_deuda': 'Al día: se paga en fecha. Atrasado: tiene cuotas vencidas. Refinanciado: se cambiaron las condiciones. Cancelado: ya se pagó.',
  'deudas.monto_original': 'Importe que se desembolsó al inicio.',
  'deudas.capital_pendiente': 'Lo que aún falta pagar de capital, sin intereses futuros. Es el dato que usa el resumen de deuda.',
  'deudas.cuota': 'Monto que se paga cada mes (capital + interés).',
  'deudas.tasa': 'Tasa de costo efectivo anual, por ejemplo 18.5.',
  'deudas.proximo_vencimiento': 'Fecha de la próxima cuota. Aparece en el Calendario de vencimientos y genera alertas.',
  'deudas.cuotas_pendientes': 'Cuántas cuotas faltan pagar.',
  'cobros-pagos.tipo': 'Cobrar: un cliente nos debe. Pagar: nosotros le debemos a un proveedor.',
  'cobros-pagos.contraparte': 'Cliente o proveedor. Si ya se registró antes, elíjalo de la lista y se completa su RUC.',
  'cobros-pagos.ruc_contraparte': 'RUC de 11 dígitos. Permite reconocer a la misma contraparte aunque se escriba distinto.',
  'cobros-pagos.vinculada': 'Marque Sí si la contraparte es otra empresa del grupo (se excluye de los saldos con terceros).',
  'cobros-pagos.documento': 'Número de factura, boleta, letra o concepto. No se puede repetir para la misma empresa y tipo.',
  'cobros-pagos.fecha_emision': 'Fecha en que se emitió el documento.',
  'cobros-pagos.fecha_vencimiento': 'Fecha límite de pago. Alimenta la antigüedad, el calendario y las alertas de vencido.',
  'cobros-pagos.fecha_corte': 'Día al que corresponde el saldo que está escribiendo.',
  'cobros-pagos.saldo': 'Lo que falta cobrar o pagar de este documento, en soles. Si ya se pagó una parte, escriba solo lo pendiente.',
  'cobros-pagos.estado_pago': 'Pendiente: sin pagos. Parcial: se pagó una parte. En disputa: hay un reclamo.',
}
const hoy = () => new Date().toLocaleDateString('en-CA')
const DEFECTOS: Record<string, () => Record<string, unknown>> = { bancos: () => ({ fecha_corte: hoy(), moneda: 'PEN' }), deudas: () => ({ fecha_corte: hoy(), moneda: 'PEN', estado_deuda: 'Al día' }), 'cobros-pagos': () => ({ fecha_corte: hoy(), estado_pago: 'Pendiente' }) }
const monto = (v: unknown) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v))
const soles = (n: number) => `S/ ${n.toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

/** Cuentas ya registradas de la empresa: al elegir una se completan banco, últimos 4 dígitos y moneda. */
function CuentaRegistrada({ empresaId, onElegir }: { empresaId: string; onElegir: (c: Fila) => void }) {
  const [cuentas, setCuentas] = useState<Fila[]>([])
  useEffect(() => {
    if (!empresaId) { setCuentas([]); return }
    api<Pagina<Fila>>(`/cuentas?empresa_id=${empresaId}&por_pagina=100`).then((r) => setCuentas(r.data.filter((c) => c.activa !== false))).catch(() => setCuentas([]))
  }, [empresaId])
  return (
    <label className="block text-sm sm:col-span-2">
      <span className="mb-1 block font-medium text-slate-700">Cuenta registrada <span className="font-normal text-slate-400">(opcional)</span></span>
      <select aria-label="Cuenta registrada" className={base} disabled={!empresaId} defaultValue="" onChange={(e) => { const c = cuentas.find((x) => String(x.id) === e.target.value); c && onElegir(c) }}>
        <option value="">{!empresaId ? 'Elija primero la empresa' : cuentas.length ? 'Elegir una cuenta para completar los datos…' : 'Esta empresa aún no tiene cuentas registradas (menú Cuentas)'}</option>
        {cuentas.map((c) => <option key={String(c.id)} value={String(c.id)}>{String(c.nombre)}{c.ultimos4 ? ` ····${c.ultimos4}` : ''} · {String(c.moneda)}</option>)}
      </select>
    </label>
  )
}

/** Vista previa de lo que calculará el sistema con los saldos escritos. */
function ResumenSaldos({ datos }: { datos: Record<string, unknown> }) {
  const ext = monto(datos.saldo_extracto)
  const lib = monto(datos.saldo_libros)
  const res = monto(datos.fondos_restringidos)
  const disp = ext !== null && res !== null ? ext - res : null
  const dif = ext !== null && lib !== null ? Math.round((ext - lib) * 100) / 100 : null
  return (
    <div className="grid gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm sm:col-span-2 sm:grid-cols-2" aria-live="polite">
      <div><div className="text-xs text-slate-500">Disponible (extracto − restringidos)</div><div className="font-semibold tabular-nums">{disp === null ? '— falta un dato' : soles(disp)}</div></div>
      <div><div className="text-xs text-slate-500">Diferencia por conciliar (extracto − libros)</div>
        <div className={cn('font-semibold tabular-nums', dif !== null && dif !== 0 && 'text-amber-700')}>{dif === null ? '— falta un dato' : soles(dif)}</div>
        {dif !== null && dif !== 0 && <div className="text-xs text-amber-700">Quedará una alerta de diferencia por conciliar.</div>}</div>
    </div>
  )
}

interface CuentaPlan { codigo: string; nombre: string; ambito: string; grupo_contable: string | null; clasificacion: string | null; naturaleza: string | null; activa: boolean }

/** Plan de cuentas: sugiere la cuenta y completa su clasificación. Si el perfil no puede verlo, el formulario sigue funcionando sin sugerencias. */
function usePlanCuentas(activo: boolean) {
  const [lista, setLista] = useState<CuentaPlan[]>([])
  useEffect(() => { if (!activo) return; api<Pagina<CuentaPlan>>('/plan-cuentas?por_pagina=200').then((p) => setLista(p.data.filter((x) => x.activa))).catch(() => undefined) }, [activo])
  return lista
}

/** La cuenta del plan que corresponde a lo escrito: la exacta o, si no hay, la más larga que sea su prefijo (7011 → 70). */
function cuentaDelPlan(plan: CuentaPlan[], texto: string): { cuenta: CuentaPlan; exacta: boolean } | null {
  const t = texto.trim()
  if (t.length < 2) return null
  const exacta = plan.find((x) => x.codigo === t)
  if (exacta) return { cuenta: exacta, exacta: true }
  const prefijo = plan.filter((x) => t.startsWith(x.codigo)).sort((a, b) => b.codigo.length - a.codigo.length)[0]
  return prefijo ? { cuenta: prefijo, exacta: false } : null
}

/** Completa lo que falta con lo que indica el plan; no pisa lo que la persona ya eligió. */
function completarDesdePlan(recurso: string, d: Record<string, unknown>, hallada: { cuenta: CuentaPlan; exacta: boolean } | null): Record<string, unknown> {
  if (!hallada) return d
  const c = hallada.cuenta
  const vacio = (k: string) => d[k] === undefined || d[k] === null || d[k] === ''
  const n = { ...d }
  if (hallada.exacta && vacio('concepto_contable')) n.concepto_contable = c.nombre
  if (recurso === 'contab-resultados' && c.ambito === 'Resultados' && c.clasificacion && vacio('clasificacion')) n.clasificacion = c.clasificacion
  if (recurso === 'contab-balances' && c.ambito === 'Balance') {
    if (c.grupo_contable && vacio('grupo_contable')) n.grupo_contable = c.grupo_contable
    if (c.naturaleza && vacio('naturaleza')) n.naturaleza = c.naturaleza
  }
  return n
}

/** Avisa, sin bloquear, cuando la cuenta no está en el plan o cuando la clasificación elegida no coincide con la del plan. */
function AvisoPlan({ recurso, datos, plan }: { recurso: string; datos: Record<string, unknown>; plan: CuentaPlan[] }) {
  const texto = String(datos.cuenta_contable ?? '').trim()
  if (!plan.length || texto.length < 2) return null
  const h = cuentaDelPlan(plan, texto)
  if (!h) return <p className="text-xs text-amber-700 sm:col-span-2">La cuenta {texto} no está en el plan de cuentas. Puede registrarla igual, o pida que la agreguen.</p>
  const c = h.cuenta
  const elegido = recurso === 'contab-resultados' ? datos.clasificacion : datos.grupo_contable
  const sugerido = recurso === 'contab-resultados' ? c.clasificacion : c.grupo_contable
  return (
    <p className={cn('text-xs sm:col-span-2', elegido && sugerido && elegido !== sugerido ? 'text-amber-700' : 'text-slate-500')}>
      Plan de cuentas: {c.codigo} — {c.nombre}{sugerido ? ` (${sugerido})` : ''}.{elegido && sugerido && elegido !== sugerido ? ` Usted eligió ${String(elegido)}: revise que sea correcto.` : ''}
    </p>
  )
}

/** Contrapartes ya registradas: sugiere el nombre y completa el RUC al elegir una. */
function useContrapartes(activo: boolean) {
  const [lista, setLista] = useState<Fila[]>([])
  useEffect(() => { if (!activo) return; api<Pagina<Fila>>('/cobros-pagos?por_pagina=200').then((p) => setLista(p.data)).catch(() => undefined) }, [activo])
  const unicas = new Map<string, Fila>()
  lista.forEach((f) => { if (f.contraparte && !unicas.has(String(f.contraparte))) unicas.set(String(f.contraparte), f) })
  return unicas
}

/** Vista previa del vencimiento de un documento por cobrar o pagar. */
function ResumenDocumento({ datos }: { datos: Record<string, unknown> }) {
  const venc = String(datos.fecha_vencimiento ?? '').slice(0, 10)
  const ref = String(datos.fecha_corte ?? '').slice(0, 10) || hoy()
  const emi = String(datos.fecha_emision ?? '').slice(0, 10)
  const dias = venc ? Math.round((new Date(ref).getTime() - new Date(venc).getTime()) / 86400000) : null
  const cobrar = datos.tipo === 'Cobrar'
  const estado = dias === null ? '— falta la fecha de vencimiento' : dias > 0 ? `Vencido hace ${dias} día${dias === 1 ? '' : 's'}` : dias === 0 ? 'Vence hoy' : `Vence en ${-dias} día${dias === -1 ? '' : 's'}`
  return (
    <div className="grid gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm sm:col-span-2 sm:grid-cols-2" aria-live="polite">
      <div><div className="text-xs text-slate-500">Situación al día del corte</div><div className={cn('font-semibold', dias !== null && dias > 0 && 'text-red-700')}>{estado}</div></div>
      <div><div className="text-xs text-slate-500">{cobrar ? 'Se espera cobrar' : datos.tipo === 'Pagar' ? 'Se debe pagar' : 'Importe pendiente'}</div><div className="font-semibold tabular-nums">{monto(datos.saldo) === null ? '— falta un dato' : soles(monto(datos.saldo) as number)}</div></div>
      {venc && emi && venc < emi && <p className="text-xs text-amber-700 sm:col-span-2">El vencimiento es anterior a la emisión: revise las fechas.</p>}
      {dias !== null && dias > 0 && <p className="text-xs text-amber-700 sm:col-span-2">Aparecerá como vencido en la Antigüedad de cuentas y en el Resumen de Tesorería.</p>}
    </div>
  )
}

/** Vista previa de un préstamo: avance de pago y aviso de datos que no cuadran. */
function ResumenPrestamo({ datos }: { datos: Record<string, unknown> }) {
  const orig = monto(datos.monto_original)
  const pend = monto(datos.capital_pendiente)
  const cuota = monto(datos.cuota)
  const n = monto(datos.cuotas_pendientes)
  const pagado = orig !== null && pend !== null && orig > 0 ? Math.round((1 - pend / orig) * 100) : null
  const faltante = cuota !== null && n !== null ? cuota * n : null
  const incoherente = orig !== null && pend !== null && pend > orig
  const bajo = faltante !== null && pend !== null && faltante < pend
  return (
    <div className="grid gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm sm:col-span-2 sm:grid-cols-2" aria-live="polite">
      <div><div className="text-xs text-slate-500">Avance de pago (1 − pendiente / original)</div><div className="font-semibold tabular-nums">{pagado === null ? '— falta un dato' : `${pagado}% pagado`}</div></div>
      <div><div className="text-xs text-slate-500">Cuotas restantes (cuota × cuotas pendientes)</div><div className="font-semibold tabular-nums">{faltante === null ? '— falta un dato' : soles(faltante)}</div></div>
      {incoherente && <p className="text-xs text-amber-700 sm:col-span-2">El capital pendiente es mayor que el monto original: revise los importes.</p>}
      {bajo && <p className="text-xs text-amber-700 sm:col-span-2">Las cuotas restantes suman menos que el capital pendiente: revise la cuota o la cantidad de cuotas.</p>}
    </div>
  )
}

type SocioFila = { id?: number; socio: string; socio_empresa_id: string; tipo_persona: string; participacion_directa: string; cargo: string; aportes: string; bloqueado?: boolean }
const vacio = (): SocioFila => ({ socio: '', socio_empresa_id: '', tipo_persona: '', participacion_directa: '', cargo: '', aportes: '' })
const cel = 'w-full rounded-[10px] border border-slate-200 bg-white bg-white px-2 py-1.5 text-sm outline-none focus:border-corp focus:ring-2 focus:ring-corp/20'

/** Socios y accionistas de la razón social, que se registran junto con la ficha. */
function SociosEditor({ filas, onChange, cargando, empresas, propiaId }: { filas: SocioFila[]; onChange: (f: SocioFila[]) => void; cargando: boolean; empresas: EmpresaMin[]; propiaId?: number }) {
  const [personas, setPersonas] = useState<string[]>([])
  // Personas ya registradas: al escribir se sugieren para no crear la misma persona con otra grafía.
  useEffect(() => { api<Pagina<Fila>>('/personas?por_pagina=200').then((p) => setPersonas(p.data.map((x) => String(x.nombre)))).catch(() => undefined) }, [])
  const total = Math.round(filas.reduce((a, f) => a + (Number(f.participacion_directa) || 0), 0) * 100) / 100
  const act = (i: number, k: keyof SocioFila, v: string) => onChange(filas.map((f, j) => (j === i ? { ...f, [k]: v } : f)))
  const elegirEmpresa = (i: number, id: string) => onChange(filas.map((f, j) => {
    if (j !== i) return f
    const e = empresas.find((x) => String(x.id) === id)
    return id && e ? { ...f, socio_empresa_id: id, socio: e.razon_social, tipo_persona: 'Jurídica' } : { ...f, socio_empresa_id: '' }
  }))
  const estado = !filas.length ? null : total > 100 ? { t: `Suma ${total} %: no puede pasar de 100 %`, c: 'text-red-700' } : total < 100 ? { t: `Suma ${total} %: falta registrar ${Math.round((100 - total) * 100) / 100} %`, c: 'text-amber-700' } : { t: 'Suma 100 %', c: 'text-emerald-700' }
  return (
    <Seccion titulo="Socios y accionistas">
      <datalist id="personas-sug">{personas.map((n) => <option key={n} value={n} />)}</datalist>
      {cargando ? <p className="text-sm text-slate-400">Cargando socios…</p> : (
        <div className="rounded-lg border border-slate-200">
          {filas.length > 0 && (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[640px] text-sm">
                <thead className="bg-slate-50 text-left text-xs text-slate-500"><tr><th className="px-3 py-2 font-medium">Socio / accionista</th><th className="px-2 py-2 font-medium">Tipo</th><th className="w-24 px-2 py-2 font-medium">% directo</th><th className="px-2 py-2 font-medium">Cargo</th><th className="w-28 px-2 py-2 font-medium">Aporte (S/)</th><th className="w-10" /></tr></thead>
                <tbody className="divide-y divide-slate-100">
                  {filas.map((f, i) => (
                    <tr key={f.id ?? `n${i}`} className={f.bloqueado ? 'bg-slate-50 text-slate-500' : ''}>
                      <td className="px-3 py-1.5">
                        <input aria-label="Socio o accionista" list="personas-sug" className={cel} value={f.socio} disabled={f.bloqueado || !!f.socio_empresa_id} onChange={(e) => act(i, 'socio', e.target.value)} />
                        <select aria-label="Empresa del grupo que es socia" className="mt-1 w-full rounded border border-slate-200 bg-white px-1.5 py-1 text-xs text-slate-500" value={f.socio_empresa_id} disabled={f.bloqueado} onChange={(e) => elegirEmpresa(i, e.target.value)}>
                          <option value="">Persona o empresa externa</option>
                          {empresas.filter((e) => e.id !== propiaId).map((e) => <option key={e.id} value={e.id}>Empresa del grupo: {e.razon_social}</option>)}
                        </select>
                      </td>
                      <td className="px-2 py-1.5"><select aria-label="Tipo de persona" className={cel} value={f.tipo_persona} disabled={f.bloqueado} onChange={(e) => act(i, 'tipo_persona', e.target.value)}><option value="">—</option><option>Natural</option><option>Jurídica</option></select></td>
                      <td className="px-2 py-1.5"><input aria-label="Participación directa" type="number" min="0" max="100" step="any" className={cn(cel, 'tabular-nums')} value={f.participacion_directa} disabled={f.bloqueado} onChange={(e) => act(i, 'participacion_directa', e.target.value)} /></td>
                      <td className="px-2 py-1.5"><input aria-label="Cargo" className={cel} value={f.cargo} disabled={f.bloqueado} onChange={(e) => act(i, 'cargo', e.target.value)} /></td>
                      <td className="px-2 py-1.5"><input aria-label="Aporte" type="number" step="any" className={cn(cel, 'tabular-nums')} value={f.aportes} disabled={f.bloqueado} onChange={(e) => act(i, 'aportes', e.target.value)} /></td>
                      <td className="px-2 py-1.5 text-center">{f.bloqueado ? <span title="Validado: no se modifica" className="text-xs">🔒</span> : <button type="button" aria-label="Quitar socio" className="text-slate-400 hover:text-red-600" onClick={() => onChange(filas.filter((_, j) => j !== i))}><Trash2 size={15} /></button>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
            <button type="button" className="inline-flex items-center gap-1.5 text-sm font-medium text-corp hover:underline" onClick={() => onChange([...filas, vacio()])}>{filas.length ? <Plus size={15} /> : <Users size={15} />}Agregar socio o accionista</button>
            {estado ? <span className={cn('text-xs font-medium', estado.c)}>{estado.t}</span> : <span className="text-xs text-slate-400">Si aún no se conocen, puede dejarlo vacío y completarlo después.</span>}
          </div>
        </div>
      )}
    </Seccion>
  )
}

function datosIniciales(inicial: Fila | null, recurso: string): Record<string, unknown> {
  return inicial ? { ...inicial } : (DEFECTOS[recurso]?.() ?? {})
}

/** Formulario de alta y edición, ordenado por secciones según el esquema del servidor. */
export function FormularioRegistro({ recurso, def, empresas, inicial, onGuardado, onCancelar }: {
  recurso: string; def: RecursoEsquema; empresas: EmpresaMin[]; inicial: Fila | null
  onGuardado: (editado: boolean) => void; onCancelar: () => void
}) {
  const [datos, setDatos] = useState<Record<string, unknown>>(datosIniciales(inicial, recurso))
  const [error, setError] = useState('')
  const [erroresCampo, setErroresCampo] = useState<Record<string, string>>({})
  const inicialJson = useRef(JSON.stringify(datosIniciales(inicial, recurso)))
  const [guardando, setGuardando] = useState(false)
  const [archivo, setArchivo] = useState<File | null>(null)
  const [quitarActual, setQuitarActual] = useState(false)
  const [idGuardado, setIdGuardado] = useState<number | null>(null)
  // Un campo con error se marca (aria-invalid), se enlaza a su mensaje y el foco va al primero.
  useEffect(() => {
    document.querySelectorAll('[aria-invalid="true"]').forEach((el) => { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby') })
    const claves = Object.keys(erroresCampo)
    claves.forEach((k) => { const el = document.getElementById(`f-${k}`); el?.setAttribute('aria-invalid', 'true'); el?.setAttribute('aria-describedby', `e-${k}`) })
    claves.map((k) => document.getElementById(`f-${k}`)).find(Boolean)?.focus()
  }, [erroresCampo])
  const listas = useListas()
  const conSocios = recurso === 'empresas'
  const contrapartes = useContrapartes(recurso === 'cobros-pagos')
  const contable = recurso === 'contab-resultados' || recurso === 'contab-balances'
  const plan = usePlanCuentas(contable)
  // Si el plan llega después de que se escribió la cuenta, se completa entonces.
  useEffect(() => { if (contable && plan.length) setDatos((d) => completarDesdePlan(recurso, d, cuentaDelPlan(plan, String(d.cuenta_contable ?? '')))) }, [plan, contable, recurso])
  const [lectura, setLectura] = useState<{ n: number; avisos: string[]; nombres: string[] } | null>(null)
  const [leyendo, setLeyendo] = useState(false)
  async function leerRuc(f: File | null) {
    if (!f) return
    setError(''); setLectura(null); setLeyendo(true)
    try {
      const fd = new FormData()
      fd.append('archivo', f)
      const r = await api<{ campos: Record<string, string>; avisos: string[] }>('/empresas/leer-ruc', { method: 'POST', body: fd })
      const claves = Object.keys(r.campos)
      if (claves.length) {
        setDatos((d) => {
          const nuevo = { ...d }
          // En una ficha existente solo se completan los campos vacíos; en una nueva se precarga todo lo hallado.
          for (const k of claves) if (!inicial || nuevo[k] === undefined || nuevo[k] === null || nuevo[k] === '') nuevo[k] = r.campos[k]
          return nuevo
        })
        if (!archivo) setArchivo(f)
      }
      setLectura({ n: claves.length, avisos: r.avisos, nombres: claves.map((k) => def.campos.find((c) => c.clave === k)?.etiqueta ?? k) })
    } catch (err) { setError(err instanceof Error ? err.message : 'No se pudo leer el PDF') } finally { setLeyendo(false) }
  }
  const [socios, setSocios] = useState<SocioFila[]>([])
  const [sociosListos, setSociosListos] = useState(!conSocios || !inicial)
  useEffect(() => {
    if (!conSocios || !inicial) return
    let vivo = true
    api<Pagina<Fila>>(`/socios?empresa_id=${inicial.id}&por_pagina=200`).then((p) => {
      if (!vivo) return
      setSocios(p.data.map((x) => ({ id: x.id, socio: String(x.socio ?? ''), socio_empresa_id: x.socio_empresa_id ? String(x.socio_empresa_id) : '', tipo_persona: String(x.tipo_persona ?? ''), participacion_directa: x.participacion_directa == null ? '' : String(Number(x.participacion_directa)), cargo: String(x.cargo ?? ''), aportes: x.aportes == null ? '' : String(Number(x.aportes)), bloqueado: !['Registrado', 'Observado'].includes(String(x.estado)) })))
      setSociosListos(true)
    }).catch(() => { if (vivo) setError('No se pudieron cargar los socios; no se podrán modificar en esta edición.') })
    return () => { vivo = false }
  }, [conSocios, inicial])
  const formId = `form-${recurso}`

  async function guardar(e: FormEvent) {
    e.preventDefault()
    setError(''); setErroresCampo({}); setGuardando(true)
    try {
      let id = idGuardado ?? inicial?.id ?? null
      if (id === null || !idGuardado) {
        const cuerpo: Record<string, unknown> = armarCuerpo()
        if (conSocios && sociosListos) {
          cuerpo.socios = socios.filter((x) => x.id || x.socio.trim() || x.participacion_directa || x.cargo.trim() || x.aportes).map((x) => ({
            id: x.id, socio: x.socio.trim(), socio_empresa_id: x.socio_empresa_id ? Number(x.socio_empresa_id) : null, tipo_persona: x.tipo_persona || null, cargo: x.cargo.trim() || null,
            participacion_directa: x.participacion_directa === '' ? null : Number(x.participacion_directa), aportes: x.aportes === '' ? null : Number(x.aportes),
          }))
        }
        const r = await api<Fila>(inicial ? `/${recurso}/${inicial.id}` : `/${recurso}`, { method: inicial ? 'PUT' : 'POST', body: JSON.stringify(cuerpo) })
        id = r.id
        setIdGuardado(id)
      }
      if (archivo) {
        const f = new FormData()
        f.append('archivo', archivo)
        await api(`/${recurso}/${id}/sustento`, { method: 'POST', body: f })
      } else if (quitarActual && inicial?.tiene_archivo) {
        await api(`/${recurso}/${id}/sustento`, { method: 'DELETE' })
      }
      onGuardado(!!inicial)
    } catch (err) {
      if (err instanceof ApiError && err.status === 422 && err.body.errors) {
        setErroresCampo(Object.fromEntries(Object.entries(err.body.errors as Record<string, string[]>).map(([k, v]) => [k, v[0]])))
      }
      const m = err instanceof Error ? err.message : 'No se pudo guardar'
      setError(idGuardado || (inicial && archivo) ? `El registro se guardó, pero el archivo no se pudo adjuntar: ${m}` : m)
    } finally { setGuardando(false) }
  }

  function armarCuerpo() {
    const cuerpo: Record<string, unknown> = {}
    for (const c of def.campos) {
      const v = datos[c.clave]
      if (v === undefined) continue
      cuerpo[c.clave] = v === '' ? null : c.tipo === 'bool' ? v === '1' || v === true || v === 1 : v
    }
    return cuerpo
  }

  return (
    <Modal eyebrow={def.titulo} titulo={inicial ? 'Editar registro' : 'Nuevo registro'} cerrarConEsc={!guardando && JSON.stringify(datos) === inicialJson.current && !archivo} onClose={onCancelar}
      subtitulo={inicial ? <Etapas estado={inicial.estado} /> : 'Complete los datos. Los campos con * son obligatorios.'}
      pie={<>
        {error && <div className="w-full" role="alert"><Aviso>{error}</Aviso></div>}
        <span className="mr-auto text-xs text-slate-500">No se asume cero: si un dato no se conoce, déjelo vacío.</span>
        <Boton type="button" variante="borde" onClick={onCancelar}>Cancelar</Boton>
        <Boton type="submit" form={formId} disabled={guardando}>{guardando ? 'Guardando…' : inicial ? 'Guardar cambios' : 'Guardar registro'}</Boton>
      </>}>
      <form id={formId} onSubmit={(e) => void guardar(e)}>
        {conSocios && (
          <div className="mb-5 rounded-lg border border-dashed border-corp/40 bg-corp/5 px-4 py-3">
            <label className="flex cursor-pointer flex-wrap items-center gap-3 text-sm">
              <FileSearch size={18} className="text-corp" />
              <span className="font-medium text-slate-800">Precargar desde la ficha RUC (PDF de SUNAT)</span>
              <span className="text-xs text-slate-500">{leyendo ? 'Leyendo…' : 'Opcional. El sistema lee el texto del PDF en el servidor y propone los datos; usted los revisa antes de guardar.'}</span>
              <input type="file" accept="application/pdf,.pdf" className="sr-only" disabled={leyendo} onChange={(e) => { void leerRuc(e.target.files?.[0] ?? null); e.target.value = '' }} />
            </label>
            {lectura && (
              <div className="mt-2 text-xs" role="status">
                {lectura.n ? <p className="text-emerald-800">Se precargaron {lectura.n} campo(s): {lectura.nombres.join(', ')}. Revíselos; el PDF quedó como archivo de sustento.</p> : <p className="text-amber-800">No se pudo precargar ningún dato.</p>}
                {lectura.avisos.map((a) => <p key={a} className="text-amber-800">{a}</p>)}
              </div>
            )}
          </div>
        )}
        {agrupar(def.campos).map(([sec, campos]) => (
          <div key={sec}>
          {conSocios && sec === 'Sustento y observaciones' && <SociosEditor filas={socios} onChange={setSocios} cargando={!sociosListos} empresas={empresas} propiaId={inicial?.id} />}
          <Seccion titulo={sec}>
            <div className="grid gap-x-4 gap-y-3.5 sm:grid-cols-2">
              {contable && <datalist id="plan-cuentas-sug">{plan.filter((x) => x.ambito === (recurso === 'contab-resultados' ? 'Resultados' : 'Balance')).map((x) => <option key={x.codigo} value={x.codigo}>{x.nombre}</option>)}</datalist>}
              {contable && sec === 'Cuenta' && <AvisoPlan recurso={recurso} datos={datos} plan={plan} />}
              {recurso === 'cobros-pagos' && <datalist id="contrapartes">{[...contrapartes.keys()].map((n) => <option key={n} value={n} />)}</datalist>}
              {recurso === 'bancos' && sec === 'Cuenta' && !inicial && <CuentaRegistrada empresaId={String(datos.empresa_id ?? '')} onElegir={(c) => setDatos((d) => ({ ...d, banco: String(c.entidad || c.nombre || ''), ultimos4: c.ultimos4 ?? '', moneda: String(c.moneda || 'PEN') }))} />}
              {campos.filter((c) => !(recurso === 'bancos' && c.clave === 'tipo_cambio' && datos.moneda !== 'USD')).map((c) => {
                const ayuda = AYUDAS[`${recurso}.${c.clave}`]
                const dolares = recurso === 'bancos' && c.clave === 'tipo_cambio'
                return (
                  <label key={c.clave} htmlFor={`f-${c.clave}`} className={cn('block text-sm', c.tipo === 'largo' && 'sm:col-span-2')}>
                    <span className="mb-1 block font-medium text-slate-700">{c.etiqueta}{(c.requerido || dolares) && <span className="text-red-600"> *</span>}</span>
                    <Control c={dolares ? { ...c, requerido: true } : c} valor={datos[c.clave]} empresas={empresas} listas={listas} empresaId={String(datos.empresa_id ?? '')} onChange={(v) => setDatos(contable && c.clave === 'cuenta_contable' ? completarDesdePlan(recurso, { ...datos, cuenta_contable: v }, cuentaDelPlan(plan, v)) : { ...datos, [c.clave]: v, ...(c.tipo === 'empresa' ? { marca_id: '' } : {}), ...(recurso === 'bancos' && c.clave === 'moneda' && v !== 'USD' ? { tipo_cambio: '' } : {}), ...(recurso === 'cobros-pagos' && c.clave === 'contraparte' && !inicial && contrapartes.has(v) && !datos.ruc_contraparte ? { ruc_contraparte: contrapartes.get(v)?.ruc_contraparte ?? '', vinculada: contrapartes.get(v)?.vinculada ? '1' : '0' } : {}) })} />
                    {erroresCampo[c.clave] && <span id={`e-${c.clave}`} className="mt-1 block text-xs font-medium text-red-700">{erroresCampo[c.clave]}</span>}
                    {ayuda && <span className="mt-1 block text-xs text-slate-400">{ayuda}</span>}
                  </label>
                )
              })}
              {recurso === 'bancos' && sec === 'Saldos' && (<>
                {datos.moneda === 'USD' && <p className="text-xs text-amber-700 sm:col-span-2">Cuenta en dólares: escriba los saldos ya convertidos a soles con el tipo de cambio del día.</p>}
                <ResumenSaldos datos={datos} />
              </>)}
              {recurso === 'cobros-pagos' && sec === 'Fechas e importe' && <ResumenDocumento datos={datos} />}
              {recurso === 'deudas' && sec === 'Importes y plazos' && <ResumenPrestamo datos={datos} />}
              {sec === 'Sustento y observaciones' && (
                <div className="text-sm sm:col-span-2">
                  <span className="mb-1 block font-medium text-slate-700">Archivo de sustento</span>
                  {inicial?.tiene_archivo && !quitarActual && !archivo && (
                    <div className="mb-2 flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2">
                      <FileText className="size-4 text-corp" /><span className="min-w-0 flex-1 truncate">{inicial.sustento_nombre}</span>
                      <button type="button" className="inline-flex items-center gap-1 text-xs text-red-600 hover:underline" onClick={() => setQuitarActual(true)}><Trash2 className="size-3.5" />Quitar</button>
                    </div>
                  )}
                  {quitarActual && !archivo && <p className="mb-2 text-xs text-amber-700">El archivo actual se quitará al guardar.</p>}
                  <label className="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed border-slate-200 bg-white px-3 py-3 transition hover:border-corp hover:bg-slate-50">
                    <Paperclip className="size-4 text-slate-500" />
                    <span className="min-w-0 flex-1 truncate text-slate-600">{archivo ? archivo.name : inicial?.tiene_archivo ? 'Reemplazar archivo…' : 'Seleccionar archivo…'}</span>
                    <span className="text-xs text-slate-400">PDF, imagen, Excel o Word · máx. 10 MB</span>
                    <input type="file" className="sr-only" accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.docx,.doc"
                      onChange={(e) => {
                        const f = e.target.files?.[0] ?? null
                        if (f && f.size > 10 * 1024 * 1024) { setError('El archivo no debe pesar más de 10 MB.'); e.target.value = ''; return }
                        setError(''); setArchivo(f)
                      }} />
                  </label>
                  {archivo && <button type="button" className="mt-1 text-xs text-slate-500 hover:underline" onClick={() => setArchivo(null)}>Quitar selección</button>}
                </div>
              )}
            </div>
          </Seccion>
          </div>
        ))}
      </form>
    </Modal>
  )
}

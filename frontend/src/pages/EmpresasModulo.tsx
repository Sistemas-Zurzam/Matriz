import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react'
import { Spinner } from '@/components/Cargando'
import { useSearchParams } from 'react-router-dom'
import { BarraCompletitud } from '@/components/Completitud'
import { completitud } from '@/lib/completitud'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { Ficha } from '@/components/Ficha'
import { FormularioRegistro } from '@/components/FormularioRegistro'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { armarEstructura, hayCadena, participacionEfectiva } from '@/lib/propiedad'
import { api, type EmpresaMin, type Esquema, type Fila, type Pagina } from '@/lib/api'
import { importe } from '@/lib/formato'
import { RegistrosTabla, cargarEsquema, olvidarEsquema } from '@/pages/Registros'
import { cn } from '@/lib/utils'

type Emp = Fila & EmpresaMin & Record<string, unknown>
type Relacion = { origen: number; destino: number; importe: number; movimientos: number }

const PESTANAS = [
  ['fichas', 'Fichas por razón social'],
  ['registro', 'Registro de empresas'],
  ['socios', 'Socios'],
  ['estructura', 'Estructura y relaciones'],
  ['marcas', 'Marcas y catálogos'],
] as const

const num = (v: unknown) => (v === null || v === undefined || v === '' ? 0 : Number(v))
const lista = <T,>(p: Pagina<T>) => p.data

function useDatos() {
  const [d, setD] = useState<{ empresas: Emp[]; socios: Fila[]; marcas: Fila[]; relaciones: Relacion[]; esquema: Esquema } | null>(null)
  const [error, setError] = useState('')
  const recargar = useCallback(async () => {
    try {
      const [empresas, socios, marcas, rel, esquema] = await Promise.all([
        api<Pagina<Emp>>('/empresas?por_pagina=200'), api<Pagina<Fila>>('/socios?por_pagina=200'), api<Pagina<Fila>>('/marcas?por_pagina=200'),
        api<{ transferencias: Relacion[] }>('/relaciones'), cargarEsquema(),
      ])
      setD({ empresas: lista(empresas), socios: lista(socios), marcas: lista(marcas), relaciones: rel.transferencias, esquema })
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cargar') }
  }, [])
  useEffect(() => { void recargar() }, [recargar])
  return { d, error, recargar }
}

/** Suma de participación directa por empresa. Sin socios registrados no se afirma nada. */
function participacion(socios: Fila[], empresaId: number) {
  const s = socios.filter((x) => x.empresa_id === empresaId)
  return { n: s.length, total: s.reduce((a, x) => a + num(x.participacion_directa), 0) }
}

function AvisoParticipacion({ n, total }: { n: number; total: number }) {
  if (!n) return <span className="text-slate-400">Sin socios registrados</span>
  const t = Math.round(total * 100) / 100
  if (t === 100) return <span className="text-emerald-700">Participación completa (100 %)</span>
  return <span className="text-amber-700">{t < 100 ? `Participación incompleta: falta registrar ${Math.round((100 - t) * 100) / 100} %` : `La participación suma ${t} %, excede 100 %`}</span>
}

/** Costo mensual de estructura: solo se totaliza si están los tres componentes; nunca se asume cero. */
function costos(e: Emp) {
  const partes = [['administrativo', e.costo_adm_mensual], ['contable-tributario', e.costo_tributario_mensual], ['laboral', e.costo_laboral_mensual]] as const
  const falta = partes.filter(([, v]) => v === null || v === undefined || v === '').map(([n]) => n)
  const registrados = partes.filter(([, v]) => v !== null && v !== undefined && v !== '')
  return { falta, registrados, total: falta.length ? null : partes.reduce((a, [, v]) => a + num(v), 0) }
}

function Fichas({ empresas, socios, marcas, esquema, recargar }: { empresas: Emp[]; socios: Fila[]; marcas: Fila[]; esquema: Esquema; recargar: () => Promise<void> }) {
  const [abierta, setAbierta] = useState<Emp | null>(null)
  const [editando, setEditando] = useState<Emp | null>(null)
  const def = esquema.empresas
  const [f, setF] = useState({ q: '', condicion: '', operativo: '', marca: '', incompletas: false })
  const opciones = (clave: string) => def?.campos.find((c) => c.clave === clave)?.opciones ?? []
  const marcasGrupo = useMemo(() => {
    const m = new Set<string>()
    marcas.forEach((x) => m.add(String(x.nombre)))
    return [...m].sort((a, b) => a.localeCompare(b))
  }, [marcas])
  const marcasDe = (e: Emp) => marcas.filter((m) => m.empresa_id === e.id).map((m) => String(m.nombre))
  const visibles = useMemo(() => {
    const t = f.q.trim().toLowerCase()
    return [...empresas].filter((e) =>
      (!t || e.razon_social.toLowerCase().includes(t) || e.ruc.includes(t) || String(e.nombre_comercial ?? '').toLowerCase().includes(t))
      && (!f.condicion || e.condicion_tributaria === f.condicion) && (!f.operativo || e.estado_operativo === f.operativo)
      && (!f.marca || marcasDe(e).includes(f.marca))
      && (!f.incompletas || completitud(e, socios.filter((x) => x.empresa_id === e.id)).porcentaje < 100),
    ).sort((a, b) => a.razon_social.localeCompare(b.razon_social))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [empresas, socios, marcas, f])
  const hayFiltro = !!(f.q || f.condicion || f.operativo || f.marca || f.incompletas)
  const sel = 'rounded-[20px] border border-slate-100 bg-white px-2.5 py-2 text-sm shadow-sm'
  if (!empresas.length) return <Aviso tipo="info">Aún no hay empresas registradas. Use la pestaña «Registro de empresas» o cargue el Excel.</Aviso>
  return (
    <>
      <div className="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-100 bg-white p-3">
        <label className="min-w-56 flex-1 text-xs text-slate-500">Buscar<input value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} placeholder="Razón social, nombre comercial o RUC" className={cn(sel, 'mt-1 block w-full')} /></label>
        <label className="text-xs text-slate-500">Condición tributaria<select value={f.condicion} onChange={(e) => setF({ ...f, condicion: e.target.value })} className={cn(sel, 'mt-1 block')}><option value="">Todas</option>{opciones('condicion_tributaria').map((o) => <option key={o}>{o}</option>)}</select></label>
        <label className="text-xs text-slate-500">Estado operativo<select value={f.operativo} onChange={(e) => setF({ ...f, operativo: e.target.value })} className={cn(sel, 'mt-1 block')}><option value="">Todos</option>{opciones('estado_operativo').map((o) => <option key={o}>{o}</option>)}</select></label>
        <label className="text-xs text-slate-500">Marca<select value={f.marca} onChange={(e) => setF({ ...f, marca: e.target.value })} className={cn(sel, 'mt-1 block')}><option value="">Todas</option>{marcasGrupo.map((o) => <option key={o}>{o}</option>)}</select></label>
        <label className="flex items-center gap-2 pb-2 text-sm text-slate-700"><input type="checkbox" checked={f.incompletas} onChange={(e) => setF({ ...f, incompletas: e.target.checked })} />Solo fichas incompletas</label>
        <div className="ml-auto flex items-center gap-3 pb-2 text-sm text-slate-600" aria-live="polite">
          <span>{hayFiltro ? `Mostrando ${visibles.length} de ${empresas.length} empresas` : `${empresas.length} empresa(s)`}</span>
          {hayFiltro && <button type="button" className="text-corp hover:underline" onClick={() => setF({ q: '', condicion: '', operativo: '', marca: '', incompletas: false })}>Limpiar filtros</button>}
        </div>
      </div>
      {!visibles.length && <Aviso tipo="info">Ninguna empresa coincide con los filtros.</Aviso>}
      <div className="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
        {visibles.map((e) => {
          const ms = marcas.filter((m) => m.empresa_id === e.id).map((m) => String(m.nombre))
          const ss = socios.filter((s) => s.empresa_id === e.id)
          const p = participacion(socios, e.id)
          const c = costos(e)
          return (
            <article key={e.id} className="flex flex-col rounded-xl border border-slate-100 bg-white">
              <header className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                <h2 className="mr-auto font-semibold">{e.razon_social}</h2>
                {e.estado_ruc ? <Chip valor={String(e.estado_ruc)} /> : null}<Chip valor={e.estado} />
                <Boton variante="borde" className="!px-2.5 !py-1 text-xs" onClick={() => setAbierta(e)}>Ficha completa</Boton>
              </header>
              <dl className="grid grid-cols-[9.5rem_1fr] gap-x-3 gap-y-2.5 p-4 text-sm">
                <dt className="text-slate-500">RUC</dt><dd className="font-mono">{e.ruc}</dd>
                <dt className="text-slate-500">Marcas que administra</dt><dd>{ms.length ? ms.join(', ') : '—'}</dd>
                <dt className="text-slate-500">Condición</dt><dd>{e.condicion_tributaria ? <Chip valor={String(e.condicion_tributaria)} /> : '—'}</dd>
                <dt className="text-slate-500">Régimen tributario / laboral</dt><dd>{String(e.regimen_tributario ?? '—')} · {String(e.regimen_laboral ?? '—')}</dd>
                <dt className="text-slate-500">Servicios que presta</dt><dd>{String(e.servicios_presta ?? '—')}</dd>
                <dt className="text-slate-500">Servicios que recibe</dt><dd>{String(e.servicios_recibe ?? '—')}</dd>
                <dt className="text-slate-500">Socios registrados</dt>
                <dd>{ss.length ? <ul>{ss.map((s) => <li key={s.id}>{String(s.socio)} · {num(s.participacion_directa)} %</li>)}</ul> : '—'}<div className="mt-0.5 text-xs"><AvisoParticipacion {...p} /></div></dd>
                <dt className="text-slate-500">Última revisión</dt><dd>{String(e.fecha_ultima_revision ?? '').slice(0, 10).split('-').reverse().join('/') || '—'}</dd>
              </dl>
              <div className="border-t border-slate-100 px-4 py-3"><BarraCompletitud empresa={e} socios={ss} /></div>
              <div className="mt-auto border-t border-slate-100 p-4">
                <div className="mb-2 text-[11px] font-medium tracking-[0.08em] text-slate-400 uppercase">Costo de mantener la razón social</div>
                {!c.registrados.length ? <p className="text-sm text-slate-400">Sin costos de estructura registrados (no se asume cero).</p> : (
                  <div className="grid grid-cols-2 gap-3">
                    <div className="rounded-lg border border-slate-200 border-l-[3px] border-l-corp p-3">
                      <div className="text-xs text-slate-500">Costo mensual de estructura</div>
                      {c.total === null ? <div className="text-sm font-medium text-amber-700">Incompleto</div> : <div className="text-lg font-semibold tabular-nums">S/ {importe(c.total)}</div>}
                      <div className="mt-0.5 text-xs text-slate-400">{c.total === null ? `Falta: ${c.falta.join(', ')}` : 'Administrativo, contable-tributario y laboral'}</div>
                    </div>
                    <div className="rounded-lg border border-slate-200 border-l-[3px] border-l-corp p-3">
                      <div className="text-xs text-slate-500">Costo anual</div>
                      {c.total === null ? <div className="text-sm font-medium text-slate-400">—</div> : <div className="text-lg font-semibold tabular-nums">S/ {importe(c.total * 12)}</div>}
                    </div>
                  </div>
                )}
              </div>
            </article>
          )
        })}
      </div>
      {abierta && def && (
        <Ficha eyebrow="Empresas y razones sociales" titulo={abierta.razon_social} subtitulo={`RUC ${abierta.ruc}`} def={def} recurso="empresas" fila={abierta} empresas={empresas} onClose={() => setAbierta(null)}
          onEditar={def.acciones.includes('editar') ? (f) => { setEditando(f as Emp); setAbierta(null) } : undefined} onCambio={() => void recargar()} />
      )}
      {editando && def && (
        <FormularioRegistro recurso="empresas" def={def} empresas={empresas} inicial={editando} onCancelar={() => setEditando(null)}
          onGuardado={() => { setEditando(null); void recargar() }} />
      )}
    </>
  )
}

function Estructura({ empresas, socios, relaciones }: { empresas: Emp[]; socios: Fila[]; relaciones: Relacion[] }) {
  const est = useMemo(() => armarEstructura(empresas, socios), [empresas, socios])
  const efectiva = useMemo(() => participacionEfectiva(empresas, socios), [empresas, socios])
  const col = 210, filaAlto = 130
  const filas = Array.from({ length: est.niveles }, (_, n) => est.nodos.filter((x) => x.nivel === n))
  const ancho = Math.max(1, ...filas.map((f) => f.length)) * col
  const alto = est.niveles * filaAlto + 40
  const pos = new Map<string, { x: number; y: number }>()
  filas.forEach((f, n) => f.forEach((nodo, i) => pos.set(nodo.id, { x: (ancho / f.length) * (i + 0.5), y: 40 + n * filaAlto })))
  const corto = (t: string, n = 24) => (t.length > n ? `${t.slice(0, n - 1)}…` : t)
  const nom = (id: number) => empresas.find((e) => e.id === id)?.razon_social ?? `#${id}`
  const idsRel = [...new Set(relaciones.flatMap((r) => [r.origen, r.destino]))]
  const mapa = new Map(relaciones.map((r) => [`${r.origen}-${r.destino}`, r]))
  const conCadena = hayCadena(socios)

  return (
    <div className="space-y-5">
      <section className="rounded-xl border border-slate-100 bg-white p-4">
        <h2 className="mb-3 font-semibold">Estructura societaria</h2>
        {!socios.length ? <Aviso tipo="info">Aún no hay socios registrados. Se registran dentro de la ficha de cada empresa o con la hoja «Socios» del Excel.</Aviso> : (
          <div className="overflow-x-auto">
            <svg viewBox={`0 0 ${ancho} ${alto}`} width={ancho} height={alto} role="img" aria-label="Socios y las razones sociales en las que participan" className="mx-auto">
              {est.aristas.map((r) => {
                const a = pos.get(r.de), b = pos.get(r.a)
                if (!a || !b) return null
                const mx = a.x + (b.x - a.x) * 0.4, my = a.y + 28 + (b.y - a.y - 28) * 0.4
                return (
                  <g key={r.id}>
                    <line x1={a.x} y1={a.y + 28} x2={b.x} y2={b.y - 4} stroke="#94a3b8" strokeWidth={1.5} />
                    <rect x={mx - 24} y={my - 11} width={48} height={22} rx={5} fill="#fff" stroke="#cbd5e1" />
                    <text x={mx} y={my + 4} textAnchor="middle" fontSize={12} fill="#334155">{r.pct === null ? '—' : `${r.pct}%`}</text>
                  </g>
                )
              })}
              {est.nodos.map((n) => {
                const q = pos.get(n.id)!
                if (n.persona) return <g key={n.id}><rect x={q.x - 90} y={q.y - 26} width={180} height={52} rx={8} fill="#f8fafc" stroke="#cbd5e1" /><text x={q.x} y={q.y + 5} textAnchor="middle" fontSize={13} fill="#0f172a">{corto(n.etiqueta)}</text></g>
                const p = participacion(socios, Number(n.id.slice(2)))
                const incompleta = p.n && Math.round(p.total * 100) / 100 !== 100
                return (
                  <g key={n.id}>
                    <rect x={q.x - 95} y={q.y - 28} width={190} height={58} rx={8} fill="#0f2242" />
                    <text x={q.x} y={q.y - 4} textAnchor="middle" fontSize={13} fontWeight={600} fill="#fff">{corto(n.etiqueta, 22)}</text>
                    <text x={q.x} y={q.y + 16} textAnchor="middle" fontSize={11} fill={incompleta ? '#fbbf24' : '#cbd5e1'}>{p.n ? `Socios: ${Math.round(p.total * 100) / 100} %` : 'Sin socios'}</text>
                  </g>
                )
              })}
            </svg>
          </div>
        )}
        <p className="mt-2 text-xs text-slate-500">Arriba, personas socias; debajo, las razones sociales (si una empresa es socia de otra, queda en el nivel anterior). Cada línea muestra la participación directa registrada. Si un total no llega a 100 %, el dato aún está incompleto.</p>
      </section>

      {conCadena && (
        <section className="overflow-hidden rounded-xl border border-slate-100 bg-white">
          <h2 className="border-b border-slate-100 p-4 font-semibold">Participación efectiva de las personas <span className="ml-1 text-xs font-normal text-slate-500">directa + a través de otras empresas del grupo</span></h2>
          <div className="overflow-x-auto"><table className="w-full text-sm">
            <thead className="bg-slate-50 text-left text-slate-600"><tr><th className="p-3">Empresa</th><th className="p-3">Persona</th><th className="p-3 text-right">Directa</th><th className="p-3 text-right">Indirecta</th><th className="p-3 text-right">Efectiva</th></tr></thead>
            <tbody>
              {efectiva.map((f, i) => (
                <tr key={i} className="border-t border-slate-100"><td className="p-3 font-medium">{nom(f.empresaId)}</td><td className="p-3">{f.persona}</td>
                  <td className="p-3 text-right tabular-nums">{f.directa} %</td><td className="p-3 text-right tabular-nums">{f.indirecta ? `${f.indirecta} %` : <span className="text-slate-300">—</span>}</td><td className="p-3 text-right font-semibold tabular-nums">{f.efectiva} %</td></tr>
              ))}
              {!efectiva.length && <tr><td colSpan={5} className="p-6 text-center text-slate-400">Sin personas registradas como socias.</td></tr>}
            </tbody>
          </table></div>
          <p className="border-t border-slate-100 p-3 text-xs text-slate-500">Se calcula multiplicando los porcentajes de cada eslabón. Si alguna empresa de la cadena tiene socios incompletos, el resultado también lo está.</p>
        </section>
      )}

      <section className="overflow-hidden rounded-xl border border-slate-100 bg-white">
        <h2 className="border-b border-slate-100 p-4 font-semibold">Relaciones entre empresas · transferencias internas</h2>
        {!idsRel.length ? <p className="p-6 text-sm text-slate-400">No hay transferencias internas con empresa de origen y destino registradas, o su perfil no tiene acceso a Tesorería.</p> : (
          <div className="overflow-x-auto"><table className="w-full text-sm">
            <thead className="bg-slate-50 text-left text-slate-600"><tr><th className="p-3">Origen ↓ / Destino →</th>{idsRel.map((id) => <th key={id} className="p-3 text-right whitespace-nowrap">{nom(id)}</th>)}<th className="p-3 text-right">Total enviado</th></tr></thead>
            <tbody>
              {idsRel.map((o) => {
                const tot = relaciones.filter((r) => r.origen === o).reduce((a, r) => a + r.importe, 0)
                return (<tr key={o} className="border-t border-slate-100"><td className="p-3 font-medium">{nom(o)}</td>{idsRel.map((d) => { const r = mapa.get(`${o}-${d}`); return <td key={d} className="p-3 text-right tabular-nums">{r ? <span title={`${r.movimientos} movimiento(s)`}>S/ {importe(r.importe)}</span> : <span className="text-slate-300">—</span>}</td> })}<td className="p-3 text-right font-semibold tabular-nums">{tot ? `S/ ${importe(tot)}` : '—'}</td></tr>)
              })}
            </tbody>
          </table></div>
        )}
      </section>
    </div>
  )
}

function Chips({ tipo, items, puede, recargar }: { tipo: string; items: Fila[]; puede: boolean; recargar: () => Promise<void> }) {
  const [nuevo, setNuevo] = useState('')
  const [error, setError] = useState('')
  async function agregar(e: FormEvent) {
    e.preventDefault(); setError('')
    try { await api('/catalogos', { method: 'POST', body: JSON.stringify({ tipo, nombre: nuevo.trim() }) }); setNuevo(''); await recargar() } catch (err) { setError(err instanceof Error ? err.message : 'No se pudo agregar') }
  }
  async function quitar(f: Fila) {
    if (!confirm(`¿Quitar «${String(f.nombre)}» del catálogo?`)) return
    try { await api(`/catalogos/${f.id}`, { method: 'DELETE' }); await recargar() } catch (err) { setError(err instanceof Error ? err.message : 'No se pudo quitar') }
  }
  return (
    <div>
      {error && <Aviso>{error}</Aviso>}
      <ul className="mb-3 flex flex-wrap gap-2">
        {items.map((f) => (
          <li key={f.id} className="flex items-center gap-1.5 rounded-full border border-slate-200 bg-white py-1 pr-1.5 pl-3 text-sm">
            {String(f.nombre)}
            {puede && <button onClick={() => void quitar(f)} aria-label={`Quitar ${String(f.nombre)}`} className="grid h-5 w-5 place-items-center rounded-full text-slate-400 hover:bg-red-50 hover:text-red-700">×</button>}
          </li>
        ))}
        {!items.length && <li className="text-sm text-slate-400">Sin elementos</li>}
      </ul>
      {puede && <form onSubmit={(e) => void agregar(e)} className="flex gap-2"><input value={nuevo} onChange={(e) => setNuevo(e.target.value)} required maxLength={255} placeholder="Agregar…" aria-label={`Agregar a ${tipo}`} className="min-w-0 flex-1 rounded-[10px] border border-slate-200 bg-white px-3 py-2 text-sm" /><Boton type="submit" variante="borde">Agregar</Boton></form>}
    </div>
  )
}

function MarcasCatalogos({ empresas, marcas, esquema, recargar }: { empresas: Emp[]; marcas: Fila[]; esquema: Esquema; recargar: () => Promise<void> }) {
  const [cat, setCat] = useState<Fila[]>([])
  const [nombre, setNombre] = useState('')
  const [empresa, setEmpresa] = useState('')
  const [error, setError] = useState('')
  const recargarTodo = useCallback(async () => { setCat((await api<Pagina<Fila>>('/catalogos?por_pagina=200')).data); olvidarEsquema() }, [])
  useEffect(() => { void recargarTodo() }, [recargarTodo])
  const puedeMarcas = esquema.marcas?.acciones.includes('crear'), puedeCat = esquema.catalogos?.acciones.includes('crear')

  async function agregarMarca(e: FormEvent) {
    e.preventDefault(); setError('')
    try { await api('/marcas', { method: 'POST', body: JSON.stringify({ nombre: nombre.trim(), empresa_id: Number(empresa) }) }); setNombre(''); await recargar() } catch (err) { setError(err instanceof Error ? err.message : 'No se pudo agregar') }
  }
  async function quitarMarca(m: Fila) {
    if (!confirm(`¿Quitar la marca «${String(m.nombre)}»?`)) return
    try { await api(`/marcas/${m.id}`, { method: 'DELETE' }); await recargar() } catch (err) { setError(err instanceof Error ? err.message : 'No se pudo quitar') }
  }
  return (
    <div className="grid gap-4 xl:grid-cols-3">
      <section className="rounded-xl border border-slate-100 bg-white p-4 xl:col-span-1">
        <h2 className="mb-2 font-semibold">Marcas y razón social que las administra</h2>
        <Aviso tipo="info">Una razón social puede administrar varias marcas. Una marca no es una empresa: no tiene RUC propio.</Aviso>
        {error && <div className="mt-2"><Aviso>{error}</Aviso></div>}
        <table className="mt-3 w-full text-sm">
          <thead className="text-left text-slate-500"><tr><th className="py-2">Marca</th><th className="py-2">Razón social</th><th /></tr></thead>
          <tbody>
            {marcas.map((m) => { const e = empresas.find((x) => x.id === m.empresa_id); return (
              <tr key={m.id} className="border-t border-slate-100"><td className="py-2 font-medium">{String(m.nombre)}</td><td className="py-2">{e?.razon_social ?? '—'}<div className="font-mono text-xs text-slate-400">{e?.ruc}</div></td>
                <td className="py-2 text-right">{puedeMarcas && <button onClick={() => void quitarMarca(m)} className="text-xs text-red-700 hover:underline">Quitar</button>}</td></tr>) })}
            {!marcas.length && <tr><td colSpan={3} className="py-6 text-center text-slate-400">Sin marcas registradas</td></tr>}
          </tbody>
        </table>
        {puedeMarcas && (
          <form onSubmit={(e) => void agregarMarca(e)} className="mt-3 flex flex-wrap gap-2">
            <input value={nombre} onChange={(e) => setNombre(e.target.value)} required placeholder="Nueva marca" aria-label="Nueva marca" className="min-w-32 flex-1 rounded-[10px] border border-slate-200 bg-white px-3 py-2 text-sm" />
            <select value={empresa} onChange={(e) => setEmpresa(e.target.value)} required aria-label="Razón social de la marca" className="min-w-32 flex-1 rounded-[10px] border border-slate-200 bg-white px-2 py-2 text-sm"><option value="">Razón social…</option>{empresas.map((e) => <option key={e.id} value={e.id}>{e.razon_social}</option>)}</select>
            <Boton type="submit" variante="borde">Agregar marca</Boton>
          </form>
        )}
      </section>
      <section className="rounded-xl border border-slate-100 bg-white p-4"><h2 className="mb-3 font-semibold">Departamentos</h2><Chips tipo="departamento" items={cat.filter((c) => c.tipo === 'departamento')} puede={!!puedeCat} recargar={recargarTodo} /></section>
      <section className="rounded-xl border border-slate-100 bg-white p-4"><h2 className="mb-3 font-semibold">Centros de costo</h2><Chips tipo="centro_costo" items={cat.filter((c) => c.tipo === 'centro_costo')} puede={!!puedeCat} recargar={recargarTodo} /></section>
    </div>
  )
}

export default function EmpresasModulo() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const pestana = PESTANAS.find(([k]) => k === params.get('pestana'))?.[0] ?? 'fichas'
  const { d, error, recargar } = useDatos()
  // Lo registrado en una pestaña (por ejemplo un socio) debe verse al pasar a otra.
  useEffect(() => { void recargar() }, [pestana, recargar])
  if (!user) return null

  return (
    <div className="space-y-4">
      <EncabezadoPagina eyebrow="Administración · Empresas y áreas" titulo="Empresas y áreas" subtitulo="Razón social, RUC, marcas, áreas y cuentas bancarias de cada empresa del grupo." />
      <Pestanas etiqueta="Secciones de Empresas" valor={pestana} opciones={PESTANAS.map((p) => [p[0], p[1]] as [typeof pestana, string])} onChange={(k) => setParams(k === 'fichas' ? {} : { pestana: k })} />
      {error && <Aviso>{error}</Aviso>}
      {!d && !error && <Spinner />}
      {d && pestana === 'fichas' && <Fichas empresas={d.empresas} socios={d.socios} marcas={d.marcas} esquema={d.esquema} recargar={recargar} />}
      {pestana === 'registro' && <RegistrosTabla recurso="empresas" incrustada />}
      {d && pestana === 'socios' && (
        <RegistrosTabla recurso="socios" incrustada aviso={
          d.empresas.some((e) => { const p = participacion(d.socios, e.id); return p.n && Math.round(p.total * 100) / 100 !== 100 })
            ? <Aviso tipo="info">Empresas con participación que no suma 100 %: {d.empresas.filter((e) => { const p = participacion(d.socios, e.id); return p.n && Math.round(p.total * 100) / 100 !== 100 }).map((e) => `${e.razon_social} (${Math.round(participacion(d.socios, e.id).total * 100) / 100} %)`).join(' · ')}. Complete los socios faltantes.</Aviso> : undefined
        } />
      )}
      {d && pestana === 'estructura' && <Estructura empresas={d.empresas} socios={d.socios} relaciones={d.relaciones} />}
      {d && pestana === 'marcas' && <MarcasCatalogos empresas={d.empresas} marcas={d.marcas} esquema={d.esquema} recargar={recargar} />}
    </div>
  )
}

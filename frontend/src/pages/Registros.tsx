import { Download, Printer, Search, ShieldCheck } from 'lucide-react'
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Spinner } from '@/components/Cargando'
import { Chip } from '@/components/chips'
import { Ficha } from '@/components/Ficha'
import { FormularioRegistro } from '@/components/FormularioRegistro'
import { Filtro, Tarjeta } from '@/components/rentabilidad'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api, descargar, type EmpresaMin as Empresa, type Esquema, type Fila, type Pagina } from '@/lib/api'
import { importe, mostrar } from '@/lib/formato'
import { esTipoLista, nombreDeLista, useListas } from '@/lib/listas'
import EmpresasModulo from '@/pages/EmpresasModulo'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'
import iconoChevron from '@/assets/icons/chevron-abajo.svg'

export type { Empresa, Fila }

let esquemaCache: Esquema | null = null
export const cargarEsquema = async () => (esquemaCache ??= await api<Esquema>('/esquema'))
export const olvidarEsquema = () => { esquemaCache = null }

/** Página de un recurso: Empresas tiene su propio módulo con pestañas; el resto es la tabla genérica. */
export default function Registros() {
  const { recurso = '' } = useParams()
  return recurso === 'empresas' ? <EmpresasModulo /> : <RegistrosTabla key={recurso} recurso={recurso} />
}

export function RegistrosTabla({ recurso, incrustada = false, aviso }: { recurso: string; incrustada?: boolean; aviso?: ReactNode }) {
  const { user } = useAuth()
  const [params] = useSearchParams()
  const estadoInicial = params.get('estado')
  const [esquema, setEsquema] = useState<Esquema | null>(null)
  const [empresas, setEmpresas] = useState<Empresa[]>([])
  const listas = useListas()
  const [pagina, setPagina] = useState<Pagina<Fila> | null>(null)
  const [n, setN] = useState(1)
  const [filtros, setFiltros] = useState<Record<string, string>>(estadoInicial ? { estado: estadoInicial } : {})
  const [texto, setTexto] = useState('')
  const [buscar, setBuscar] = useState('')
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [form, setForm] = useState<{ fila: Fila | null } | null>(null)
  const [ver, setVer] = useState<Fila | null>(null)
  const [cargando, setCargando] = useState(true)

  const def = esquema?.[recurso]
  const tieneEmpresa = def?.campos.some((c) => c.clave === 'empresa_id') ?? false
  const tienePeriodo = def?.campos.some((c) => c.clave === 'periodo') ?? false

  const cargarEmpresas = useCallback(() => { api<Pagina<Empresa>>('/empresas?por_pagina=200').then((p) => setEmpresas(p.data)).catch(() => undefined) }, [])
  useEffect(() => {
    void cargarEsquema().then(setEsquema).catch((e: Error) => setError(e.message))
    cargarEmpresas()
  }, [cargarEmpresas])

  // Búsqueda con pausa para no consultar en cada tecla.
  useEffect(() => { const t = setTimeout(() => { setBuscar(texto.trim()); setN(1) }, 350); return () => clearTimeout(t) }, [texto])

  const consulta = useCallback((extra: Record<string, string> = {}) => {
    const q = new URLSearchParams(extra)
    for (const [k, v] of Object.entries(filtros)) if (v) q.set(k, v)
    if (buscar) q.set('buscar', buscar)
    return q
  }, [filtros, buscar])

  // El listado no espera al esquema: se pide al mismo tiempo para no encadenar dos esperas.
  const cargar = useCallback(async () => {
    setCargando(true)
    try {
      setPagina(await api<Pagina<Fila>>(`/${recurso}?${consulta({ page: String(n), por_pagina: '15' })}`))
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo cargar')
    } finally {
      setCargando(false)
    }
  }, [recurso, n, consulta])
  useEffect(() => { void cargar() }, [cargar])

  const nombreEmpresa = useMemo(() => new Map(empresas.map((e) => [e.id, e.razon_social])), [empresas])
  const columnas = useMemo(() => (def?.campos ?? []).filter((c) => c.tipo !== 'largo' && c.clave !== 'sustento'), [def])

  async function accion(fn: () => Promise<unknown>, mensaje: string) {
    setError(''); setOk('')
    try { await fn(); setOk(mensaje); await cargar() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }

  if (!esquema) return error ? <Aviso>{error}</Aviso> : <Spinner />
  if (!def) return <Aviso>Su perfil no tiene acceso a este registro.</Aviso>
  const puede = (a: string) => def.acciones.includes(a as never)
  const puedeValidar = def.valida && puede('validar')
  const acciones = (
    <>
      {puede('exportar') && <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => void descargar(`/${recurso}/exportar?${consulta()}`, `${recurso}.xlsx`).catch((e: Error) => setError(e.message))}><Download size={15} aria-hidden />Descargar Excel</Boton>}
      <Boton variante="borde" className="inline-flex items-center gap-2" onClick={() => window.print()}><Printer size={15} aria-hidden />PDF</Boton>
      {puede('crear') && <Link to="/importar" className="rounded-full border border-slate-200 bg-white px-4 py-2.5 text-center text-sm leading-5 font-semibold text-marino-950 transition hover:bg-slate-50">Cargar desde Excel</Link>}
      {puede('crear') && <Boton onClick={() => { setError(''); setOk(''); setForm({ fila: null }) }}>Nuevo registro</Boton>}
    </>
  )
  const opcionesEmpresa = [{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]
  const opcionesEstado = [{ valor: '', texto: 'Todos' }, ...['Registrado', 'En revisión', 'Observado', 'Aprobado', 'Validado', 'Cerrado'].map((e) => ({ valor: e, texto: e }))]
  const pastilla = 'relative flex shrink-0 cursor-pointer items-center gap-2.5 rounded-full border border-slate-200 bg-white px-3.5 py-2 transition focus-within:border-azul-600 hover:border-slate-400 max-md:px-3 max-md:py-2.5'

  return (
    <div className="flex flex-col gap-6">
      {!incrustada
        ? <EncabezadoPagina eyebrow={`Registro · ${def.titulo}`} titulo={def.titulo} subtitulo="Cada registro guarda quién lo hizo y cuándo.">{acciones}</EncabezadoPagina>
        : <div className="no-print acciones-pagina flex flex-wrap items-center justify-end gap-2.5">{acciones}</div>}
      {!puede('crear') && !puede('editar') && !puede('eliminar') && <Aviso tipo="info">Su perfil puede consultar este registro, no modificarlo.</Aviso>}
      {aviso}
      {error && !form && <Aviso>{error}</Aviso>}
      {ok && <Aviso tipo="ok">{ok}</Aviso>}

      <div className="no-print filtros-movil flex flex-wrap items-center gap-2.5">
        <label className="relative flex min-w-64 flex-1 items-center max-md:w-64 max-md:flex-none">
          <Search size={16} className="pointer-events-none absolute left-3.5 text-slate-400" aria-hidden />
          <input type="search" aria-label={`Buscar en ${def.titulo.toLowerCase()}`} value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="Texto, empresa, documento…" className="w-full rounded-full border border-slate-200 bg-white py-2.5 pr-3.5 pl-9 text-sm outline-none transition focus:border-azul-600 hover:border-slate-400" />
        </label>
        {tieneEmpresa && <Filtro icono={iconoEmpresa} etiqueta="Empresa" valor={filtros.empresa_id ?? ''} opciones={opcionesEmpresa} onChange={(v) => { setN(1); setFiltros({ ...filtros, empresa_id: v }) }} />}
        {tienePeriodo && (
          <label className={pastilla}>
            <img src={iconoCalendario} alt="" className="size-[18px] max-md:hidden" />
            <span className="flex flex-col">
              <span className="text-[11px] leading-4 font-semibold tracking-[0.08em] text-slate-400 uppercase max-md:hidden">Periodo</span>
              <span className="text-sm leading-5 font-semibold text-marino-950">{filtros.periodo || 'Todos'}</span>
            </span>
            <img src={iconoChevron} alt="" className="size-4" />
            <input type="month" aria-label="Periodo (AAAA-MM)" value={filtros.periodo ?? ''} onClick={(e) => e.currentTarget.showPicker?.()} onChange={(e) => { setN(1); setFiltros({ ...filtros, periodo: e.target.value }) }} className="absolute inset-0 size-full cursor-pointer opacity-0" />
          </label>
        )}
        {def.valida && <Filtro icono={<ShieldCheck size={18} className="text-azul-600" aria-hidden />} etiqueta="Validación" valor={filtros.estado ?? ''} opciones={opcionesEstado} onChange={(v) => { setN(1); setFiltros({ ...filtros, estado: v }) }} />}
      </div>

      <Tarjeta titulo={def.titulo} subtitulo={pagina ? `${pagina.total} registro(s)${cargando ? ' · actualizando…' : ''}` : 'Cargando registros…'}>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="text-left">
            <tr>
              {columnas.map((c) => <th key={c.clave} className={cn('p-3 whitespace-nowrap', c.tipo === 'numero' && 'text-right')}>{c.etiqueta}</th>)}
              {def.calculados.map((c) => <th key={c.clave} className="p-3 text-right whitespace-nowrap text-blue-800">{c.etiqueta}</th>)}
              {def.valida && <th className="p-3">Validación</th>}<th className="no-print p-3">Acciones</th>
            </tr>
          </thead>
          <tbody className={cn(cargando && pagina && 'opacity-50 transition-opacity')}>
            {!pagina && !error && <tr><td colSpan={columnas.length + def.calculados.length + 2}><Spinner texto="Cargando registros…" /></td></tr>}
            {pagina?.data.map((f) => {
              const validado = f.estado === 'Validado' || f.estado === 'Cerrado'
              const bloqueado = !['Registrado', 'Observado'].includes(f.estado)
              return (
                <tr key={f.id} className="border-b border-slate-100">
                  {columnas.map((c) => {
                    const v = f[c.clave]
                    const texto = c.tipo === 'empresa' ? String(nombreEmpresa.get(Number(v)) ?? v ?? '—') : esTipoLista(c.tipo) ? (v ? nombreDeLista(c.tipo, listas, v) ?? String(v) : '—') : mostrar(c, v)
                    return (
                      <td key={c.clave} className={cn('p-3', c.tipo === 'numero' ? 'text-right tabular-nums' : 'whitespace-nowrap', c.clave === 'razon_social' && 'font-medium')}>
                        {c.tipo === 'select' && v ? <Chip valor={String(v)} /> : texto}
                      </td>
                    )
                  })}
                  {def.calculados.map((c) => <td key={c.clave} className="p-3 text-right tabular-nums">{c.clave.includes('dias') ? String(f[c.clave] ?? '—') : importe(f[c.clave])}</td>)}
                  {def.valida && <td className="p-3"><Chip valor={f.estado} /></td>}
                  <td className="no-print space-x-2 p-3 whitespace-nowrap">
                    <Boton variante="borde" onClick={() => setVer(f)}>Ver</Boton>
                    {recurso === 'deudas' && <Link to={`/tesoreria/prestamos/${f.id}`} className="inline-block rounded-lg border border-corp px-3.5 py-2 text-sm font-medium text-corp hover:bg-blue-50">Cronograma</Link>}
                    {puede('editar') && !bloqueado && <Boton variante="borde" onClick={() => { setError(''); setOk(''); setForm({ fila: f }) }}>Editar</Boton>}
                    {puede('eliminar') && !bloqueado && <Boton variante="peligro" onClick={() => confirm('¿Eliminar este registro?') && void accion(() => api(`/${recurso}/${f.id}`, { method: 'DELETE' }), 'Registro eliminado.')}>Eliminar</Boton>}
                    {puedeValidar && !validado && f.estado !== 'Observado' && f.creado_por !== user?.id && <Boton variante="borde" onClick={() => void accion(() => api(`/${recurso}/${f.id}/validar`, { method: 'POST' }), 'Registro validado.')}>Validar</Boton>}
                    {puedeValidar && validado && <Boton variante="borde" onClick={() => { const m = prompt('Motivo para reabrir (mínimo 10 caracteres):'); if (m) void accion(() => api(`/${recurso}/${f.id}/reabrir`, { method: 'POST', body: JSON.stringify({ motivo: m }) }), 'Registro reabierto.') }}>Reabrir</Boton>}
                  </td>
                </tr>
              )
            })}
            {pagina && pagina.data.length === 0 && <tr><td colSpan={columnas.length + def.calculados.length + 2} className="p-8 text-center text-slate-400">{buscar ? 'Ningún registro coincide con la búsqueda.' : `Aún no hay registros${(puede('crear') || puede('editar')) ? '. Use «Nuevo registro» o cargue el Excel.' : '.'}`}</td></tr>}
          </tbody>
        </table>
      </div>
      </Tarjeta>

      {pagina && pagina.last_page > 1 && (
        <div className="no-print flex items-center justify-end gap-3 text-sm">
          <span className="mr-auto text-slate-500">Mostrando {pagina.from}–{pagina.to} de {pagina.total}</span>
          <Boton variante="borde" disabled={n <= 1 || cargando} onClick={() => setN(n - 1)}>Anterior</Boton>
          <span>Página {pagina.current_page} de {pagina.last_page}</span>
          <Boton variante="borde" disabled={n >= pagina.last_page || cargando} onClick={() => setN(n + 1)}>Siguiente</Boton>
        </div>
      )}

      {ver && (
        <Ficha eyebrow={def.titulo} titulo={`Registro #${ver.id}`} subtitulo={String(ver.razon_social ?? nombreEmpresa.get(Number(ver.empresa_id)) ?? '')} def={def} recurso={recurso} fila={ver} empresas={empresas}
          onClose={() => setVer(null)} onEditar={puede('editar') ? (f) => { setForm({ fila: f }); setVer(null) } : undefined} onCambio={() => void cargar()} />
      )}
      {form && (
        <FormularioRegistro recurso={recurso} def={def} empresas={empresas} inicial={form.fila} onCancelar={() => setForm(null)}
          onGuardado={(editado) => { setForm(null); setOk(editado ? 'Registro actualizado.' : 'Registro creado.'); void cargar(); if (recurso === 'empresas') cargarEmpresas() }} />
      )}
    </div>
  )
}

import { CalendarClock, Download, FileText, Pencil, Plus, Printer, RotateCcw, Search, SearchX, Send, ShieldCheck, Trash2, Upload } from 'lucide-react'
import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { Link, useParams, useSearchParams } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Spinner } from '@/components/Cargando'
import { Chip } from '@/components/chips'
import { Ficha } from '@/components/Ficha'
import { FormularioRegistro } from '@/components/FormularioRegistro'
import { Filtro, Tarjeta } from '@/components/rentabilidad'
import { Aviso, Boton, EncabezadoPagina, EstadoVacio, ItemMenu, MenuAcciones } from '@/components/ui'
import { api, descargar, type EmpresaMin as Empresa, type Esquema, type Fila, type Pagina } from '@/lib/api'
import { importe, mostrar } from '@/lib/formato'
import { esTipoLista, nombreDeLista, useListas } from '@/lib/listas'
import EmpresasModulo from '@/pages/EmpresasModulo'
import { cn } from '@/lib/utils'
import iconoEmpresa from '@/assets/icons/empresa.svg'
import iconoCalendario from '@/assets/icons/calendario.svg'
import iconoChevron from '@/assets/icons/chevron-abajo.svg'

export type { Empresa, Fila }

/** Qué le falta a cada registro, dicho en palabras simples. */
const SIGUIENTE_PASO: Record<string, string> = {
  Registrado: 'Falta enviar a revisión',
  Observado: 'Corregir y reenviar',
  'En revisión': 'Espera aprobación',
  Aprobado: 'Falta validar',
  Validado: 'Listo para el cierre',
  Cerrado: 'Mes cerrado',
}
/** Columnas que se ven de entrada; el resto está en «Ver» o en la vista completa. */
const MAX_COLUMNAS = 5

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
  // «?nuevo=1» (desde los accesos rápidos de Inicio) abre el formulario vacío al entrar.
  const [form, setForm] = useState<{ fila: Fila | null } | null>(params.get('nuevo') ? { fila: null } : null)
  const [ver, setVer] = useState<Fila | null>(null)
  const [cargando, setCargando] = useState(true)
  const [todas, setTodas] = useState(false)
  const [enviando, setEnviando] = useState(false)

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
  const todasLasColumnas = useMemo(() => (def?.campos ?? []).filter((c) => c.tipo !== 'largo' && c.clave !== 'sustento'), [def])
  // Vista corta: primero los datos obligatorios (y el primer importe), en el orden original, hasta 5.
  const principales = useMemo(() => {
    const importe = todasLasColumnas.find((c) => c.tipo === 'numero')
    const elegidas = new Set(importe ? [importe.clave] : [])
    for (const c of [...todasLasColumnas.filter((c) => c.requerido), ...todasLasColumnas]) if (elegidas.size < MAX_COLUMNAS) elegidas.add(c.clave)
    return todasLasColumnas.filter((c) => elegidas.has(c.clave))
  }, [todasLasColumnas])
  const columnas = todas ? todasLasColumnas : principales
  const ocultas = todasLasColumnas.length - principales.length + (def?.calculados.length ?? 0)
  const columnaTotal = columnas.find((c) => c.tipo === 'numero')

  async function accion(fn: () => Promise<unknown>, mensaje: string) {
    setError(''); setOk('')
    try { await fn(); setOk(mensaje); await cargar() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar') }
  }

  if (!esquema) return error ? <Aviso>{error}</Aviso> : <Spinner />
  if (!def) return <Aviso>Su perfil no tiene acceso a este registro.</Aviso>
  const puede = (a: string) => def.acciones.includes(a as never)
  const puedeValidar = def.valida && puede('validar')
  const puedeEnviar = def.valida && (puede('crear') || puede('editar'))
  const enviar = (f: Fila) => accion(() => api(`/${recurso}/${f.id}/enviar`, { method: 'POST' }), `Registro #${f.id} enviado a revisión.`)
  const misPendientes = puedeEnviar ? (pagina?.data ?? []).filter((f) => f.estado === 'Registrado' && f.creado_por === user?.id) : []
  async function enviarTodos() {
    setError(''); setOk(''); setEnviando(true)
    let enviados = 0
    try {
      for (const f of misPendientes) { await api(`/${recurso}/${f.id}/enviar`, { method: 'POST' }); enviados++ }
      setOk(enviados === 1 ? 'Se envió 1 registro a revisión.' : `Se enviaron ${enviados} registros a revisión.`)
    } catch (e) {
      setError(`${enviados ? `Se enviaron ${enviados}, pero uno falló: ` : ''}${e instanceof Error ? e.message : 'No se pudo enviar'}`)
    } finally {
      setEnviando(false); await cargar()
    }
  }
  const totalPagina = columnaTotal ? (pagina?.data ?? []).reduce((t, f) => t + (Number(f[columnaTotal.clave]) || 0), 0) : 0
  const nColumnas = columnas.length + (todas ? def.calculados.length : 0) + (def.valida ? 1 : 0) + 1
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
      {misPendientes.length > 0 && (
        <div role="status" className="no-print flex flex-wrap items-center gap-3 rounded-[14px] border border-amber-300 bg-amber-50 px-5 py-3.5">
          <Send size={20} className="shrink-0 text-amber-800" aria-hidden />
          <p className="mr-auto text-sm leading-6 text-marino-950">
            <strong>{misPendientes.length === 1 ? 'Tiene 1 registro por enviar a revisión.' : `Tiene ${misPendientes.length} registros por enviar a revisión.`}</strong>{' '}
            Mientras no los envíe, nadie los revisa.
          </p>
          <Boton disabled={enviando} onClick={() => void enviarTodos()}>{enviando ? 'Enviando…' : misPendientes.length === 1 ? 'Enviarlo a revisión' : `Enviar los ${misPendientes.length} a revisión`}</Boton>
        </div>
      )}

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
              <span className="text-xs leading-4 font-semibold tracking-[0.08em] text-slate-400 uppercase max-md:hidden">Periodo</span>
              <span className="text-sm leading-5 font-semibold text-marino-950">{filtros.periodo || 'Todos'}</span>
            </span>
            <img src={iconoChevron} alt="" className="size-4" />
            <input type="month" aria-label="Periodo (AAAA-MM)" value={filtros.periodo ?? ''} onClick={(e) => e.currentTarget.showPicker?.()} onChange={(e) => { setN(1); setFiltros({ ...filtros, periodo: e.target.value }) }} className="absolute inset-0 size-full cursor-pointer opacity-0" />
          </label>
        )}
        {def.valida && <Filtro icono={<ShieldCheck size={18} className="text-azul-600" aria-hidden />} etiqueta="Validación" valor={filtros.estado ?? ''} opciones={opcionesEstado} onChange={(v) => { setN(1); setFiltros({ ...filtros, estado: v }) }} />}
      </div>

      <Tarjeta titulo={def.titulo} subtitulo={pagina ? `${pagina.total} registro(s)${cargando ? ' · actualizando…' : ''}` : 'Cargando registros…'}
        derecha={ocultas > 0 ? <Boton variante="borde" className="no-print" aria-pressed={todas} onClick={() => setTodas(!todas)}>{todas ? 'Ver solo las principales' : `Ver todas las columnas (${ocultas} más)`}</Boton> : undefined}>
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="text-left">
            <tr>
              {columnas.map((c) => <th key={c.clave} className={cn('p-3 align-bottom', todas && 'whitespace-nowrap', c.tipo === 'numero' && 'min-w-32 text-right')}>{todas ? c.etiqueta : c.etiqueta.replace(/\s*\(AAAA-MM\)/, '')}</th>)}
              {todas && def.calculados.map((c) => <th key={c.clave} className="p-3 text-right whitespace-nowrap text-blue-800">{c.etiqueta}</th>)}
              {def.valida && <th className="p-3 align-bottom">Estado</th>}<th className="no-print p-3 text-right align-bottom">Acciones</th>
            </tr>
          </thead>
          <tbody className={cn(cargando && pagina && 'opacity-50 transition-opacity')}>
            {!pagina && !error && <tr><td colSpan={nColumnas}><Spinner texto="Cargando registros…" /></td></tr>}
            {pagina?.data.map((f) => {
              const validado = f.estado === 'Validado' || f.estado === 'Cerrado'
              const bloqueado = !['Registrado', 'Observado'].includes(f.estado)
              return (
                <tr key={f.id} className="border-b border-slate-100">
                  {columnas.map((c) => {
                    const v = f[c.clave]
                    const texto = c.tipo === 'empresa' ? String(nombreEmpresa.get(Number(v)) ?? v ?? '—') : esTipoLista(c.tipo) ? (v ? nombreDeLista(c.tipo, listas, v) ?? String(v) : '—') : mostrar(c, v)
                    return (
                      <td key={c.clave} className={cn('p-3', c.tipo === 'numero' ? 'text-right tabular-nums whitespace-nowrap' : (todas || c.tipo !== 'texto') && 'whitespace-nowrap', c.clave === 'razon_social' && 'font-medium')}>
                        {c.tipo === 'select' && v ? <Chip valor={String(v)} /> : texto}
                      </td>
                    )
                  })}
                  {todas && def.calculados.map((c) => <td key={c.clave} className="p-3 text-right tabular-nums">{c.clave.includes('dias') ? String(f[c.clave] ?? '—') : importe(f[c.clave])}</td>)}
                  {def.valida && (
                    <td className="p-3 whitespace-nowrap">
                      <span className="inline-flex flex-col items-start gap-1 max-md:items-end">
                        <Chip valor={f.estado} />
                        {SIGUIENTE_PASO[f.estado] && <span className="text-xs leading-5 text-slate-600">{SIGUIENTE_PASO[f.estado]}</span>}
                      </span>
                    </td>
                  )}
                  <td className="no-print p-3 whitespace-nowrap">
                    <div className="flex items-center justify-end gap-2">
                      <Boton variante="borde" aria-label={`Ver registro #${f.id}`} onClick={() => setVer(f)}>Ver</Boton>
                      {(() => {
                        const opciones = [
                          puedeEnviar && !bloqueado && <ItemMenu key="enviar" icono={<Send size={18} aria-hidden />} onClick={() => void enviar(f)}>{f.estado === 'Observado' ? 'Reenviar a revisión' : 'Enviar a revisión'}</ItemMenu>,
                          puede('editar') && !bloqueado && <ItemMenu key="editar" icono={<Pencil size={18} aria-hidden />} onClick={() => { setError(''); setOk(''); setForm({ fila: f }) }}>Editar</ItemMenu>,
                          recurso === 'deudas' && <Link key="crono" role="menuitem" to={`/tesoreria/prestamos/${f.id}`} className="flex min-h-11 w-full items-center gap-2.5 rounded-[10px] px-3 text-sm font-medium text-marino-950 hover:bg-slate-50"><CalendarClock size={18} aria-hidden />Cronograma</Link>,
                          puedeValidar && !validado && f.estado !== 'Observado' && f.creado_por !== user?.id && <ItemMenu key="validar" icono={<ShieldCheck size={18} aria-hidden />} onClick={() => void accion(() => api(`/${recurso}/${f.id}/validar`, { method: 'POST' }), 'Registro validado.')}>Validar</ItemMenu>,
                          puedeValidar && validado && <ItemMenu key="reabrir" icono={<RotateCcw size={18} aria-hidden />} onClick={() => { const m = prompt('Motivo para reabrir (mínimo 10 caracteres):'); if (m) void accion(() => api(`/${recurso}/${f.id}/reabrir`, { method: 'POST', body: JSON.stringify({ motivo: m }) }), 'Registro reabierto.') }}>Reabrir</ItemMenu>,
                          puede('eliminar') && !bloqueado && <ItemMenu key="eliminar" peligro icono={<Trash2 size={18} aria-hidden />} onClick={() => confirm(`¿Eliminar el registro #${f.id}? No se puede deshacer.`) && void accion(() => api(`/${recurso}/${f.id}`, { method: 'DELETE' }), 'Registro eliminado.')}>Eliminar</ItemMenu>,
                        ].filter(Boolean)
                        return opciones.length > 0
                          ? <MenuAcciones etiqueta={`Más acciones del registro #${f.id}`}>{opciones}</MenuAcciones>
                          : <span className="size-11 shrink-0 max-md:hidden" aria-hidden />
                      })()}
                    </div>
                  </td>
                </tr>
              )
            })}
            {pagina && pagina.data.length === 0 && (
              <tr><td colSpan={nColumnas} className="p-0">
                {buscar || Object.values(filtros).some(Boolean) ? (
                  <EstadoVacio icono={<SearchX size={28} />} titulo="Ningún registro coincide" texto="Pruebe con otras palabras o quite los filtros para ver todo.">
                    <Boton variante="borde" onClick={() => { setTexto(''); setBuscar(''); setFiltros({}); setN(1) }}>Quitar filtros</Boton>
                  </EstadoVacio>
                ) : (
                  <EstadoVacio icono={<FileText size={28} />} titulo={`Aún no hay registros en «${def.titulo}»`}
                    texto={puede('crear') ? 'Regístrelos uno por uno o cargue su Excel de siempre.' : 'Cuando el área responsable los registre, aparecerán aquí.'}>
                    {puede('crear') && <Link to="/importar" className="inline-flex min-h-11 items-center gap-2 rounded-full border-[1.5px] border-borde-campo bg-white px-5 text-sm font-semibold text-marino-950 transition hover:border-marino-950 hover:bg-slate-50"><Upload size={16} aria-hidden />Cargar Excel</Link>}
                    {puede('crear') && <Boton onClick={() => { setError(''); setOk(''); setForm({ fila: null }) }}><Plus size={16} aria-hidden />Nuevo registro</Boton>}
                  </EstadoVacio>
                )}
              </td></tr>
            )}
          </tbody>
          {columnaTotal && pagina && pagina.data.length > 1 && (
            <tfoot>
              <tr className="border-t-2 border-slate-200 font-semibold text-marino-950">
                {columnas.map((c, i) => (
                  <td key={c.clave} className={cn('p-3', c === columnaTotal && 'text-right tabular-nums whitespace-nowrap')}>
                    {c === columnaTotal ? importe(totalPagina) : i === 0 ? `Total (${pagina.data.length} registros)` : ''}
                  </td>
                ))}
                <td colSpan={nColumnas - columnas.length} />
              </tr>
            </tfoot>
          )}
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
          onGuardado={(editado) => { setForm(null); setOk(editado ? 'Cambios guardados.' : 'Registro guardado. Queda como «Registrado» hasta que se envíe a revisión.'); void cargar(); if (recurso === 'empresas') cargarEmpresas() }} />
      )}
    </div>
  )
}

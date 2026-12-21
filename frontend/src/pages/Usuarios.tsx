import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react'
import { Building2, Check, Info, MoreHorizontal, Plus, Search, ShieldCheck } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { Paginador } from '@/components/Paginador'
import { Modal } from '@/components/Modal'
import { Aviso, Boton, Campo, EncabezadoPagina } from '@/components/ui'
import { Avatar, Filtro, Insignia, Nombre, Tarjeta } from '@/components/rentabilidad'
import { api, type EmpresaMin, type Pagina, type Usuario } from '@/lib/api'
import { siglas } from '@/lib/rentabilidad'
import { cn } from '@/lib/utils'

type Temporal = { quien: string; clave: string }
type PerfilResumen = { clave: string; nombre: string; descripcion: string | null; usuarios: number }
type Listado = Pagina<Usuario> & { resumen?: { total: number; activos: number } }

const icono = 'size-[18px] text-azul-600'

/** «Hoy, 8:52», «Ayer, 18:40», «16/12, 17:20» o la fecha completa si es de otro año. */
function ingreso(iso?: string | null): string {
  if (!iso) return '—'
  const d = new Date(iso)
  const hoy = new Date()
  const dia = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime()
  const hora = d.toLocaleTimeString('es-PE', { hour: 'numeric', minute: '2-digit', hour12: false })
  const diff = Math.round((dia(hoy) - dia(d)) / 86_400_000)
  if (diff === 0) return `Hoy, ${hora}`
  if (diff === 1) return `Ayer, ${hora}`
  if (d.getFullYear() === hoy.getFullYear()) return `${d.toLocaleDateString('es-PE', { day: '2-digit', month: '2-digit' })}, ${hora}`
  return d.toLocaleDateString('es-PE')
}

/** Empresas a las que se limita un usuario. Sin ninguna marcada, ve todas las que su perfil permite. */
function AsignarEmpresas({ u, perfil, onClose, onGuardado }: { u: Usuario; perfil: string; onClose: () => void; onGuardado: () => void }) {
  const [empresas, setEmpresas] = useState<EmpresaMin[] | null>(null)
  const [marcadas, setMarcadas] = useState<number[]>(u.empresas ?? [])
  const [error, setError] = useState('')
  useEffect(() => { api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((p) => setEmpresas(p.data)).catch((e: Error) => setError(e.message)) }, [])
  const alternar = (id: number) => setMarcadas((m) => (m.includes(id) ? m.filter((x) => x !== id) : [...m, id]))
  async function guardar() {
    setError('')
    try { await api(`/usuarios/${u.id}/empresas`, { method: 'PUT', body: JSON.stringify({ empresas: marcadas }) }); onGuardado() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar') }
  }
  return (
    <Modal eyebrow="Alcance por empresa" titulo={u.name} subtitulo={`${perfil} · ${u.email}`} ancho="max-w-xl" onClose={onClose}
      pie={<><span className="mr-auto text-xs text-slate-500">{marcadas.length ? `${marcadas.length} empresa(s) asignada(s)` : 'Sin límite: ve todas'}</span><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton onClick={() => void guardar()}>Guardar</Boton></>}>
      {error && <div className="mb-3"><Aviso>{error}</Aviso></div>}
      <p className="mb-3 text-sm text-slate-600">Marque las empresas que este usuario puede ver y registrar. Si no marca ninguna, no tiene límite por empresa (solo rige su perfil).</p>
      {!empresas ? <p className="text-sm text-slate-400">Cargando…</p> : (
        <ul className="max-h-72 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200">
          {empresas.map((e) => (
            <li key={e.id}><label className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm hover:bg-slate-50"><input type="checkbox" checked={marcadas.includes(e.id)} onChange={() => alternar(e.id)} />{e.razon_social}<span className="ml-auto font-mono text-xs text-slate-400">{e.ruc}</span></label></li>
          ))}
          {!empresas.length && <li className="p-4 text-sm text-slate-400">Aún no hay empresas registradas.</li>}
        </ul>
      )}
    </Modal>
  )
}

/** Menú «···» de cada fila: las acciones sobre un usuario. */
function MenuFila({ etiqueta, acciones }: { etiqueta: string; acciones: { texto: string; onClick: () => void; peligro?: boolean; oculta?: boolean }[] }) {
  const [abierto, setAbierto] = useState(false)
  const raiz = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (!abierto) return
    const fuera = (e: MouseEvent) => { if (!raiz.current?.contains(e.target as Node)) setAbierto(false) }
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setAbierto(false) }
    document.addEventListener('mousedown', fuera); document.addEventListener('keydown', esc)
    return () => { document.removeEventListener('mousedown', fuera); document.removeEventListener('keydown', esc) }
  }, [abierto])
  return (
    <div ref={raiz} className="relative inline-block">
      <button type="button" aria-label={`Acciones de ${etiqueta}`} aria-haspopup="menu" aria-expanded={abierto} onClick={() => setAbierto((a) => !a)}
        className="grid size-9 place-items-center rounded-full border border-slate-200 bg-white text-marino-950 transition hover:border-slate-400 hover:bg-slate-50"><MoreHorizontal className="size-4" aria-hidden /></button>
      {abierto && (
        <ul role="menu" className="absolute right-0 z-10 mt-1 min-w-52 overflow-hidden rounded-[14px] border border-slate-200 bg-white py-1 shadow-lg">
          {acciones.filter((a) => !a.oculta).map((a) => (
            <li key={a.texto} role="none"><button type="button" role="menuitem" onClick={() => { setAbierto(false); a.onClick() }} className={cn('block w-full px-4 py-2 text-left text-[13px] leading-5 transition hover:bg-slate-50', a.peligro ? 'text-error' : 'text-marino-950')}>{a.texto}</button></li>
          ))}
        </ul>
      )}
    </div>
  )
}

export default function Usuarios() {
  const { user: yo } = useAuth()
  const [pag, setPag] = useState<Listado | null>(null)
  const [n, setN] = useState(1)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState('')
  const [temporal, setTemporal] = useState<Temporal | null>(null)
  const [perfiles, setPerfiles] = useState<PerfilResumen[]>([])
  const [empresas, setEmpresas] = useState<EmpresaMin[]>([])
  const [rol, setRol] = useState('')
  const [empresa, setEmpresa] = useState('')
  const [estado, setEstado] = useState('activos')
  const [texto, setTexto] = useState('')
  const [buscar, setBuscar] = useState('')
  const [asignando, setAsignando] = useState<Usuario | null>(null)
  const [cambiando, setCambiando] = useState<Usuario | null>(null)
  const [nuevo, setNuevo] = useState(false)

  useEffect(() => { const t = setTimeout(() => { setBuscar(texto.trim()); setN(1) }, 300); return () => clearTimeout(t) }, [texto])

  const cargar = useCallback(async () => {
    setCargando(true)
    const q = new URLSearchParams({ page: String(n), por_pagina: '15' })
    if (rol) q.set('rol', rol)
    if (empresa) q.set('empresa', empresa)
    if (estado) q.set('estado', estado)
    if (buscar) q.set('buscar', buscar)
    try {
      setPag(await api<Listado>(`/usuarios?${q}`))
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Error al cargar')
    } finally { setCargando(false) }
  }, [n, rol, empresa, estado, buscar])
  useEffect(() => { void cargar() }, [cargar])

  const cargarPerfiles = useCallback(() => { api<{ roles: PerfilResumen[] }>('/roles').then((r) => setPerfiles(r.roles)).catch(() => undefined) }, [])
  useEffect(() => {
    cargarPerfiles()
    api<Pagina<EmpresaMin>>('/empresas?por_pagina=200').then((p) => setEmpresas(p.data)).catch(() => undefined)
  }, [cargarPerfiles])

  const nombrePerfil = (k: string) => perfiles.find((r) => r.clave === k)?.nombre ?? k
  const lista = pag?.data ?? []
  const filtrar = (f: () => void) => { f(); setN(1) }

  async function accion(fn: () => Promise<void>) {
    setError('')
    try { await fn(); await cargar(); cargarPerfiles() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar la acción') }
  }
  const post = (u: Usuario, ruta: string) => api(`/usuarios/${u.id}/${ruta}`, { method: 'POST' })

  function acceso(u: Usuario): { titulo: string; detalle: string } {
    const nombres = u.empresas_nombres ?? []
    if (u.role === 'gerencia' || nombres.length === 0) return { titulo: 'Todas', detalle: 'Todas las empresas' }
    return { titulo: nombres[0], detalle: nombres.length === 1 ? '1 empresa' : `+${nombres.length - 1} más` }
  }

  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Administración · Usuarios y permisos" titulo="Usuarios y permisos" subtitulo="Quién entra a Zurzam, con qué perfil y a qué empresas.">
        <Boton onClick={() => setNuevo(true)} className="inline-flex items-center gap-2"><Plus className="size-4" aria-hidden /> Nuevo usuario</Boton>
      </EncabezadoPagina>
      {error && <Aviso>{error}</Aviso>}
      {temporal && (
        <Aviso tipo="ok">
          Contraseña temporal de <b>{temporal.quien}</b>: <code className="rounded bg-white px-1.5 py-0.5 font-mono">{temporal.clave}</code>. Se muestra una sola vez; compártala por un canal seguro. El usuario deberá cambiarla al ingresar.
          <button className="ml-3 underline" onClick={() => void navigator.clipboard?.writeText(temporal.clave)}>Copiar</button>
          <button className="ml-3 underline" onClick={() => setTemporal(null)}>Ocultar</button>
        </Aviso>
      )}

      <div className="flex flex-wrap items-center gap-3">
        <div className="filtros-movil flex flex-wrap items-center gap-3 max-md:w-full">
        <Filtro icono={<ShieldCheck className={icono} aria-hidden />} etiqueta="Perfil" valor={rol} onChange={(v) => filtrar(() => setRol(v))} opciones={[{ valor: '', texto: 'Todos' }, ...perfiles.map((p) => ({ valor: p.clave, texto: p.nombre }))]} />
        <Filtro icono={<Building2 className={icono} aria-hidden />} etiqueta="Empresa" valor={empresa} onChange={(v) => filtrar(() => setEmpresa(v))} opciones={[{ valor: '', texto: 'Todas' }, ...empresas.map((e) => ({ valor: String(e.id), texto: e.razon_social }))]} />
        <Filtro icono={<Check className={icono} aria-hidden />} etiqueta="Estado" valor={estado} onChange={(v) => filtrar(() => setEstado(v))} opciones={[{ valor: '', texto: 'Todos' }, { valor: 'activos', texto: 'Activos' }, { valor: 'inactivos', texto: 'Inactivos' }]} />
        </div>
        <label className="relative w-full md:ml-auto md:w-72">
          <Search className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-slate-400" aria-hidden />
          <input type="search" value={texto} onChange={(e) => setTexto(e.target.value)} placeholder="Buscar usuario o correo" aria-label="Buscar usuario o correo"
            className="w-full rounded-full border border-slate-200 bg-white py-2.5 pr-4 pl-10 text-sm outline-none focus:border-azul-600" />
        </label>
      </div>

      <div className="grid items-start gap-6 lg:grid-cols-[300px_minmax(0,1fr)]">
        <Tarjeta titulo="Perfiles" subtitulo="Qué ve y qué registra cada uno">
          <ul className="flex flex-col gap-1">
            {perfiles.map((p) => {
              const activo = rol === p.clave
              return (
                <li key={p.clave}>
                  <button type="button" aria-pressed={activo} onClick={() => filtrar(() => setRol(activo ? '' : p.clave))}
                    className={cn('flex w-full items-center gap-3 rounded-[12px] px-3 py-2.5 text-left transition', activo ? 'bg-azul-50' : 'hover:bg-slate-50')}>
                    <Avatar sigla={siglas(p.nombre)} />
                    <Nombre titulo={p.nombre} detalle={p.descripcion ?? undefined} />
                    <span className="grid min-w-6 place-items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs leading-4 font-semibold text-slate-600">{p.usuarios}</span>
                  </button>
                </li>
              )
            })}
            {perfiles.length === 0 && <li className="text-sm text-slate-400">Cargando…</li>}
          </ul>
        </Tarjeta>

        <Tarjeta titulo="Usuarios" subtitulo={pag?.resumen ? `${pag.resumen.total} usuarios · ${pag.resumen.activos} activos` : 'Cargando…'}>
          <div className="overflow-x-auto" aria-busy={cargando}>
            <table className="w-full text-[13px] leading-5">
              <thead>
                <tr className="text-left text-[11px] leading-4 font-semibold tracking-[0.04em] text-slate-400 uppercase">
                  <th className="rounded-l-[10px] bg-slate-50 px-4 py-2.5">Usuario</th><th className="bg-slate-50 px-4 py-2.5">Perfil</th><th className="bg-slate-50 px-4 py-2.5">Acceso a</th>
                  <th className="bg-slate-50 px-4 py-2.5">Estado</th><th className="bg-slate-50 px-4 py-2.5">Ingreso</th><th className="rounded-r-[10px] bg-slate-50 px-4 py-2.5"><span className="sr-only">Acciones</span></th>
                </tr>
              </thead>
              <tbody className={cn(cargando && 'opacity-50')}>
                {lista.map((u) => {
                  const esYo = u.id === yo?.id
                  const bloqueado = u.bloqueado_hasta && new Date(u.bloqueado_hasta) > new Date()
                  const a = acceso(u)
                  return (
                    <tr key={u.id} className={cn('border-b border-slate-100 align-middle', !u.activo && 'text-slate-400')}>
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-3">
                          <Avatar sigla={siglas(u.name)} tono={u.activo ? undefined : 'alerta'} />
                          <Nombre titulo={esYo ? `${u.name} (usted)` : u.name} detalle={u.email} />
                        </div>
                      </td>
                      <td className="px-4 py-3"><span className={cn('inline-block rounded-full px-3 py-1 text-xs leading-4 font-semibold whitespace-nowrap', u.role === 'gerencia' ? 'bg-azul-50 text-azul-600' : 'bg-slate-100 text-slate-600')}>{nombrePerfil(u.role)}</span></td>
                      <td className="px-4 py-3"><span className="block font-semibold text-marino-950">{a.titulo}</span><span className="block text-[11px] leading-4 text-slate-400">{a.detalle}</span></td>
                      <td className="px-4 py-3">
                        {!u.activo ? <Insignia tono="neutro" punto>Inactivo</Insignia> : bloqueado ? <Insignia tono="alerta" punto>Bloqueado</Insignia> : u.debe_cambiar_password ? <Insignia tono="alerta" punto>Debe cambiar clave</Insignia> : <Insignia tono="exito" punto>Activo</Insignia>}
                      </td>
                      <td className="px-4 py-3 whitespace-nowrap text-slate-800">{ingreso(u.ultimo_ingreso)}</td>
                      <td className="px-4 py-3 text-right">
                        <MenuFila etiqueta={u.name} acciones={[
                          { texto: 'Cambiar perfil', onClick: () => setCambiando(u), oculta: esYo },
                          { texto: 'Asignar empresas', onClick: () => setAsignando(u), oculta: u.role === 'gerencia' },
                          { texto: 'Restablecer clave', onClick: () => confirm(`¿Restablecer la contraseña de ${u.name}? Se cerrarán sus sesiones.`) && void accion(async () => {
                            const r = await api<{ password_temporal: string }>(`/usuarios/${u.id}/reset-password`, { method: 'POST' })
                            setTemporal({ quien: u.email, clave: r.password_temporal })
                          }) },
                          { texto: 'Desactivar', peligro: true, oculta: !u.activo || esYo, onClick: () => confirm(`¿Desactivar a ${u.name}? Perderá el acceso de inmediato.`) && void accion(async () => { await post(u, 'desactivar') }) },
                          { texto: 'Activar', oculta: u.activo, onClick: () => void accion(async () => { await post(u, 'activar') }) },
                        ]} />
                      </td>
                    </tr>
                  )
                })}
                {!cargando && lista.length === 0 && <tr><td colSpan={6} className="px-4 py-10 text-center text-slate-400">Sin usuarios con esos filtros</td></tr>}
              </tbody>
            </table>
          </div>
          {cargando && !pag && <p className="text-center text-sm text-slate-400" role="status">Cargando…</p>}
          {pag && <Paginador actual={pag.current_page} ultima={pag.last_page} total={pag.total} desde={pag.from} hasta={pag.to} cargando={cargando} onCambio={setN} />}
          <div className="flex items-start gap-3 rounded-[12px] bg-azul-50 px-4 py-3 text-[13px] leading-5 text-slate-700">
            <Info className="mt-0.5 size-4 shrink-0 text-azul-600" aria-hidden />
            <span>Cada perfil ve solo sus empresas. Gerencia ve todo. Desactivar a un usuario no borra lo que registró.</span>
          </div>
        </Tarjeta>
      </div>

      {nuevo && <NuevoUsuario perfiles={perfiles} onClose={() => setNuevo(false)} onCreado={(t) => { setNuevo(false); setTemporal(t); void cargar(); cargarPerfiles() }} />}
      {cambiando && <CambiarPerfil u={cambiando} perfiles={perfiles} onClose={() => setCambiando(null)} onGuardado={() => { setCambiando(null); void cargar(); cargarPerfiles() }} />}
      {asignando && <AsignarEmpresas u={asignando} perfil={nombrePerfil(asignando.role)} onClose={() => setAsignando(null)} onGuardado={() => { setAsignando(null); void cargar() }} />}
    </div>
  )
}

function NuevoUsuario({ perfiles, onClose, onCreado }: { perfiles: PerfilResumen[]; onClose: () => void; onCreado: (t: Temporal) => void }) {
  const [nombre, setNombre] = useState('')
  const [email, setEmail] = useState('')
  const [rol, setRol] = useState(perfiles.find((p) => p.clave !== 'gerencia')?.clave ?? perfiles[0]?.clave ?? '')
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState(false)
  async function crear(e: FormEvent) {
    e.preventDefault()
    setError(''); setOcupado(true)
    try {
      const u = await api<Usuario & { password_temporal: string }>('/usuarios', { method: 'POST', body: JSON.stringify({ name: nombre, email, role: rol }) })
      onCreado({ quien: u.email, clave: u.password_temporal })
    } catch (err) { setError(err instanceof Error ? err.message : 'No se pudo crear el usuario') } finally { setOcupado(false) }
  }
  return (
    <Modal eyebrow="Usuarios y permisos" titulo="Nuevo usuario" subtitulo="Se genera una contraseña temporal que deberá cambiar al ingresar." ancho="max-w-xl" onClose={onClose}
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton type="submit" form="form-nuevo-usuario" disabled={ocupado || !rol}>{ocupado ? 'Creando…' : 'Crear usuario'}</Boton></>}>
      <form id="form-nuevo-usuario" onSubmit={(e) => void crear(e)} className="flex flex-col gap-4">
        {error && <Aviso>{error}</Aviso>}
        <Campo id="u-nombre" etiqueta="Nombre" required value={nombre} onChange={(e) => setNombre(e.target.value)} />
        <Campo id="u-email" etiqueta="Correo" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
        <label htmlFor="u-rol" className="block text-sm">
          <span className="mb-1 block font-medium text-slate-600">Perfil</span>
          <select id="u-rol" value={rol} onChange={(e) => setRol(e.target.value)} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2">
            {perfiles.map((p) => <option key={p.clave} value={p.clave}>{p.nombre}</option>)}
          </select>
        </label>
      </form>
    </Modal>
  )
}

function CambiarPerfil({ u, perfiles, onClose, onGuardado }: { u: Usuario; perfiles: PerfilResumen[]; onClose: () => void; onGuardado: () => void }) {
  const [rol, setRol] = useState(u.role)
  const [error, setError] = useState('')
  async function guardar() {
    setError('')
    try { await api(`/usuarios/${u.id}`, { method: 'PUT', body: JSON.stringify({ role: rol }) }); onGuardado() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cambiar el perfil') }
  }
  return (
    <Modal eyebrow="Perfil" titulo={u.name} subtitulo={u.email} ancho="max-w-md" onClose={onClose}
      pie={<><Boton variante="borde" onClick={onClose}>Cancelar</Boton><Boton disabled={rol === u.role} onClick={() => void guardar()}>Guardar</Boton></>}>
      {error && <div className="mb-3"><Aviso>{error}</Aviso></div>}
      <ul className="flex flex-col gap-1">
        {perfiles.map((p) => (
          <li key={p.clave}>
            <label className={cn('flex cursor-pointer items-center gap-3 rounded-[12px] px-3 py-2.5 transition', rol === p.clave ? 'bg-azul-50' : 'hover:bg-slate-50')}>
              <input type="radio" name="perfil" checked={rol === p.clave} onChange={() => setRol(p.clave)} />
              <Nombre titulo={p.nombre} detalle={p.descripcion ?? undefined} />
            </label>
          </li>
        ))}
      </ul>
    </Modal>
  )
}

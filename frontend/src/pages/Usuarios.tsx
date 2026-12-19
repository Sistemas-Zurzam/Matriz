import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Paginador } from '@/components/Paginador'
import { Modal } from '@/components/Modal'
import { Aviso, Boton, Campo, EncabezadoPagina } from '@/components/ui'
import { api, type EmpresaMin, type Pagina, type Rol, type Usuario } from '@/lib/api'

type Temporal = { quien: string; clave: string }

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

export default function Usuarios() {
  const { user: yo } = useAuth()
  const [lista, setLista] = useState<Usuario[]>([])
  const [pag, setPag] = useState<Pagina<Usuario> | null>(null)
  const [n, setN] = useState(1)
  const [error, setError] = useState('')
  const [temporal, setTemporal] = useState<Temporal | null>(null)
  const [nombre, setNombre] = useState('')
  const [email, setEmail] = useState('')
  const [roles, setRoles] = useState<{ clave: string; nombre: string }[]>([])
  const [rol, setRol] = useState<Rol>('')
  const [asignando, setAsignando] = useState<Usuario | null>(null)

  const cargar = useCallback(async () => {
    try {
      const r = await api<Pagina<Usuario>>(`/usuarios?page=${n}&por_pagina=15`)
      setPag(r); setLista(r.data)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Error al cargar')
    }
  }, [n])

  useEffect(() => {
    void cargar()
    api<{ roles: { clave: string; nombre: string }[] }>('/roles').then((r) => { setRoles(r.roles); setRol((x) => x || (r.roles.find((y) => y.clave !== 'gerencia') ?? r.roles[0])?.clave || '') }).catch(() => undefined)
  }, [cargar])
  const nombrePerfil = (k: string) => roles.find((r) => r.clave === k)?.nombre ?? k

  async function accion(fn: () => Promise<void>) {
    setError('')
    try {
      await fn()
      await cargar()
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo completar la acción')
    }
  }

  const crear = (e: FormEvent) => {
    e.preventDefault()
    void accion(async () => {
      const u = await api<Usuario & { password_temporal: string }>('/usuarios', { method: 'POST', body: JSON.stringify({ name: nombre, email, role: rol }) })
      setTemporal({ quien: u.email, clave: u.password_temporal })
      setNombre('')
      setEmail('')
    })
  }

  const post = (u: Usuario, ruta: string) => api(`/usuarios/${u.id}/${ruta}`, { method: 'POST' })

  return (
    <div className="space-y-6">
      <EncabezadoPagina eyebrow="Administración · Usuarios y permisos" titulo="Usuarios y permisos" subtitulo="Quién entra a Zurzam, con qué perfil y a qué empresas y áreas." />
      {error && <Aviso>{error}</Aviso>}
      {temporal && (
        <Aviso tipo="ok">
          Contraseña temporal de <b>{temporal.quien}</b>: <code className="rounded bg-white px-1.5 py-0.5 font-mono">{temporal.clave}</code>. Se muestra una sola vez; compártala por un canal seguro. El usuario deberá cambiarla al ingresar.
          <button className="ml-3 underline" onClick={() => void navigator.clipboard?.writeText(temporal.clave)}>Copiar</button>
          <button className="ml-3 underline" onClick={() => setTemporal(null)}>Ocultar</button>
        </Aviso>
      )}

      <form onSubmit={crear} className="grid gap-3 rounded-[20px] border border-slate-100 bg-white p-4 sm:grid-cols-4 sm:items-end">
        <Campo id="u-nombre" etiqueta="Nombre" required value={nombre} onChange={(e) => setNombre(e.target.value)} />
        <Campo id="u-email" etiqueta="Correo" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
        <label htmlFor="u-rol" className="block text-sm">
          <span className="mb-1 block font-medium text-slate-700">Perfil</span>
          <select id="u-rol" value={rol} onChange={(e) => setRol(e.target.value)} className="w-full rounded-[10px] border border-slate-200 bg-white px-3 py-2">
            {roles.map((r) => <option key={r.clave} value={r.clave}>{r.nombre}</option>)}
          </select>
        </label>
        <Boton type="submit">Crear usuario</Boton>
      </form>

      <div className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-left text-slate-600">
            <tr><th className="p-3">Nombre</th><th className="p-3">Correo</th><th className="p-3">Perfil</th><th className="p-3">Empresas</th><th className="p-3">Estado</th><th className="p-3">Acciones</th></tr>
          </thead>
          <tbody>
            {lista.map((u) => {
              const esYo = u.id === yo?.id
              const bloqueado = u.bloqueado_hasta && new Date(u.bloqueado_hasta) > new Date()
              return (
                <tr key={u.id} className="border-t border-slate-100">
                  <td className="p-3">{u.name}{esYo && <span className="ml-2 text-xs text-slate-400">(usted)</span>}</td>
                  <td className="p-3">{u.email}</td>
                  <td className="p-3">
                    <select aria-label={`Perfil de ${u.name}`} disabled={esYo} value={u.role} className="rounded border border-slate-200 px-2 py-1 disabled:bg-slate-100"
                      onChange={(e) => void accion(async () => { await api(`/usuarios/${u.id}`, { method: 'PUT', body: JSON.stringify({ role: e.target.value }) }) })}>
                      {roles.map((r) => <option key={r.clave} value={r.clave}>{r.nombre}</option>)}
                    </select>
                  </td>
                  <td className="p-3">
                    {u.role === 'gerencia' ? <span className="text-slate-500">Todas</span>
                      : <button type="button" className="text-left text-corp hover:underline" onClick={() => setAsignando(u)}>{u.empresas?.length ? `${u.empresas.length} asignada(s)` : 'Todas · Asignar'}</button>}
                  </td>
                  <td className="p-3">
                    {!u.activo ? <span className="text-red-700">Desactivado</span> : bloqueado ? <span className="text-amber-700">Bloqueado</span> : u.debe_cambiar_password ? <span className="text-amber-700">Debe cambiar clave</span> : <span className="text-emerald-700">Activo</span>}
                  </td>
                  <td className="space-x-2 p-3 whitespace-nowrap">
                    {u.activo
                      ? <Boton variante="peligro" disabled={esYo} onClick={() => confirm(`¿Desactivar a ${u.name}? Perderá el acceso de inmediato.`) && void accion(async () => { await post(u, 'desactivar') })}>Desactivar</Boton>
                      : <Boton variante="borde" onClick={() => void accion(async () => { await post(u, 'activar') })}>Activar</Boton>}
                    <Boton variante="borde" onClick={() => confirm(`¿Restablecer la contraseña de ${u.name}? Se cerrarán sus sesiones.`) && void accion(async () => {
                      const r = await api<{ password_temporal: string }>(`/usuarios/${u.id}/reset-password`, { method: 'POST' })
                      setTemporal({ quien: u.email, clave: r.password_temporal })
                    })}>Restablecer clave</Boton>
                  </td>
                </tr>
              )
            })}
            {lista.length === 0 && <tr><td colSpan={6} className="p-6 text-center text-slate-400">Sin usuarios</td></tr>}
          </tbody>
        </table>
      </div>
      {pag && <Paginador actual={pag.current_page} ultima={pag.last_page} total={pag.total} desde={pag.from} hasta={pag.to} onCambio={setN} />}
      {asignando && <AsignarEmpresas u={asignando} perfil={nombrePerfil(asignando.role)} onClose={() => setAsignando(null)} onGuardado={() => { setAsignando(null); void cargar() }} />}
    </div>
  )
}

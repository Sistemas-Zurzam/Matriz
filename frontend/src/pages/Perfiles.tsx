import { useCallback, useEffect, useMemo, useState } from 'react'
import { KeyRound, Lock, Plus, Trash2, Users } from 'lucide-react'
import { Spinner } from '@/components/Cargando'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api } from '@/lib/api'
import { cn } from '@/lib/utils'

type Permisos = Record<string, string[]>
type Perfil = { id: number; clave: string; nombre: string; descripcion: string | null; sistema: boolean; usuarios: number; permisos: Permisos; consulta_tesoreria?: boolean }
type Modulo = { clave: string; titulo: string; acciones: string[] }
type Accion = { clave: string; titulo: string }
type Datos = { roles: Perfil[]; modulos: Modulo[]; acciones: Accion[] }

const NUEVO = 0

/** Perfiles de usuario y qué puede hacer cada uno en cada módulo. Solo Gerencia entra aquí. */
export default function Perfiles() {
  const [datos, setDatos] = useState<Datos | null>(null)
  const [sel, setSel] = useState<number>(NUEVO)
  const [nombre, setNombre] = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [permisos, setPermisos] = useState<Permisos>({})
  const [error, setError] = useState('')
  const [ok, setOk] = useState('')
  const [guardando, setGuardando] = useState(false)

  const cargar = useCallback(async (elegir?: number) => {
    try {
      const d = await api<Datos>('/roles')
      setDatos(d)
      const id = elegir ?? sel
      const p = d.roles.find((r) => r.id === id)
      setSel(p ? p.id : NUEVO)
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cargar') }
  }, [sel])
  useEffect(() => { void cargar() }, []) // eslint-disable-line react-hooks/exhaustive-deps

  const actual = datos?.roles.find((r) => r.id === sel) ?? null
  useEffect(() => {
    setNombre(actual?.nombre ?? ''); setDescripcion(actual?.descripcion ?? ''); setPermisos(actual ? structuredClone(actual.permisos) : {})
  }, [actual?.id, datos]) // eslint-disable-line react-hooks/exhaustive-deps

  const total = useMemo(() => Object.values(permisos).reduce((n, a) => n + a.length, 0), [permisos])

  function alternar(modulo: string, accion: string) {
    setPermisos((p) => {
      const a = new Set(p[modulo] ?? [])
      if (a.has(accion)) { a.delete(accion); if (accion === 'ver') a.clear() } else { a.add(accion); a.add('ver') }   // sin «ver» no hay nada más
      const n = { ...p, [modulo]: [...a] }
      if (!n[modulo].length) delete n[modulo]
      return n
    })
  }

  async function guardar() {
    setError(''); setOk(''); setGuardando(true)
    try {
      const cuerpo = JSON.stringify({ nombre, descripcion: descripcion || null, permisos })
      if (actual) {
        await api(`/roles/${actual.id}`, { method: 'PUT', body: cuerpo })
        await cargar(actual.id); setOk('Perfil actualizado. Los cambios rigen desde la siguiente acción de cada usuario.')
      } else {
        const nuevo = await api<{ id: number }>('/roles', { method: 'POST', body: cuerpo })
        await cargar(nuevo.id); setOk('Perfil creado.')
      }
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo guardar') } finally { setGuardando(false) }
  }

  const sinGuardar = !!actual && JSON.stringify(Object.entries(permisos).map(([k, v]) => [k, [...v].sort()]).sort()) !== JSON.stringify(Object.entries(actual.permisos).map(([k, v]) => [k, [...v].sort()]).sort())

  /** Da o quita al instante el ver de flujo de efectivo y cruces (Tesorería, solo lectura). */
  async function consultaTesoreria(activo: boolean) {
    if (!actual) return
    if (activo && !confirm(`¿Permitir que «${actual.nombre}» consulte Tesorería (flujo de efectivo y cruces)? Solo podrá ver, no registrar. Confirme antes con Gerencia.`)) return
    setError(''); setOk('')
    try {
      await api(`/roles/${actual.id}/consulta-tesoreria`, { method: 'PUT', body: JSON.stringify({ activo }) })
      await cargar(actual.id)
      setOk(activo ? 'Listo: este perfil ya puede consultar el flujo de efectivo y los cruces.' : 'Listo: este perfil ya no ve Tesorería.')
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo cambiar') }
  }

  async function eliminar() {
    if (!actual || !confirm(`¿Eliminar el perfil «${actual.nombre}»?`)) return
    try { await api(`/roles/${actual.id}`, { method: 'DELETE' }); await cargar(NUEVO) } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo eliminar') }
  }

  if (!datos) return error ? <Aviso>{error}</Aviso> : <Spinner />
  const soloLectura = !!actual?.sistema

  return (
    <div className="space-y-4">
      <div>
        <EncabezadoPagina eyebrow="Administración · Perfiles" titulo="Perfiles y permisos" subtitulo="Qué ve y qué registra cada perfil." />
        <p className="text-sm text-slate-500">Un perfil dice qué módulos ve cada usuario y qué puede hacer en ellos. Además, a cada usuario se le puede limitar a ciertas empresas desde Usuarios.</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-[280px_minmax(0,1fr)]">
        <aside className="space-y-2">
          {datos.roles.map((r) => (
            <button key={r.id} onClick={() => { setSel(r.id); setError(''); setOk('') }} className={cn('w-full rounded-xl border p-3 text-left transition', sel === r.id ? 'border-corp bg-corp-claro/40 ring-1 ring-corp' : 'border-slate-200 bg-white hover:border-slate-200')}>
              <div className="flex items-center gap-2 font-medium">{r.sistema ? <Lock size={14} className="text-slate-400" aria-hidden /> : <KeyRound size={14} className="text-slate-400" aria-hidden />}{r.nombre}</div>
              <div className="mt-0.5 flex items-center gap-1 text-xs text-slate-500"><Users size={12} aria-hidden />{r.usuarios} usuario(s){r.sistema && ' · acceso total'}</div>
            </button>
          ))}
          <button onClick={() => { setSel(NUEVO); setError(''); setOk('') }} className={cn('flex w-full items-center gap-2 rounded-xl border border-dashed p-3 text-left text-sm font-medium', sel === NUEVO ? 'border-corp text-corp' : 'border-slate-200 text-slate-600 hover:border-slate-400')}><Plus size={15} aria-hidden />Nuevo perfil</button>
        </aside>

        <section className="rounded-xl border border-slate-100 bg-white p-5">
          {error && <div className="mb-3"><Aviso>{error}</Aviso></div>}
          {ok && <div className="mb-3"><Aviso tipo="ok">{ok}</Aviso></div>}
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="block text-sm"><span className="mb-1 block font-medium text-slate-700">Nombre del perfil</span>
              <input value={nombre} disabled={soloLectura} onChange={(e) => setNombre(e.target.value)} maxLength={80} placeholder="Ej.: Contabilidad (solo lectura)" className="w-full rounded-lg border border-slate-200 px-3 py-2 disabled:bg-slate-100" /></label>
            <label className="block text-sm"><span className="mb-1 block font-medium text-slate-700">Descripción</span>
              <input value={descripcion} disabled={soloLectura} onChange={(e) => setDescripcion(e.target.value)} maxLength={255} className="w-full rounded-lg border border-slate-200 px-3 py-2 disabled:bg-slate-100" /></label>
          </div>

          {soloLectura ? (
            <div className="mt-5"><Aviso tipo="info">Gerencia tiene acceso total: ve y hace todo, valida, administra usuarios y perfiles, y no tiene límite por empresa. Este perfil no se puede modificar.</Aviso></div>
          ) : (
            <>
              {actual && (
                <div className="mt-5 flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
                  <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold text-marino-950">Consultar Tesorería (flujo de efectivo y cruces)</p>
                    <p className="text-xs leading-4 text-slate-500">Solo lectura: Ingresos y egresos, Bancos, Préstamos y Por cobrar y pagar. Es lo que necesita para ver el flujo de efectivo y los cruces con Contabilidad. Rige al instante.</p>
                    {sinGuardar && <p className="mt-1 text-xs text-amber-700">Guarde primero los cambios de la tabla para usar el interruptor.</p>}
                  </div>
                  <button type="button" role="switch" aria-checked={!!actual.consulta_tesoreria} aria-label="Consultar Tesorería" disabled={sinGuardar} onClick={() => void consultaTesoreria(!actual.consulta_tesoreria)}
                    className={cn('relative h-6 w-11 shrink-0 rounded-full transition disabled:opacity-50', actual.consulta_tesoreria ? 'bg-azul-600' : 'bg-slate-300')}>
                    <span className={cn('absolute top-0.5 left-0.5 size-5 rounded-full bg-white transition-transform', actual.consulta_tesoreria && 'translate-x-5')} />
                  </button>
                  <span className="w-16 text-sm font-semibold text-marino-950">{actual.consulta_tesoreria ? 'Activado' : 'Apagado'}</span>
                </div>
              )}
              <div className="mt-5 overflow-x-auto rounded-lg border border-slate-200">
                <table className="w-full text-sm">
                  <thead className="bg-slate-50 text-xs text-slate-600">
                    <tr><th className="p-3 text-left font-medium">Módulo</th>{datos.acciones.map((a) => <th key={a.clave} className="px-2 py-3 text-center font-medium">{a.titulo}</th>)}</tr>
                  </thead>
                  <tbody>
                    {datos.modulos.map((m) => (
                      <tr key={m.clave} className="border-t border-slate-100">
                        <td className="p-3 font-medium">{m.titulo}</td>
                        {datos.acciones.map((a) => (
                          <td key={a.clave} className="px-2 py-3 text-center">
                            {m.acciones.includes(a.clave)
                              ? <input type="checkbox" aria-label={`${a.titulo} en ${m.titulo}`} checked={permisos[m.clave]?.includes(a.clave) ?? false} onChange={() => alternar(m.clave, a.clave)} className="h-4 w-4 accent-[#1b4f9c]" />
                              : <span className="text-slate-300" aria-hidden>—</span>}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <ul className="mt-3 space-y-1 text-xs text-slate-500">
                <li>• «Ver» es la base: quien puede registrar, editar, validar o exportar un módulo también lo ve.</li>
                <li>• Todo perfil con algún permiso ve además <b>Empresas</b> y los <b>Catálogos</b>, porque los formularios los necesitan. Socios, marcas y personas siguen los permisos de Empresas.</li>
                <li>• «Validar y reabrir» nunca permite validar un registro que la misma persona registró.</li>
              </ul>
              <div className="mt-5 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-4">
                {actual && <Boton variante="peligro" disabled={actual.usuarios > 0} onClick={() => void eliminar()}><Trash2 size={14} className="mr-1.5 inline" aria-hidden />Eliminar perfil</Boton>}
                {actual && actual.usuarios > 0 && <span className="text-xs text-slate-500">Tiene usuarios asignados; cámbieles el perfil para poder eliminarlo.</span>}
                <span className="ml-auto text-xs text-slate-500">{total ? `${Object.keys(permisos).length} módulo(s) con acceso` : 'Sin permisos: el usuario no verá ningún módulo'}</span>
                <Boton disabled={guardando || nombre.trim().length < 3} onClick={() => void guardar()}>{actual ? 'Guardar cambios' : 'Crear perfil'}</Boton>
              </div>
            </>
          )}
        </section>
      </div>
    </div>
  )
}

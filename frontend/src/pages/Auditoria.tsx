import { useEffect, useState } from 'react'
import { Aviso, Boton, EncabezadoPagina } from '@/components/ui'
import { api, type Pagina } from '@/lib/api'

interface Evento {
  id: number
  accion: string
  recurso: string | null
  registro_id: number | null
  detalle: Record<string, unknown> | null
  ip: string | null
  created_at: string
  user: { name: string; email: string } | null
}

const ACCIONES = ['login', 'login_fallido', 'cuenta_bloqueada', 'logout', 'cambio_password', 'usuario_creado', 'usuario_editado', 'usuario_desactivado', 'usuario_activado', 'password_reseteada', 'crear', 'editar', 'eliminar', 'validar', 'reabrir', 'bitacora_verificada']

interface Verificacion {
  integra: boolean
  revisadas: number
  rota_en: number | null
  motivo: string | null
}

export default function Auditoria() {
  const [ver, setVer] = useState<Verificacion | null>(null)
  const [verificando, setVerificando] = useState(false)
  const [pag, setPag] = useState<Pagina<Evento> | null>(null)
  const [pagina, setPagina] = useState(1)
  const [accion, setAccion] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    const q = new URLSearchParams({ page: String(pagina), ...(accion ? { accion } : {}) })
    api<Pagina<Evento>>(`/auditoria?${q}`).then(setPag).catch((e: Error) => setError(e.message))
  }, [pagina, accion])

  const verificar = () => {
    setVerificando(true)
    api<Verificacion>('/auditoria/verificar').then(setVer).catch((e: Error) => setError(e.message)).finally(() => setVerificando(false))
  }

  return (
    <div className="space-y-4">
      <EncabezadoPagina eyebrow="Control · Auditoría" titulo="Bitácora de auditoría" subtitulo="Quién hizo qué y cuándo. Cada registro queda encadenado." />
      <p className="text-sm text-slate-500">Registro de solo lectura: no se puede modificar ni borrar.</p>
      {error && <Aviso>{error}</Aviso>}
      <div className="flex flex-wrap items-center gap-3 text-sm" data-testid="integridad-bitacora">
        <Boton variante="borde" disabled={verificando} onClick={verificar}>{verificando ? 'Verificando…' : 'Verificar integridad'}</Boton>
        {ver?.integra && <span className="rounded bg-emerald-50 px-2 py-1 text-emerald-700">Íntegra: {ver.revisadas} entradas encadenadas sin alteraciones</span>}
        {ver && !ver.integra && <span className="rounded bg-red-50 px-2 py-1 text-red-700">Alterada en la entrada #{ver.rota_en}: {ver.motivo}</span>}
        <span className="text-slate-400">Cada entrada incluye la huella de la anterior; cualquier cambio posterior rompe la cadena.</span>
      </div>
      <label className="block text-sm">
        <span className="mr-2 text-slate-600">Acción</span>
        <select value={accion} onChange={(e) => { setAccion(e.target.value); setPagina(1) }} className="rounded border border-slate-200 px-2 py-1">
          <option value="">Todas</option>
          {ACCIONES.map((a) => <option key={a} value={a}>{a}</option>)}
        </select>
      </label>
      <div className="overflow-x-auto rounded-[20px] border border-slate-100 bg-white">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-left text-slate-600">
            <tr><th className="p-3">Fecha</th><th className="p-3">Usuario</th><th className="p-3">Acción</th><th className="p-3">Registro</th><th className="p-3">Detalle</th><th className="p-3">IP</th></tr>
          </thead>
          <tbody>
            {pag?.data.map((e) => (
              <tr key={e.id} className="border-t border-slate-100 align-top">
                <td className="p-3 whitespace-nowrap">{new Date(e.created_at).toLocaleString('es-PE')}</td>
                <td className="p-3">{e.user?.name ?? '—'}</td>
                <td className="p-3 font-mono text-xs">{e.accion}</td>
                <td className="p-3">{e.recurso ? `${e.recurso} #${e.registro_id ?? ''}` : '—'}</td>
                <td className="max-w-md p-3 font-mono text-xs break-words text-slate-600">{e.detalle ? JSON.stringify(e.detalle) : ''}</td>
                <td className="p-3">{e.ip}</td>
              </tr>
            ))}
            {pag && pag.data.length === 0 && <tr><td colSpan={6} className="p-6 text-center text-slate-400">Sin eventos</td></tr>}
          </tbody>
        </table>
      </div>
      {pag && (
        <div className="flex items-center gap-3 text-sm">
          <Boton variante="borde" disabled={pagina <= 1} onClick={() => setPagina(pagina - 1)}>Anterior</Boton>
          <span>Página {pag.current_page} de {pag.last_page} · {pag.total} eventos</span>
          <Boton variante="borde" disabled={pagina >= pag.last_page} onClick={() => setPagina(pagina + 1)}>Siguiente</Boton>
        </div>
      )}
    </div>
  )
}

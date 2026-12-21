const TOKEN_KEY = 'matriz_token'

export const getToken = () => localStorage.getItem(TOKEN_KEY)
export const setToken = (t: string) => localStorage.setItem(TOKEN_KEY, t)
export const clearToken = () => localStorage.removeItem(TOKEN_KEY)

const BASE_URL = import.meta.env.VITE_API_URL ?? '/api'

export class ApiError extends Error {
  status: number
  body: Record<string, unknown>
  constructor(status: number, body: Record<string, unknown>) {
    super(typeof body.message === 'string' ? body.message : `Error ${status}`)
    this.status = status
    this.body = body
  }
}

/** Se dispara cuando el servidor rechaza la sesión (token vencido, usuario dado de baja). */
export const SESSION_EXPIRED = 'matriz:session-expired'

/** Peticiones en curso: alimentan la barra de carga global para que siempre se vea que el sistema está trabajando. */
let enCurso = 0
const oyentes = new Set<() => void>()
const avisar = () => oyentes.forEach((f) => f())
export const suscribirCarga = (f: () => void) => { oyentes.add(f); return () => { oyentes.delete(f) } }
export const peticionesEnCurso = () => enCurso

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  enCurso++; avisar()
  try { return await llamar<T>(path, init) } finally { enCurso--; avisar() }
}

async function llamar<T>(path: string, init: RequestInit): Promise<T> {
  const token = getToken()
  let res: Response
  try {
    res = await fetch(`${BASE_URL}${path}`, {
      ...init,
      headers: {
        ...(init.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
        Accept: 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...init.headers,
      },
    })
  } catch {
    throw new ApiError(0, { message: 'No se pudo conectar con el servidor. Verifique su conexión e intente nuevamente.' })
  }
  if (!res.ok) {
    const body = await res.json().catch(() => ({}))
    if (res.status >= 500 && !body.message) body.message = 'El servidor no está disponible en este momento. Intente nuevamente en unos minutos.'
    if (res.status === 401 && token && !path.startsWith('/auth/login')) {
      clearToken()
      window.dispatchEvent(new Event(SESSION_EXPIRED))
    }
    // Laravel devuelve los errores de campo en body.errors: se muestran juntos.
    if (res.status === 422 && body.errors) {
      body.message = (Object.values(body.errors) as string[][]).flat().join(' ')
    }
    throw new ApiError(res.status, body)
  }
  return res.json() as Promise<T>
}

export type Rol = string   // clave del perfil: gerencia, tesoreria, rrhh o uno creado en Perfiles
export type Accion = 'ver' | 'crear' | 'editar' | 'eliminar' | 'aprobar' | 'validar' | 'exportar'

export interface Perfil {
  id: number
  name: string
  email: string
  role: Rol
  role_nombre: string
  debe_cambiar_password: boolean
  menu: string[]
  permisos: Record<string, Accion[]>
}

export interface Usuario {
  id: number
  name: string
  email: string
  role: Rol
  activo: boolean
  debe_cambiar_password: boolean
  bloqueado_hasta: string | null
  created_at: string
  empresas?: number[]
  empresas_nombres?: string[]
  ultimo_ingreso?: string | null
}

export interface Pagina<T> {
  data: T[]
  current_page: number
  last_page: number
  total: number
  from: number | null
  to: number | null
}

interface TokenResponse {
  access_token: string
  user: Perfil
}

export async function login(email: string, password: string): Promise<Perfil> {
  const data = await api<TokenResponse>('/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) })
  setToken(data.access_token)
  return data.user
}

export async function cambiarPassword(actual: string, nueva: string, confirmacion: string): Promise<Perfil> {
  const data = await api<TokenResponse>('/auth/password', {
    method: 'POST',
    body: JSON.stringify({ actual, nueva, nueva_confirmation: confirmacion }),
  })
  setToken(data.access_token)
  return data.user
}

export const me = () => api<Perfil>('/auth/me')

export async function logout() {
  try {
    await api('/auth/logout', { method: 'POST' })
  } catch {
    // si el servidor ya no reconoce la sesión, igual se cierra localmente
  } finally {
    clearToken()
  }
}

export type TipoCampo = 'texto' | 'largo' | 'numero' | 'entero' | 'fecha' | 'periodo' | 'bool' | 'select' | 'empresa' | 'marca' | 'cuenta' | 'departamento' | 'centro_costo'

export interface CampoEsquema {
  clave: string
  etiqueta: string
  tipo: TipoCampo
  requerido: boolean
  opciones: string[] | null
  seccion: string
}

export interface RecursoEsquema {
  titulo: string
  acciones: Accion[]
  valida: boolean
  campos: CampoEsquema[]
  calculados: { clave: string; etiqueta: string }[]
}

export type Esquema = Record<string, RecursoEsquema>

export interface ErrorFila { fila: number; mensajes: string[] }
export interface ResumenHoja { hoja: string; recurso: string | null; creadas: number; errores: ErrorFila[]; total_errores: number; omitida?: string }
export interface ResultadoCarga { ok: boolean; simulacion: boolean; hojas: ResumenHoja[]; total_creadas: number; total_errores: number; importacion_id?: number }
export interface Lote { id: number; archivo: string; resumen: Record<string, number>; revertida_at: string | null; created_at: string; user?: { name: string } | null }

/** Descarga un archivo del servidor (lleva el token de sesión, por eso no es un simple enlace). */
export async function descargar(path: string, nombre: string): Promise<void> {
  const token = getToken()
  let res: Response
  try {
    res = await fetch(`${BASE_URL}${path}`, { headers: token ? { Authorization: `Bearer ${token}`, Accept: 'application/json' } : {} })
  } catch {
    throw new Error('No se pudo conectar con el servidor.')
  }
  if (!res.ok) throw new Error((await res.json().catch(() => ({ message: '' }))).message || 'No se pudo descargar el archivo')
  const url = URL.createObjectURL(await res.blob())
  const a = Object.assign(document.createElement('a'), { href: url, download: nombre })
  a.click()
  URL.revokeObjectURL(url)
}

export type Autor = { id: number; name: string } | null
export type Fila = Record<string, unknown> & { id: number; estado: string; tiene_archivo?: boolean; sustento_nombre?: string | null; creado_por: number | null; creador?: Autor; validador?: Autor; created_at?: string; updated_at?: string }
export type EmpresaMin = { id: number; ruc: string; razon_social: string }

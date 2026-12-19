import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'
import * as API from '@/lib/api'

interface AuthState {
  user: API.Perfil | null
  cargando: boolean
  entrar: (email: string, password: string) => Promise<API.Perfil>
  cambiarPassword: (actual: string, nueva: string, confirmacion: string) => Promise<void>
  salir: () => Promise<void>
}

const Ctx = createContext<AuthState | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<API.Perfil | null>(null)
  const [cargando, setCargando] = useState(!!API.getToken())

  useEffect(() => {
    if (!API.getToken()) return
    API.me()
      .then(setUser)
      .catch(() => API.clearToken())
      .finally(() => setCargando(false))
  }, [])

  useEffect(() => {
    const onExpired = () => setUser(null)
    window.addEventListener(API.SESSION_EXPIRED, onExpired)
    return () => window.removeEventListener(API.SESSION_EXPIRED, onExpired)
  }, [])

  const entrar = useCallback(async (email: string, password: string) => {
    const u = await API.login(email, password)
    setUser(u)
    return u
  }, [])

  const cambiarPassword = useCallback(async (actual: string, nueva: string, confirmacion: string) => {
    setUser(await API.cambiarPassword(actual, nueva, confirmacion))
  }, [])

  const salir = useCallback(async () => {
    await API.logout()
    setUser(null)
  }, [])

  const valor = useMemo(() => ({ user, cargando, entrar, cambiarPassword, salir }), [user, cargando, entrar, cambiarPassword, salir])
  return <Ctx.Provider value={valor}>{children}</Ctx.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const c = useContext(Ctx)
  if (!c) throw new Error('useAuth fuera de AuthProvider')
  return c
}

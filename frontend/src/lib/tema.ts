import { useCallback, useState } from 'react'

export type Tema = 'claro' | 'oscuro'
const CLAVE = 'tema'

export const temaGuardado = (): Tema => {
  try { return localStorage.getItem(CLAVE) === 'oscuro' ? 'oscuro' : 'claro' } catch { return 'claro' }
}

/** Marca la raíz del documento; los colores del modo oscuro viven en index.css bajo `.dark`. */
export function aplicarTema(t: Tema) {
  document.documentElement.classList.toggle('dark', t === 'oscuro')
  try { localStorage.setItem(CLAVE, t) } catch { /* sin almacenamiento: el cambio dura la sesión */ }
}

export function useTema() {
  const [tema, setTema] = useState<Tema>(() => (document.documentElement.classList.contains('dark') ? 'oscuro' : 'claro'))
  const alternar = useCallback(() => {
    const nuevo: Tema = document.documentElement.classList.contains('dark') ? 'claro' : 'oscuro'
    aplicarTema(nuevo)
    setTema(nuevo)
  }, [])
  return { tema, alternar }
}

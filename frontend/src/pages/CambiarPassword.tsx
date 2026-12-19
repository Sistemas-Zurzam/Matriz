import { useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Aviso, Boton, Campo } from '@/components/ui'

export default function CambiarPassword() {
  const { user, cambiarPassword, salir } = useAuth()
  const navegar = useNavigate()
  const [actual, setActual] = useState('')
  const [nueva, setNueva] = useState('')
  const [confirmar, setConfirmar] = useState('')
  const [error, setError] = useState('')
  const [enviando, setEnviando] = useState(false)
  const obligatorio = user?.debe_cambiar_password

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setError('')
    if (nueva !== confirmar) return setError('La confirmación no coincide con la nueva contraseña.')
    setEnviando(true)
    try {
      await cambiarPassword(actual, nueva, confirmar)
      navegar('/', { replace: true })
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No se pudo cambiar la contraseña')
    } finally {
      setEnviando(false)
    }
  }

  return (
    <main className={obligatorio ? 'grid min-h-screen place-items-center bg-slate-100 p-4' : ''}>
      <form onSubmit={enviar} className="w-full max-w-sm space-y-4 rounded-xl bg-white p-6 shadow">
        <h1 className="text-lg font-semibold">Cambiar contraseña</h1>
        {obligatorio && <Aviso tipo="info">Es su primer ingreso o su clave fue restablecida: debe elegir una contraseña nueva para continuar.</Aviso>}
        {error && <Aviso>{error}</Aviso>}
        <Campo id="actual" etiqueta="Contraseña actual" type="password" autoComplete="current-password" required value={actual} onChange={(e) => setActual(e.target.value)} />
        <Campo id="nueva" etiqueta="Contraseña nueva (mínimo 10, con letras y números)" type="password" autoComplete="new-password" required minLength={10} value={nueva} onChange={(e) => setNueva(e.target.value)} />
        <Campo id="confirmar" etiqueta="Repita la contraseña nueva" type="password" autoComplete="new-password" required value={confirmar} onChange={(e) => setConfirmar(e.target.value)} />
        <div className="flex gap-2">
          <Boton type="submit" disabled={enviando}>{enviando ? 'Guardando…' : 'Guardar'}</Boton>
          {obligatorio && <Boton type="button" variante="borde" onClick={() => void salir()}>Salir</Boton>}
        </div>
      </form>
    </main>
  )
}

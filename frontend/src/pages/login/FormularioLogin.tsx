import { useId, useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { LoaderCircle } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { Boton } from '@/components/ui'
import iconoCandado from '@/assets/login/candado.svg'

export const CLASE_CAMPO = 'w-full rounded-[10px] border border-slate-200 bg-white px-3.5 py-[11px] text-sm leading-5 text-slate-800 outline-none placeholder:text-slate-400 focus:border-azul-600 focus:ring-[0.5px] focus:ring-azul-600'
export const CLASE_ETIQUETA = 'text-xs leading-4 font-medium text-slate-600'

export default function FormularioLogin() {
  const { entrar } = useAuth()
  const uid = useId()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState('')
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setError('')
    setEnviando(true)
    try {
      await entrar(email.trim(), password)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'No se pudo iniciar sesión')
      setEnviando(false)
    }
  }

  return (
    <form onSubmit={enviar} className="flex flex-col gap-5">
      <div className="flex flex-col gap-1.5">
        <label htmlFor={`${uid}-email`} className={CLASE_ETIQUETA}>Correo</label>
        <input id={`${uid}-email`} type="email" autoComplete="username" required autoFocus placeholder="nombre@zurzam.com" value={email} onChange={(e) => setEmail(e.target.value)} className={CLASE_CAMPO} />
      </div>

      <div className="flex flex-col gap-1.5">
        <label htmlFor={`${uid}-pass`} className={CLASE_ETIQUETA}>Contraseña</label>
        <div className="relative">
          <input id={`${uid}-pass`} type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} className={`${CLASE_CAMPO} pr-10`} />
          <img src={iconoCandado} alt="" aria-hidden className="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2" />
        </div>
      </div>

      <div className="flex justify-end">
        <Link to="/recuperar" className="text-[13px] leading-5 font-semibold text-azul-600 hover:underline">¿Olvidaste tu contraseña?</Link>
      </div>

      <div aria-live="polite" className="empty:hidden">
        {error && <div role="alert" className="rounded-xl bg-error/10 px-3.5 py-2.5 text-[13px] leading-5 text-slate-800">{error}</div>}
      </div>

      <Boton type="submit" disabled={enviando} className="flex w-full items-center justify-center gap-2 disabled:cursor-wait">
        {enviando && <LoaderCircle size={18} className="animate-spin" aria-hidden />}
        {enviando ? 'Verificando…' : 'Ingresar'}
      </Boton>
    </form>
  )
}

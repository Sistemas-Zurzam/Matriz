import { useId, useState, type FormEvent } from 'react'
import { Eye, EyeOff, LoaderCircle } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { cn } from '@/lib/utils'

/** Lógica y campos compartidos por los tres diseños; solo cambia el tono (claro u oscuro). */
export default function FormularioLogin({ tono = 'claro' }: { tono?: 'claro' | 'oscuro' }) {
  const { entrar } = useAuth()
  const uid = useId()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [ver, setVer] = useState(false)
  const [error, setError] = useState('')
  const [enviando, setEnviando] = useState(false)
  const oscuro = tono === 'oscuro'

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

  const etiqueta = cn('mb-1.5 block text-[13px] font-medium', oscuro ? 'text-slate-300' : 'text-slate-700')
  const campo = cn(
    'w-full rounded-lg border px-3.5 py-2.5 text-[15px] transition outline-none',
    oscuro
      ? 'border-white/15 bg-white/5 text-white placeholder:text-slate-500 focus:border-corp-claro focus:bg-white/10 focus:ring-2 focus:ring-corp-claro/40'
      : 'border-slate-200 bg-white text-slate-900 placeholder:text-slate-400 focus:border-corp focus:ring-2 focus:ring-corp/20',
  )

  return (
    <form onSubmit={enviar} className="space-y-5" noValidate={false}>
      <div aria-live="polite">
        {error && (
          <div role="alert" className={cn('rounded-lg border px-3.5 py-2.5 text-sm', oscuro ? 'border-red-400/40 bg-red-500/10 text-red-200' : 'border-red-200 bg-red-50 text-red-800')}>
            {error}
          </div>
        )}
      </div>

      <div>
        <label htmlFor={`${uid}-email`} className={etiqueta}>Correo corporativo</label>
        <input id={`${uid}-email`} type="email" autoComplete="username" required autoFocus placeholder="nombre@empresa.pe"
          value={email} onChange={(e) => setEmail(e.target.value)} className={campo} />
      </div>

      <div>
        <label htmlFor={`${uid}-pass`} className={etiqueta}>Contraseña</label>
        <div className="relative">
          <input id={`${uid}-pass`} type={ver ? 'text' : 'password'} autoComplete="current-password" required
            value={password} onChange={(e) => setPassword(e.target.value)} className={cn(campo, 'pr-11')} />
          <button type="button" onClick={() => setVer(!ver)} aria-label={ver ? 'Ocultar contraseña' : 'Mostrar contraseña'} aria-pressed={ver}
            className={cn('absolute inset-y-0 right-0 grid w-11 place-items-center rounded-r-lg', oscuro ? 'text-slate-400 hover:text-white' : 'text-slate-400 hover:text-slate-700')}>
            {ver ? <EyeOff size={18} /> : <Eye size={18} />}
          </button>
        </div>
      </div>

      <button type="submit" disabled={enviando}
        className={cn(
          'flex w-full items-center justify-center gap-2 rounded-lg px-4 py-3 text-[15px] font-semibold text-white shadow-sm transition disabled:cursor-wait disabled:opacity-70',
          oscuro ? 'bg-corp hover:bg-corp-claro focus-visible:ring-2 focus-visible:ring-white/60' : 'bg-marino-900 hover:bg-marino-800 focus-visible:ring-2 focus-visible:ring-corp/50 focus-visible:ring-offset-2',
        )}>
        {enviando && <LoaderCircle size={18} className="animate-spin" />}
        {enviando ? 'Verificando…' : 'Ingresar'}
      </button>

      <p className={cn('text-[13px] leading-relaxed', oscuro ? 'text-slate-400' : 'text-slate-500')}>
        ¿Olvidó su contraseña? Solicite el restablecimiento a Gerencia.
      </p>
    </form>
  )
}

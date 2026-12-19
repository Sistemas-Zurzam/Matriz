import { Lock } from 'lucide-react'
import { Navigate } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import FormularioLogin from './login/FormularioLogin'
import { AVISO, Marca } from './login/Marca'

/** Login ejecutivo: tarjeta centrada sobre fondo marino con textura sutil. */
export default function Login() {
  const { user } = useAuth()
  if (user) return <Navigate to="/" replace />

  return (
    <main className="relative flex min-h-screen flex-col overflow-hidden bg-marino-950 text-white">
      <div aria-hidden="true" className="absolute inset-0"
        style={{ backgroundImage: 'radial-gradient(60rem 36rem at 50% -10%, rgba(61,120,207,.28), transparent 60%), radial-gradient(40rem 30rem at 100% 100%, rgba(27,79,156,.22), transparent 60%)' }} />
      <div aria-hidden="true" className="absolute inset-0 opacity-[0.07]"
        style={{ backgroundImage: 'linear-gradient(#fff 1px, transparent 1px), linear-gradient(90deg, #fff 1px, transparent 1px)', backgroundSize: '56px 56px', maskImage: 'radial-gradient(ellipse at 50% 35%, #000 10%, transparent 70%)' }} />
      <div aria-hidden="true" className="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-corp-claro to-transparent" />

      <header className="relative px-8 pt-8 sm:px-12"><Marca claro /></header>

      <div className="relative flex flex-1 items-center justify-center px-4 py-10">
        <div className="w-full max-w-[26rem] rounded-2xl border border-white/10 bg-white/[0.045] p-8 shadow-2xl shadow-black/40 backdrop-blur-md sm:p-9">
          <div className="mb-7 flex items-center gap-3">
            <span className="grid size-10 place-items-center rounded-lg bg-corp/25 text-corp-claro ring-1 ring-corp-claro/40"><Lock size={19} /></span>
            <div>
              <h1 className="text-xl font-semibold tracking-tight">Acceso seguro</h1>
              <p className="text-sm text-slate-400">Ingrese con su cuenta corporativa</p>
            </div>
          </div>
          <FormularioLogin tono="oscuro" />
        </div>
      </div>

      <footer className="relative px-6 pb-7 text-center text-xs text-slate-500">{AVISO} · © 2026 Grupo Zurzam</footer>
    </main>
  )
}

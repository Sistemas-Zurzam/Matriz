import { Navigate } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import iconoAlerta from '@/assets/icons/alerta.svg'
import FormularioLogin from './login/FormularioLogin'
import { PantallaAcceso } from './login/Marca'

/** Diseño "10 · Ingreso". */
export default function Login() {
  const { user } = useAuth()
  if (user) return <Navigate to="/" replace />

  return (
    <PantallaAcceso>
      <h1 className="whitespace-nowrap">Ingresa a Zurzam</h1>
      <p className="text-sm leading-5 text-slate-600">Usa el correo que te dio el administrador.</p>
      <FormularioLogin />
      <div className="flex items-center gap-2.5 rounded-xl bg-azul-600/10 px-3.5 py-2.5">
        <img src={iconoAlerta} alt="" aria-hidden className="size-4 shrink-0" />
        <p className="text-[13px] leading-5 text-slate-800">Solo para Gerencia, jefes de área, Tesorería, Contabilidad y RR. HH. Pide tu acceso al administrador. Toda la actividad queda registrada.</p>
      </div>
    </PantallaAcceso>
  )
}

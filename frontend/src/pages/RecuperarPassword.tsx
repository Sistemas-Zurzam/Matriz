import { useId, useState, type FormEvent } from 'react'
import { Link, Navigate } from 'react-router-dom'
import { useAuth } from '@/auth/AuthContext'
import { Boton } from '@/components/ui'
import iconoAlerta from '@/assets/icons/alerta.svg'
import chevron from '@/assets/login/chevron.svg'
import { CLASE_CAMPO, CLASE_ETIQUETA } from './login/FormularioLogin'
import { PantallaAcceso } from './login/Marca'

/**
 * Diseño "11 · Recuperar contraseña".
 * El sistema todavía no envía correos (no hay integración autorizada), así que no se promete un enlace:
 * el restablecimiento lo hace Gerencia desde Usuarios. Cuando exista el envío, aquí se llama a la API.
 */
export default function RecuperarPassword() {
  const { user } = useAuth()
  const uid = useId()
  const [email, setEmail] = useState('')
  const [enviado, setEnviado] = useState(false)
  if (user) return <Navigate to="/" replace />

  function enviar(e: FormEvent) {
    e.preventDefault()
    setEnviado(true)
  }

  return (
    <PantallaAcceso>
      <Link to="/login" className="flex items-center gap-1.5 self-start text-[13px] leading-5 font-semibold text-azul-600 hover:underline">
        <img src={chevron} alt="" aria-hidden className="size-4 rotate-180" />Volver a ingresar
      </Link>
      <h1 className="whitespace-nowrap">Recupera tu contraseña</h1>
      <p className="text-sm leading-5 text-slate-600">Hoy Gerencia restablece las contraseñas. Escribe tu correo para ver cómo pedirlo.</p>
      <form onSubmit={enviar} className="flex flex-col gap-5">
        <div className="flex flex-col gap-1.5">
          <label htmlFor={`${uid}-email`} className={CLASE_ETIQUETA}>Correo</label>
          <input id={`${uid}-email`} type="email" autoComplete="username" required autoFocus placeholder="nombre@zurzam.com" value={email} onChange={(e) => { setEmail(e.target.value); setEnviado(false) }} className={CLASE_CAMPO} />
        </div>
        <Boton type="submit" className="w-full">Continuar</Boton>
      </form>
      {enviado && (
        <div role="status" className="flex items-center gap-2.5 rounded-xl bg-azul-600/10 px-3.5 py-2.5">
          <img src={iconoAlerta} alt="" aria-hidden className="size-4 shrink-0" />
          <p className="text-[13px] leading-5 text-slate-800">El sistema no envía enlaces por correo. Pide a Gerencia que restablezca la contraseña de {email.trim()}; te dará una temporal y el sistema te pedirá cambiarla al ingresar.</p>
        </div>
      )}
    </PantallaAcceso>
  )
}

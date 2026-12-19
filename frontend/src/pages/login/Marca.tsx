import logoZurzam from '@/assets/logo-zurzam-negativo.svg'
import elipseGrande from '@/assets/login/elipse-grande.svg'
import elipseChica from '@/assets/login/elipse-chica.svg'

const EMPRESAS = ['LIVEX AGENCY', 'Overshark', 'BRAVOS', 'Box Prime', 'ZAZU', 'Outsourcing Zurzam']

/** Pantalla dividida de acceso: panel de marca a la izquierda y el formulario a la derecha (diseños 10 y 11). */
export function PantallaAcceso({ children }: { children: React.ReactNode }) {
  return (
    <div className="flex min-h-screen bg-slate-50">
      <aside className="relative hidden w-[620px] max-w-[50%] shrink-0 flex-col gap-6 overflow-hidden bg-marino-950 p-16 lg:flex">
        <img src={logoZurzam} alt="Zurzam" width={119} height={82} className="h-[81.772px] w-[119.282px]" />
        <div className="flex-1" />
        <img src={elipseGrande} alt="" aria-hidden className="pointer-events-none absolute top-[120px] left-[300px] size-[420px] max-w-none" />
        <img src={elipseChica} alt="" aria-hidden className="pointer-events-none absolute top-[380px] left-[420px] size-[320px] max-w-none" />
        <p className="relative font-titulo text-[40px] leading-[48px] font-bold tracking-[-0.015em] text-white">Gestión y rentabilidad del grupo, en un solo lugar.</p>
        <p className="relative text-base leading-6 text-azul-200">Cuánto cuesta y cuánto gana cada empresa y cada área, con históricos desde 2024.</p>
        <ul className="relative flex flex-wrap gap-2" aria-label="Empresas del grupo">
          {EMPRESAS.map((e) => (
            <li key={e} className="rounded-full border border-white/[0.14] bg-white/[0.08] px-3 py-1.5 text-xs leading-4 font-medium text-azul-100">{e}</li>
          ))}
        </ul>
      </aside>
      <main className="flex min-w-0 flex-1 items-center justify-center p-6">
        <div className="flex w-full max-w-[440px] flex-col gap-5 rounded-[24px] border border-slate-100 bg-white p-10">{children}</div>
      </main>
    </div>
  )
}

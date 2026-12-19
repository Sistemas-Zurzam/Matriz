import type { Fila } from '@/lib/api'

export type Criterio = { clave: string; etiqueta: string; ok: boolean }

const lleno = (v: unknown) => v !== null && v !== undefined && String(v).trim() !== ''
const DIAS_REVISION = 90

/**
 * Qué tan completa está la ficha de una razón social. Cada criterio es verificable en el propio registro:
 * no se estima nada. Los socios cuentan solo si suman exactamente 100 %.
 */
export function completitud(e: Fila, socios: Fila[], hoy = new Date()) {
  const suma = Math.round(socios.reduce((a, s) => a + (Number(s.participacion_directa) || 0), 0) * 100) / 100
  const rev = lleno(e.fecha_ultima_revision) ? new Date(String(e.fecha_ultima_revision).slice(0, 10)) : null
  const dias = rev && !Number.isNaN(rev.getTime()) ? Math.floor((hoy.getTime() - rev.getTime()) / 86_400_000) : null
  const criterios: Criterio[] = [
    { clave: 'situacion', etiqueta: 'Estado y condición del RUC', ok: lleno(e.estado_ruc) && lleno(e.condicion_tributaria) },
    { clave: 'regimenes', etiqueta: 'Régimen tributario y laboral', ok: lleno(e.regimen_tributario) && lleno(e.regimen_laboral) },
    { clave: 'representacion', etiqueta: 'Representante legal y gerente', ok: lleno(e.representante_legal) && lleno(e.gerente) },
    { clave: 'domicilio', etiqueta: 'Domicilio fiscal', ok: lleno(e.domicilio_fiscal) },
    { clave: 'actividad', etiqueta: 'Actividad real y servicios', ok: lleno(e.actividad) && (lleno(e.servicios_presta) || lleno(e.servicios_recibe)) },
    { clave: 'socios', etiqueta: socios.length ? `Socios que sumen 100 % (hoy ${suma} %)` : 'Socios y accionistas (100 %)', ok: socios.length > 0 && suma === 100 },
    { clave: 'costos', etiqueta: 'Los tres costos de estructura', ok: lleno(e.costo_adm_mensual) && lleno(e.costo_tributario_mensual) && lleno(e.costo_laboral_mensual) },
    { clave: 'sustento', etiqueta: 'Sustento (archivo o referencia)', ok: !!e.tiene_archivo || lleno(e.sustento) },
    { clave: 'revision', etiqueta: dias === null ? 'Revisión reciente (sin fecha de revisión)' : `Revisión de los últimos ${DIAS_REVISION} días (hace ${dias})`, ok: dias !== null && dias >= 0 && dias <= DIAS_REVISION },
    { clave: 'operativo', etiqueta: 'Estado operativo', ok: lleno(e.estado_operativo) },
  ]
  const hechos = criterios.filter((c) => c.ok).length
  return { porcentaje: Math.round((hechos / criterios.length) * 100), criterios, faltan: criterios.filter((c) => !c.ok) }
}

export const nivel = (p: number) => (p >= 90 ? { barra: 'bg-emerald-500', texto: 'text-emerald-700' } : p >= 60 ? { barra: 'bg-amber-500', texto: 'text-amber-700' } : { barra: 'bg-red-500', texto: 'text-red-700' })

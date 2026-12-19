import type { CampoEsquema } from '@/lib/api'

const dinero = new Intl.NumberFormat('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** Texto para mostrar en tablas. Los importes vienen del servidor como cadenas decimales. */
export function mostrar(c: Pick<CampoEsquema, 'tipo' | 'clave'>, v: unknown): string {
  if (v === null || v === undefined || v === '') return '—'
  switch (c.tipo) {
    case 'numero':
      return dinero.format(Number(v))
    case 'fecha': {
      const [y, m, d] = String(v).slice(0, 10).split('-')
      return `${d}/${m}/${y}`
    }
    case 'bool':
      return v ? 'Sí' : 'No'
    default:
      return String(v)
  }
}

export const importe = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : dinero.format(Number(v)))

import { useEffect, useState } from 'react'
import { api, type Fila, type Pagina, type TipoCampo } from '@/lib/api'

/** Listas de apoyo (marcas, departamentos, centros de costo) que los registros enlazan por clave. */
export interface Listas {
  marcas: Fila[]
  departamentos: Fila[]
  centrosCosto: Fila[]
}

const vacias: Listas = { marcas: [], departamentos: [], centrosCosto: [] }

export function useListas(): Listas {
  const [listas, setListas] = useState<Listas>(vacias)
  useEffect(() => {
    let vivo = true
    Promise.all([api<Pagina<Fila>>('/catalogos?por_pagina=200'), api<Pagina<Fila>>('/marcas?por_pagina=200')])
      .then(([c, m]) => {
        if (vivo) setListas({ marcas: m.data, departamentos: c.data.filter((x) => x.tipo === 'departamento'), centrosCosto: c.data.filter((x) => x.tipo === 'centro_costo') })
      })
      .catch(() => undefined)
    return () => { vivo = false }
  }, [])
  return listas
}

export const esTipoLista = (t: TipoCampo) => t === 'marca' || t === 'departamento' || t === 'centro_costo'

/** Opciones de un campo de lista; las marcas se limitan a las de la empresa elegida. */
export function opcionesDe(tipo: TipoCampo, l: Listas, empresaId?: string): Fila[] {
  if (tipo === 'marca') return empresaId ? l.marcas.filter((m) => String(m.empresa_id) === empresaId) : []
  return tipo === 'departamento' ? l.departamentos : tipo === 'centro_costo' ? l.centrosCosto : []
}

export function nombreDeLista(tipo: TipoCampo, l: Listas, id: unknown): string | undefined {
  const lista = tipo === 'marca' ? l.marcas : tipo === 'departamento' ? l.departamentos : l.centrosCosto
  const f = lista.find((x) => String(x.id) === String(id))
  return f ? String(f.nombre) : undefined
}

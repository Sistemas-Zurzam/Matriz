import type { Fila } from '@/lib/api'

const num = (v: unknown) => (v === null || v === undefined || v === '' ? 0 : Number(v))
const redondear = (n: number) => Math.round(n * 100) / 100

export type Nodo = { id: string; etiqueta: string; persona: boolean; nivel: number }
export type Arista = { id: number; de: string; a: string; pct: number | null }

const clavePersona = (s: Fila) => `p:${String(s.socio)}`
const claveEmpresa = (id: unknown) => `e:${Number(id)}`

/** Cadena societaria en niveles: arriba las personas; cada empresa queda un nivel por debajo de las empresas que la poseen. */
export function armarEstructura(empresas: { id: number; razon_social: string }[], socios: Fila[]) {
  const validas = socios.filter((s) => empresas.some((e) => e.id === Number(s.empresa_id)))
  const duenos = new Map<number, number[]>()   // empresa -> empresas que son sus socias
  for (const s of validas) {
    if (s.socio_empresa_id) duenos.set(Number(s.empresa_id), [...(duenos.get(Number(s.empresa_id)) ?? []), Number(s.socio_empresa_id)])
  }
  const memo = new Map<number, number>()
  const nivelEmpresa = (id: number, ruta: Set<number>): number => {
    if (memo.has(id)) return memo.get(id)!
    if (ruta.has(id)) return 1                     // ciclo: se corta para no repetir sin fin
    ruta.add(id)
    const n = 1 + Math.max(0, ...(duenos.get(id) ?? []).map((d) => nivelEmpresa(d, ruta)))
    ruta.delete(id)
    memo.set(id, n)
    return n
  }
  const nodos: Nodo[] = []
  for (const nombre of new Set(validas.filter((s) => !s.socio_empresa_id).map((s) => String(s.socio)))) nodos.push({ id: `p:${nombre}`, etiqueta: nombre, persona: true, nivel: 0 })
  for (const e of empresas) nodos.push({ id: claveEmpresa(e.id), etiqueta: e.razon_social, persona: false, nivel: nivelEmpresa(e.id, new Set()) })
  const aristas: Arista[] = validas.map((s) => ({
    id: s.id, de: s.socio_empresa_id ? claveEmpresa(s.socio_empresa_id) : clavePersona(s), a: claveEmpresa(s.empresa_id),
    pct: s.participacion_directa === null || s.participacion_directa === undefined ? null : num(s.participacion_directa),
  }))
  return { nodos, aristas, niveles: Math.max(...nodos.map((n) => n.nivel), 0) + 1 }
}

/** Participación efectiva de cada persona en cada empresa: directa más la que llega a través de otras empresas del grupo. */
export function participacionEfectiva(empresas: { id: number }[], socios: Fila[]) {
  const porEmpresa = new Map<number, Fila[]>()
  for (const s of socios) porEmpresa.set(Number(s.empresa_id), [...(porEmpresa.get(Number(s.empresa_id)) ?? []), s])
  const efectiva = (id: number, ruta: Set<number>): Map<string, number> => {
    const r = new Map<string, number>()
    if (ruta.has(id)) return r
    ruta.add(id)
    for (const s of porEmpresa.get(id) ?? []) {
      const f = num(s.participacion_directa) / 100
      if (s.socio_empresa_id) {
        for (const [p, v] of efectiva(Number(s.socio_empresa_id), ruta)) r.set(p, (r.get(p) ?? 0) + f * v)
      } else r.set(String(s.socio), (r.get(String(s.socio)) ?? 0) + f)
    }
    ruta.delete(id)
    return r
  }
  const filas: { empresaId: number; persona: string; directa: number; indirecta: number; efectiva: number }[] = []
  for (const e of empresas) {
    const total = efectiva(e.id, new Set())
    for (const [persona, v] of total) {
      const directa = (porEmpresa.get(e.id) ?? []).filter((s) => !s.socio_empresa_id && String(s.socio) === persona).reduce((a, s) => a + num(s.participacion_directa), 0)
      filas.push({ empresaId: e.id, persona, directa: redondear(directa), indirecta: redondear(v * 100 - directa), efectiva: redondear(v * 100) })
    }
  }
  return filas
}

export const hayCadena = (socios: Fila[]) => socios.some((s) => !!s.socio_empresa_id)

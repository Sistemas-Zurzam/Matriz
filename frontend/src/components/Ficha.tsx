import { CheckCircle2, FileText, History, Lock, MessageSquareWarning, Printer, RotateCcw, Send, ShieldCheck, ThumbsUp } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useAuth } from '@/auth/AuthContext'
import { Chip } from '@/components/chips'
import { Modal, Seccion } from '@/components/Modal'
import { Etapas } from '@/components/Etapas'
import { PanelCompletitud } from '@/components/Completitud'
import { Aviso, Boton } from '@/components/ui'
import { api, descargar, type Pagina, type CampoEsquema, type EmpresaMin, type Fila, type RecursoEsquema } from '@/lib/api'
import { importe, mostrar } from '@/lib/formato'
import { esTipoLista, nombreDeLista, useListas, type Listas } from '@/lib/listas'

const fecha = (v?: string) => (v ? v.slice(0, 10).split('-').reverse().join('/') : '')

export function agrupar(campos: CampoEsquema[]) {
  const g = new Map<string, CampoEsquema[]>()
  for (const c of campos) g.set(c.seccion, [...(g.get(c.seccion) ?? []), c])
  return [...g.entries()]
}

function Valor({ c, v, empresas, listas }: { c: CampoEsquema; v: unknown; empresas: EmpresaMin[]; listas: Listas }) {
  if (v === null || v === undefined || v === '') return <span className="text-slate-400">Sin registrar</span>
  if (c.tipo === 'empresa') return <>{empresas.find((e) => e.id === Number(v))?.razon_social ?? String(v)}</>
  if (esTipoLista(c.tipo)) return <>{nombreDeLista(c.tipo, listas, v) ?? String(v)}</>
  if (c.tipo === 'select') return <Chip valor={String(v)} />
  if (c.tipo === 'numero' && c.etiqueta.includes('(S/)')) return <span className="tabular-nums">S/ {importe(v)}</span>
  return <span className="break-words whitespace-pre-line">{mostrar(c, v)}</span>
}

type Evento = { id: number; accion: string; detalle: Record<string, unknown> | null; fecha: string; usuario: string | null }

const corto = (v: unknown) => {
  if (v === null || v === undefined || v === '') return 'vacío'
  const t = String(v)
  return t.length > 50 ? `${t.slice(0, 50)}…` : t
}
const fechaHora = (v: string) => { const d = new Date(v); return Number.isNaN(d.getTime()) ? v : `${d.toLocaleDateString('es-PE')} ${d.toLocaleTimeString('es-PE', { hour: '2-digit', minute: '2-digit' })}` }

function describir(e: Evento, def: RecursoEsquema): string {
  const det = e.detalle ?? {}
  switch (e.accion) {
    case 'crear': return 'Registró la ficha'
    case 'validar': return 'Validó el registro'
    case 'estado': return `Pasó a «${corto(det.estado)}»${det.comentario ? `. ${corto(det.comentario)}` : ''}`
    case 'reabrir': return `Reabrió el registro. Motivo: ${corto(det.motivo)}`
    case 'adjuntar': return `Adjuntó el archivo «${corto(det.archivo)}»`
    case 'quitar_archivo': return 'Quitó el archivo de sustento'
    case 'editar': {
      const cambios = Object.entries(det).map(([k, v]) => {
        const x = v as { antes?: unknown; despues?: unknown }
        return `${def.campos.find((c) => c.clave === k)?.etiqueta ?? k}: ${corto(x.antes)} → ${corto(x.despues)}`
      })
      return cambios.length ? `Editó ${cambios.join(' · ')}` : 'Editó el registro'
    }
    default: return e.accion
  }
}

function Historial({ recurso, id, def, version }: { recurso: string; id: number; def: RecursoEsquema; version: number }) {
  const [eventos, setEventos] = useState<Evento[] | null>(null)
  const [fallo, setFallo] = useState(false)
  useEffect(() => {
    let vivo = true
    api<Evento[]>(`/${recurso}/${id}/historial`).then((d) => { if (vivo) { setEventos(d); setFallo(false) } }).catch(() => { if (vivo) setFallo(true) })
    return () => { vivo = false }
  }, [recurso, id, version])
  if (fallo) return <p className="text-sm text-slate-400">No se pudo cargar el historial.</p>
  if (!eventos) return <p className="text-sm text-slate-400">Cargando historial…</p>
  if (!eventos.length) return <p className="text-sm text-slate-400">Sin movimientos registrados (carga inicial).</p>
  return (
    <ol className="relative ml-2 border-l border-slate-200">
      {eventos.map((e) => (
        <li key={e.id} className="relative pb-4 pl-5 last:pb-0">
          <span className={`absolute top-1.5 -left-[5px] size-2.5 rounded-full ring-2 ring-white ${e.accion === 'validar' ? 'bg-emerald-500' : e.accion === 'reabrir' ? 'bg-amber-500' : 'bg-corp'}`} />
          <div className="text-sm text-slate-800">{describir(e, def)}</div>
          <div className="text-xs text-slate-500">{e.usuario ?? 'Usuario dado de baja'} · {fechaHora(e.fecha)}</div>
        </li>
      ))}
    </ol>
  )
}

/** Ficha de un registro: etapas y validación, datos por sección, trazabilidad e historial de cambios. */
export function Ficha({ eyebrow, titulo, subtitulo, def, fila: inicial, empresas, recurso, onClose, onEditar, onCambio }: {
  eyebrow: string; titulo: string; subtitulo?: string; def: RecursoEsquema; fila: Fila; empresas: EmpresaMin[]; recurso: string
  onClose: () => void; onEditar?: (f: Fila) => void; onCambio?: () => void
}) {
  const { user } = useAuth()
  const listas = useListas()
  const [fila, setFila] = useState<Fila>(inicial)
  const [errArchivo, setErrArchivo] = useState('')
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState(false)
  const [version, setVersion] = useState(0)
  const [reabriendo, setReabriendo] = useState(false)
  const [motivo, setMotivo] = useState('')
  const [socios, setSocios] = useState<Fila[] | null>(null)
  useEffect(() => {
    if (recurso !== 'empresas') return
    let vivo = true
    api<Pagina<Fila>>(`/socios?empresa_id=${inicial.id}&por_pagina=200`).then((p) => { if (vivo) setSocios(p.data) }).catch(() => undefined)
    return () => { vivo = false }
  }, [recurso, inicial.id, version])

  const validado = fila.estado === 'Validado' || fila.estado === 'Cerrado'
  const estado = fila.estado
  const bloqueado = !['Registrado', 'Observado'].includes(estado)
  const puedeValidar = def.acciones.includes('validar')
  const puedeAprobar = def.acciones.includes('aprobar')
  const puedeEscribir = def.acciones.includes('crear') || def.acciones.includes('editar')
  const [observando, setObservando] = useState(false)
  const [comentario, setComentario] = useState('')
  const loRegistroYo = fila.creado_por === user?.id
  const quien = (a?: { name: string } | null, f?: string) => (a ? `${a.name}${f ? ` · ${fecha(f)}` : ''}` : null)

  function imprimir() {
    const raiz = document.documentElement
    raiz.classList.add('imprimiendo')
    window.addEventListener('afterprint', () => raiz.classList.remove('imprimiendo'), { once: true })
    window.print()
  }

  async function ejecutar(ruta: string, cuerpo?: object) {
    setError(''); setOcupado(true)
    try {
      const nueva = await api<Fila>(`/${recurso}/${fila.id}/${ruta}`, { method: 'POST', body: cuerpo ? JSON.stringify(cuerpo) : undefined })
      setFila({ ...fila, ...nueva }); setVersion((v) => v + 1); setReabriendo(false); setMotivo(''); setObservando(false); setComentario(''); onCambio?.()
    } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar la acción') } finally { setOcupado(false) }
  }

  return (
    <Modal eyebrow={eyebrow} titulo={titulo} subtitulo={subtitulo} onClose={onClose} pie={<>
      <Boton variante="borde" onClick={onClose}>Cerrar</Boton>
      <Boton variante="borde" onClick={imprimir}><Printer size={15} className="mr-1.5 inline" />Imprimir / PDF</Boton>
      {onEditar && !bloqueado && <Boton variante="borde" onClick={() => onEditar(fila)}>Editar</Boton>}
      {def.valida && puedeEscribir && (estado === 'Registrado' || estado === 'Observado') && <Boton disabled={ocupado} onClick={() => void ejecutar('enviar')}><Send size={15} className="mr-1.5 inline" />{estado === 'Observado' ? 'Reenviar a revisión' : 'Enviar a revisión'}</Boton>}
      {def.valida && puedeAprobar && !loRegistroYo && (estado === 'En revisión' || estado === 'Aprobado') && !observando && <Boton variante="borde" disabled={ocupado} onClick={() => setObservando(true)}><MessageSquareWarning size={15} className="mr-1.5 inline" />Observar</Boton>}
      {def.valida && puedeAprobar && !loRegistroYo && estado === 'En revisión' && <Boton disabled={ocupado} onClick={() => void ejecutar('aprobar')}><ThumbsUp size={15} className="mr-1.5 inline" />Aprobar</Boton>}
      {def.valida && puedeValidar && !loRegistroYo && ['Registrado', 'En revisión', 'Aprobado'].includes(estado) && <Boton disabled={ocupado} onClick={() => void ejecutar('validar')}><ShieldCheck size={15} className="mr-1.5 inline" />Validar registro</Boton>}
      {def.valida && puedeValidar && estado === 'Validado' && <Boton disabled={ocupado} onClick={() => void ejecutar('cerrar')}><Lock size={15} className="mr-1.5 inline" />Cerrar</Boton>}
    </>}>
      <div className="mb-4 hidden border-b border-slate-200 pb-2 text-xs text-slate-600 print:block">
        Grupo Zurzam · Matriz de gestión y control — {eyebrow}: {titulo}. Generado el {new Date().toLocaleDateString('es-PE')} por {user?.name}. Estado: {fila.estado}.
      </div>
      {def.valida && (
        <div className={`mb-6 rounded-lg border px-4 py-3 ${validado ? 'border-emerald-200 bg-emerald-50/60' : 'border-slate-200 bg-slate-50'}`}>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <Etapas estado={fila.estado} />
            {validado && puedeValidar && !reabriendo && (
              <button type="button" className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-600 hover:text-slate-900" onClick={() => setReabriendo(true)}><RotateCcw size={13} />Reabrir para corregir</button>
            )}
          </div>
          <p className="mt-2 flex items-start gap-1.5 text-xs text-slate-600">
            {validado
              ? <><CheckCircle2 size={14} className="mt-px shrink-0 text-emerald-600" />{estado === 'Cerrado' ? 'Cerrado' : 'Validado'} por {quien(fila.validador, fila.updated_at) ?? 'otra persona'}. No se puede editar ni eliminar; solo se reabre con motivo.</>
              : estado === 'Observado'
                ? 'Observado por quien revisa: corrija lo indicado (ver Alertas y planes de acción) y use «Reenviar a revisión».'
                : estado === 'Registrado'
                  ? (puedeEscribir ? 'Cuando termine de registrar, envíe la ficha a revisión.' : 'Pendiente de que el área la envíe a revisión.')
                  : loRegistroYo
                    ? 'Usted registró esta ficha: por control interno la revisa, aprueba y valida otra persona.'
                    : puedeAprobar || puedeValidar
                      ? 'Revise los datos y el archivo de sustento: apruebe, valide u observe con un comentario.'
                      : estado === 'Aprobado' ? 'Aprobado: pendiente de validación de Gerencia.' : 'En revisión.'}
          </p>
          {observando && (
            <div className="mt-3 border-t border-slate-200 pt-3">
              <label className="block text-xs font-medium text-slate-700" htmlFor="comentario-observar">¿Qué debe corregirse? (mínimo 10 caracteres; se abre una alerta para quien registró)</label>
              <textarea id="comentario-observar" rows={2} value={comentario} onChange={(e) => setComentario(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm shadow-sm outline-none focus:border-corp focus:ring-2 focus:ring-corp/20" />
              <div className="mt-2 flex justify-end gap-2">
                <Boton variante="borde" onClick={() => { setObservando(false); setComentario('') }}>Cancelar</Boton>
                <Boton disabled={ocupado || comentario.trim().length < 10} onClick={() => void ejecutar('observar', { comentario: comentario.trim() })}>Observar registro</Boton>
              </div>
            </div>
          )}
          {reabriendo && (
            <div className="mt-3 border-t border-slate-200 pt-3">
              <label className="block text-xs font-medium text-slate-700" htmlFor="motivo-reabrir">Motivo para reabrir (mínimo 10 caracteres)</label>
              <textarea id="motivo-reabrir" rows={2} value={motivo} onChange={(e) => setMotivo(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm shadow-sm outline-none focus:border-corp focus:ring-2 focus:ring-corp/20" />
              <div className="mt-2 flex justify-end gap-2">
                <Boton variante="borde" onClick={() => { setReabriendo(false); setMotivo('') }}>Cancelar</Boton>
                <Boton disabled={ocupado || motivo.trim().length < 10} onClick={() => void ejecutar('reabrir', { motivo: motivo.trim() })}>Reabrir registro</Boton>
              </div>
            </div>
          )}
          {error && <div className="mt-3"><Aviso>{error}</Aviso></div>}
        </div>
      )}
      {recurso === 'empresas' && socios && <Seccion titulo="Calidad de la ficha"><PanelCompletitud empresa={fila} socios={socios} /></Seccion>}
      {agrupar(def.campos).map(([sec, campos]) => (
        <Seccion key={sec} titulo={sec}>
          <dl className="divide-y divide-slate-100 overflow-hidden rounded-lg border border-slate-200 text-sm">
            {campos.map((c) => (
              <div key={c.clave} className="grid grid-cols-1 gap-x-6 gap-y-0.5 px-4 py-2.5 odd:bg-white even:bg-slate-50/50 sm:grid-cols-[minmax(11rem,14rem)_1fr]">
                <dt className="text-slate-500">{c.etiqueta}</dt>
                <dd className="text-slate-900"><Valor c={c} v={fila[c.clave]} empresas={empresas} listas={listas} /></dd>
              </div>
            ))}
            {sec === 'Sustento y observaciones' && (
              <div className="grid grid-cols-1 gap-x-6 gap-y-0.5 px-4 py-2.5 sm:grid-cols-[minmax(11rem,14rem)_1fr]">
                <dt className="text-slate-500">Archivo de sustento</dt>
                <dd className="text-slate-900">
                  {fila.tiene_archivo ? (
                    <button type="button" className="inline-flex items-center gap-1.5 text-corp hover:underline"
                      onClick={() => descargar(`/${recurso}/${fila.id}/sustento`, fila.sustento_nombre || 'sustento').catch((e: Error) => setErrArchivo(e.message))}>
                      <FileText className="size-4" />{fila.sustento_nombre || 'Descargar archivo'}
                    </button>
                  ) : <span className="text-slate-400">Sin archivo adjunto</span>}
                  {errArchivo && <span className="ml-2 text-xs text-red-600">{errArchivo}</span>}
                </dd>
              </div>
            )}
          </dl>
        </Seccion>
      ))}
      <Seccion titulo="Trazabilidad">
        <dl className="divide-y divide-slate-100 overflow-hidden rounded-lg border border-slate-200 text-sm">
          <div className="grid grid-cols-1 gap-x-6 px-4 py-2.5 sm:grid-cols-[minmax(11rem,14rem)_1fr]"><dt className="text-slate-500">Registrado por</dt><dd>{quien(fila.creador, fila.created_at) ?? <span className="text-slate-400">Carga inicial o usuario dado de baja</span>}</dd></div>
          {def.valida && <div className="grid grid-cols-1 gap-x-6 px-4 py-2.5 sm:grid-cols-[minmax(11rem,14rem)_1fr]"><dt className="text-slate-500">Validado por</dt><dd>{quien(fila.validador, fila.updated_at) ?? <span className="text-slate-400">Pendiente de validación</span>}</dd></div>}
        </dl>
      </Seccion>
      <Seccion titulo="Historial de modificaciones">
        <div className="mb-2 flex items-center gap-1.5 text-xs text-slate-500"><History size={13} />Más reciente primero</div>
        <Historial recurso={recurso} id={fila.id} def={def} version={version} />
      </Seccion>
    </Modal>
  )
}

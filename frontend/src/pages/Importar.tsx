import { useCallback, useEffect, useRef, useState, type DragEvent } from 'react'
import { AlertCircle, Check, Download, FileSpreadsheet, RefreshCw, Upload } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { Aviso, Boton, EncabezadoPagina, Pestanas } from '@/components/ui'
import { Modal } from '@/components/Modal'
import { Insignia, Tarjeta } from '@/components/rentabilidad'
import { api, descargar, type Lote, type ResultadoCarga } from '@/lib/api'
import { descargarCsv } from '@/lib/rentabilidad'
import { cn } from '@/lib/utils'

const MAX_MB = 10
type Pendiente = { archivo: File; resultado: ResultadoCarga }
type Seccion = 'conexiones' | 'excel' | 'errores'

/** Plataformas del diseño. Todavía no hay integración activa: requiere autorización de Gerencia. */
const CONEXIONES = [
  { nombre: 'CRM LIVEX', trae: 'Ventas y cobros' },
  { nombre: 'Zazu', trae: 'Contra entrega y motorizados' },
  { nombre: 'ERP Zurzam', trae: 'Liquidaciones' },
]
const tiposDe = (l: Lote) => Object.keys(l.resumen).join(', ')
const registros = (l: Lote) => Object.values(l.resumen).reduce((a, b) => a + b, 0)
const fecha = (iso: string) => new Date(iso).toLocaleString('es-PE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false }).replace(',', ' ·')

/** Los tres pasos de la carga: subir, revisar y confirmar. */
function Pasos({ actual }: { actual: 1 | 2 | 3 }) {
  const paso = (n: number, texto: string) => {
    const hecho = n < actual
    const activo = n === actual
    return (
      <li className="flex items-center gap-2" aria-current={activo ? 'step' : undefined}>
        <span className={cn('grid size-6 place-items-center rounded-full text-xs leading-4 font-semibold', hecho || activo ? 'bg-azul-600 text-white' : 'bg-slate-100 text-slate-400')}>
          {hecho ? <Check className="size-3" strokeWidth={3} aria-hidden /> : n}
        </span>
        <span className={cn('text-sm leading-5', hecho || activo ? 'font-semibold text-marino-950' : 'text-slate-400')}>{texto}</span>
      </li>
    )
  }
  const raya = (hecha: boolean) => <li aria-hidden className={cn('h-0.5 w-10 rounded-full sm:w-[60px]', hecha ? 'bg-azul-600' : 'bg-slate-100')} />
  return (
    <ol className="flex flex-wrap items-center gap-x-3 gap-y-2" aria-label="Pasos de la carga">
      {paso(1, 'Subir archivo')}{raya(actual > 1)}{paso(2, 'Revisar')}{raya(actual > 2)}{paso(3, 'Confirmar')}
    </ol>
  )
}

function Dato({ etiqueta, valor, tono }: { etiqueta: string; valor: string | number; tono?: 'exito' | 'error' }) {
  return (
    <div className={cn('flex min-w-0 flex-col gap-1 rounded-[14px] border px-3.5 py-3', tono === 'exito' ? 'border-emerald-100 bg-emerald-50/60' : tono === 'error' ? 'border-red-100 bg-red-50/60' : 'border-slate-100 bg-slate-50')}>
      <span className="text-xs leading-4 text-slate-600">{etiqueta}</span>
      <span className={cn('truncate text-[22px] leading-7 font-semibold tabular-nums', tono === 'exito' ? 'text-exito' : tono === 'error' ? 'text-error' : 'text-marino-950')}>{valor}</span>
    </div>
  )
}

export default function Importar() {
  const { user } = useAuth()
  const entrada = useRef<HTMLInputElement>(null)
  const [archivo, setArchivo] = useState<File | null>(null)
  const [revision, setRevision] = useState<ResultadoCarga | null>(null)
  const [exito, setExito] = useState('')
  const [error, setError] = useState('')
  const [errorModal, setErrorModal] = useState('')
  const [ocupado, setOcupado] = useState(false)
  const [encima, setEncima] = useState(false)
  const [lotes, setLotes] = useState<Lote[] | null>(null)
  const [pendientes, setPendientes] = useState<Pendiente[]>([])
  const [seccion, setSeccion] = useState<Seccion>('conexiones')
  const refs = { conexiones: useRef<HTMLElement>(null), excel: useRef<HTMLDivElement>(null), errores: useRef<HTMLElement>(null) }

  const cargarLotes = useCallback(() => { api<Lote[]>('/importaciones').then(setLotes).catch(() => setLotes([])) }, [])
  useEffect(() => { cargarLotes() }, [cargarLotes])

  async function enviar(f: File, simular: boolean) {
    setErrorModal(''); setOcupado(true)
    const fd = new FormData()
    fd.append('archivo', f)
    fd.append('simular', simular ? '1' : '0')
    try {
      const r = await api<ResultadoCarga>('/importaciones', { method: 'POST', body: fd })
      if (simular) {
        setRevision(r)
        setPendientes((p) => [...p.filter((x) => x.archivo.name !== f.name), ...(r.ok ? [] : [{ archivo: f, resultado: r }])])
      }
      else { setPendientes((p) => p.filter((x) => x.archivo.name !== f.name)); setExito(`Carga completada: ${r.total_creadas} registro(s) guardados desde ${f.name}.`); cerrar(); cargarLotes() }
    } catch (e) {
      setErrorModal(e instanceof Error ? e.message : 'No se pudo procesar el archivo')
    } finally { setOcupado(false) }
  }

  function elegir(f: File | undefined | null) {
    if (!f) return
    setExito(''); setError('')
    if (!f.name.toLowerCase().endsWith('.xlsx')) { setError('El archivo debe ser Excel (.xlsx).'); return }
    if (f.size > MAX_MB * 1024 * 1024) { setError(`El archivo pesa más de ${MAX_MB} MB.`); return }
    setArchivo(f); setRevision(null)
    void enviar(f, true)
  }

  async function bajarPlantilla() {
    setError('')
    try { await descargar('/importaciones/plantilla-empresas', 'plantilla_empresas.xlsx') } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo descargar la plantilla') }
  }

  function cerrar() { setArchivo(null); setRevision(null); setErrorModal(''); if (entrada.current) entrada.current.value = '' }

  function soltar(e: DragEvent) { e.preventDefault(); setEncima(false); elegir(e.dataTransfer.files[0]) }

  async function revertir(l: Lote) {
    if (!confirm(`¿Revertir la carga «${l.archivo}»? Se eliminarán los registros que creó.`)) return
    setError(''); setExito('')
    try { await api(`/importaciones/${l.id}/revertir`, { method: 'POST' }); cargarLotes() } catch (e) { setError(e instanceof Error ? e.message : 'No se pudo revertir') }
  }

  const errores = revision ? revision.hojas.flatMap((h) => h.errores.map((e) => ({ hoja: h.hoja, fila: e.fila, mensaje: e.mensajes.join(' ') }))) : []
  const hojasCargadas = revision?.hojas.filter((h) => !h.omitida) ?? []
  const hojasCorrectas = hojasCargadas.filter((h) => h.total_errores === 0).length

  function descargarErrores() {
    if (!revision || !archivo) return
    descargarCsv(`errores_${archivo.name.replace(/\.xlsx$/i, '')}`, [['Hoja', 'Fila', 'Error'], ...errores.map((e) => [e.hoja, e.fila, e.mensaje])])
  }

  function ir(sec: Seccion) {
    setSeccion(sec)
    refs[sec].current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
  const nPendientes = pendientes.reduce((t, p) => t + p.resultado.total_errores, 0)
  const sinIntegracion = 'La integración todavía no está activa: requiere autorización de Gerencia.'

  return (
    <div className="flex flex-col gap-6">
      <EncabezadoPagina eyebrow="Administración · Importación" titulo="Importación y conexiones" subtitulo="Lo que se jala de las plataformas y lo que se sube en Excel.">
        <Boton variante="borde" disabled title={sinIntegracion} className="inline-flex items-center gap-2"><RefreshCw className="size-4" aria-hidden /> Sincronizar todo</Boton>
        <Boton onClick={() => entrada.current?.click()} disabled={ocupado} className="inline-flex items-center gap-2"><Upload className="size-4" aria-hidden /> Subir Excel</Boton>
      </EncabezadoPagina>
      <input ref={entrada} type="file" accept=".xlsx" aria-label="Archivo Excel" className="sr-only" onChange={(e) => elegir(e.target.files?.[0])} />

      <div className="flex flex-wrap items-center gap-3">
        <Pestanas<Seccion> etiqueta="Secciones" valor={seccion} onChange={ir} opciones={[['conexiones', 'Conexiones'], ['excel', 'Archivos Excel'], ['errores', nPendientes ? `Errores · ${nPendientes}` : 'Errores']]} />
        <span className="ml-auto text-xs leading-4 text-slate-400">Las plataformas aún no se sincronizan solas.</span>
      </div>

      {exito && <Aviso tipo="ok">{exito}</Aviso>}
      {error && <Aviso>{error}</Aviso>}

      <section ref={refs.conexiones} aria-label="Conexiones" className="grid scroll-mt-20 gap-4 md:grid-cols-3">
        {CONEXIONES.map((c) => (
          <article key={c.nombre} className="flex flex-col gap-4 rounded-[20px] border border-slate-100 bg-white p-5">
            <div className="flex items-center gap-3">
              <span className="grid size-10 shrink-0 place-items-center rounded-[12px] bg-slate-100 text-slate-400"><RefreshCw className="size-5" aria-hidden /></span>
              <h2 className="mr-auto min-w-0 truncate text-base leading-6">{c.nombre}</h2>
              <Insignia tono="neutro" punto>Sin conectar</Insignia>
            </div>
            <dl className="flex flex-col gap-3 text-[13px] leading-5">
              <div className="flex justify-between gap-3"><dt className="text-slate-400">Última sincronización</dt><dd className="font-semibold text-marino-950">—</dd></div>
              <div className="flex justify-between gap-3"><dt className="text-slate-400">Registros del mes</dt><dd className="font-semibold text-marino-950">—</dd></div>
              <div className="flex justify-between gap-3"><dt className="text-slate-400">Qué trae</dt><dd className="text-right font-semibold text-marino-950">{c.trae}</dd></div>
            </dl>
            <p className="rounded-[12px] bg-slate-50 px-3.5 py-3 text-xs leading-4 text-slate-600">{sinIntegracion}</p>
            <div className="mt-auto flex flex-wrap gap-2">
              <Boton variante="borde" disabled title={sinIntegracion} className="inline-flex items-center gap-2"><RefreshCw className="size-4" aria-hidden /> Sincronizar</Boton>
              <Boton variante="borde" disabled title={sinIntegracion}>Ver detalle</Boton>
            </div>
          </article>
        ))}
      </section>

      <div ref={refs.excel} className="grid scroll-mt-20 items-start gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
        <Tarjeta titulo="Subir Excel" subtitulo="Usa las plantillas para evitar errores">
          <button
            type="button"
            onClick={() => entrada.current?.click()}
            onDragOver={(e) => { e.preventDefault(); setEncima(true) }}
            onDragLeave={() => setEncima(false)}
            onDrop={soltar}
            className={cn('flex flex-col items-center gap-2 rounded-[16px] border-2 border-dashed px-5 py-8 text-center transition', encima ? 'border-azul-600 bg-azul-50' : 'border-azul-600/40 bg-azul-50/60 hover:border-azul-600 hover:bg-azul-50')}
          >
            <span className="grid size-[46px] place-items-center rounded-full bg-white text-azul-600"><Upload className="size-[22px]" aria-hidden /></span>
            <span className="text-base leading-6 font-semibold text-marino-950">Arrastra tu archivo aquí</span>
            <span className="text-xs leading-4 text-slate-400">o haz clic para elegirlo · .xlsx hasta {MAX_MB} MB</span>
          </button>
          <div className="flex flex-col gap-3 text-[13px] leading-5 text-slate-600">
            <span className="text-xs leading-4 font-semibold tracking-[0.04em] text-slate-400 uppercase">Plantillas</span>
            <button type="button" onClick={() => void bajarPlantilla()} className="flex items-center gap-2 rounded-[10px] px-1 py-1 text-left text-marino-950 transition hover:bg-slate-50">
              <FileSpreadsheet className="size-4 shrink-0 text-azul-600" aria-hidden />
              <span className="min-w-0 flex-1">Alta de empresas</span>
              <Download className="size-4 shrink-0 text-azul-600" aria-hidden />
            </button>
            <p className="text-xs leading-4 text-slate-400">Una empresa por fila desde la fila 8; el RUC no se puede repetir. Para cargar otros registros (cobros, deudas, personal…) use «Zurzam Matriz Maestra 2027».</p>
            {user?.role !== 'gerencia' && <p>Solo se cargan las hojas de su área; las demás se omiten.</p>}
          </div>
        </Tarjeta>

        <Tarjeta titulo="Archivos cargados" subtitulo="Últimas 30 cargas">
          {lotes === null ? (
            <p className="py-6 text-center text-sm text-slate-400" role="status">Cargando…</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-[13px] leading-5">
                <thead>
                  <tr className="text-left text-[11px] leading-4 font-semibold tracking-[0.04em] text-slate-400 uppercase">
                    <th className="rounded-l-[10px] bg-slate-50 px-4 py-2.5">Archivo</th><th className="bg-slate-50 px-4 py-2.5">Cargado por</th><th className="bg-slate-50 px-4 py-2.5">Fecha</th>
                    <th className="bg-slate-50 px-4 py-2.5 text-right">Filas</th><th className="bg-slate-50 px-4 py-2.5 text-right">Error</th><th className="bg-slate-50 px-4 py-2.5">Estado</th><th className="rounded-r-[10px] bg-slate-50 px-4 py-2.5"><span className="sr-only">Acciones</span></th>
                  </tr>
                </thead>
                <tbody>
                  {lotes.map((l) => (
                    <tr key={l.id} className="border-b border-slate-100 align-middle">
                      <td className="px-4 py-3"><span className="block font-semibold break-all text-marino-950">{l.archivo}</span><span className="block text-[11px] leading-4 text-slate-400">{tiposDe(l)}</span></td>
                      <td className="px-4 py-3 text-slate-800">{l.user?.name ?? '—'}</td>
                      <td className="px-4 py-3 whitespace-nowrap text-slate-800">{fecha(l.created_at)}</td>
                      <td className="px-4 py-3 text-right tabular-nums">{registros(l).toLocaleString('es-PE')}</td>
                      <td className="px-4 py-3 text-right tabular-nums text-slate-400">0</td>
                      <td className="px-4 py-3">{l.revertida_at ? <Insignia tono="neutro" punto>Revertida</Insignia> : <Insignia tono="exito" punto>Cargado</Insignia>}</td>
                      <td className="px-4 py-3 text-right">{!l.revertida_at && <Boton variante="peligro" className="px-3 py-1.5 text-[13px]" onClick={() => void revertir(l)}>Revertir</Boton>}</td>
                    </tr>
                  ))}
                  {lotes.length === 0 && <tr><td colSpan={7} className="px-4 py-10 text-center text-slate-400">Sin cargas todavía</td></tr>}
                </tbody>
              </table>
            </div>
          )}
        </Tarjeta>
      </div>

      <section ref={refs.errores} className="scroll-mt-20">
        <Tarjeta titulo="Errores por revisar" subtitulo="Un dato con error no entra en los cálculos hasta corregirlo" derecha={nPendientes > 0 ? <Insignia tono="error" punto>{nPendientes} pendientes</Insignia> : undefined}>
          {pendientes.length === 0 ? (
            <p className="py-6 text-center text-sm text-slate-400">Sin errores pendientes. Aquí aparecen los de los archivos que revises.</p>
          ) : (
            <ul className="flex flex-col">
              {pendientes.map((p) => {
                const primero = p.resultado.hojas.flatMap((h) => h.errores.map((e) => ({ hoja: h.hoja, ...e })))[0]
                return (
                  <li key={p.archivo.name} className="flex items-center gap-4 border-b border-slate-100 py-4 last:border-0">
                    <span className="grid size-[34px] shrink-0 place-items-center rounded-[10px] bg-error/10 text-error"><AlertCircle className="size-[18px]" aria-hidden /></span>
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-[13px] leading-5 font-semibold text-marino-950">{p.archivo.name} · {p.resultado.total_errores} {p.resultado.total_errores === 1 ? 'fila' : 'filas'}</p>
                      {primero && <p className="text-[13px] leading-5 text-slate-600">{primero.hoja}, fila {primero.fila}: {primero.mensajes.join(' ')}</p>}
                    </div>
                    <Boton variante="borde" onClick={() => { setArchivo(p.archivo); setRevision(p.resultado) }}>Ver</Boton>
                  </li>
                )
              })}
            </ul>
          )}
        </Tarjeta>
      </section>

      {archivo && (
        <Modal
          titulo={`Revisar ${archivo.name}`}
          subtitulo="Revisa lo que se va a cargar. Nada entra al sistema hasta que confirmes."
          onClose={cerrar}
          cerrarConEsc={!ocupado}
          ancho="max-w-4xl"
          pie={<>
            <span className="mr-auto hidden text-xs leading-4 text-slate-400 md:block">Cargado por {user?.name ?? '—'} · {new Date().toLocaleDateString('es-PE')}</span>
            {errores.length > 0 && <Boton variante="borde" onClick={descargarErrores} className="inline-flex items-center gap-2"><Download className="size-4" aria-hidden /> Descargar errores</Boton>}
            <Boton variante="borde" onClick={cerrar} disabled={ocupado}>Cancelar</Boton>
            <Boton disabled={ocupado || !revision?.ok || revision.total_creadas === 0} onClick={() => void enviar(archivo, false)} className="inline-flex items-center gap-2">
              <Check className="size-4" aria-hidden /> {ocupado && revision ? 'Cargando…' : revision?.ok && revision.total_creadas > 0 ? `Cargar ${revision.total_creadas.toLocaleString('es-PE')} registros` : 'Cargar'}
            </Boton>
          </>}
        >
          <div className="flex flex-col gap-5">
            <Pasos actual={2} />
            {errorModal && <Aviso>{errorModal}</Aviso>}
            {!revision && !errorModal && <p className="py-10 text-center text-sm text-slate-400" role="status">Revisando el archivo…</p>}
            {revision && (
              <>
                <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                  <Dato etiqueta="Hojas con datos" valor={hojasCargadas.length} />
                  <Dato etiqueta="Hojas correctas" valor={hojasCorrectas} tono="exito" />
                  <Dato etiqueta="Filas con error" valor={revision.total_errores} tono={revision.total_errores ? 'error' : undefined} />
                  <Dato etiqueta="Registros a cargar" valor={revision.ok ? revision.total_creadas.toLocaleString('es-PE') : 0} />
                </div>

                <div className="overflow-x-auto rounded-[14px] border border-slate-100">
                  <table className="w-full text-[13px] leading-5">
                    <thead>
                      <tr className="bg-slate-50 text-left text-[11px] leading-4 font-semibold tracking-[0.04em] text-slate-400 uppercase">
                        <th className="px-3.5 py-2.5">Hoja</th><th className="px-3.5 py-2.5 text-right">Registros</th><th className="px-3.5 py-2.5">Resultado</th>
                      </tr>
                    </thead>
                    <tbody>
                      {revision.hojas.map((h) => (
                        <tr key={h.hoja} className={cn('border-t border-slate-100 align-top', h.total_errores > 0 && 'bg-red-50/50')}>
                          <td className="px-3.5 py-3 font-semibold text-marino-950">{h.hoja}</td>
                          <td className="px-3.5 py-3 text-right tabular-nums">{h.creadas.toLocaleString('es-PE')}</td>
                          <td className="px-3.5 py-3">
                            {h.omitida
                              ? <span className="text-slate-400">{h.omitida}</span>
                              : h.total_errores === 0
                                ? <Insignia tono="exito" punto>Correcta</Insignia>
                                : (
                                  <ul className="flex flex-col gap-1">
                                    {h.errores.map((e) => <li key={e.fila} className="flex items-start gap-1.5 text-xs leading-4 text-error"><AlertCircle className="mt-px size-3.5 shrink-0" aria-hidden /><span><b>Fila {e.fila}:</b> {e.mensajes.join(' ')}</span></li>)}
                                    {h.total_errores > h.errores.length && <li className="text-xs leading-4 text-error">… y {h.total_errores - h.errores.length} más.</li>}
                                  </ul>
                                )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {revision.ok
                  ? <Aviso tipo="ok">Revisión correcta: se cargarían {revision.total_creadas} registro(s). Todavía no se guardó nada.</Aviso>
                  : <Aviso>No se carga nada mientras haya errores: la carga es completa o no se hace. Descarga la lista de errores, corrige el Excel y vuelve a subirlo.</Aviso>}
              </>
            )}
          </div>
        </Modal>
      )}
    </div>
  )
}

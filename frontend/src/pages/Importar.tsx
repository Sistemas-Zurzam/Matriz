import { useCallback, useEffect, useRef, useState, type DragEvent } from 'react'
import { AlertCircle, Check, Download, FileSpreadsheet, RefreshCw, Upload } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { Aviso, Boton, EncabezadoPagina, EstadoVacio, Pestanas } from '@/components/ui'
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

/** Cifra grande con su explicación debajo: se lee de un vistazo cuánto entra y cuánto falta corregir. */
function Dato({ etiqueta, valor, tono }: { etiqueta: string; valor: string | number; tono?: 'exito' | 'error' }) {
  return (
    <div className="flex min-w-0 flex-col gap-1 rounded-[16px] border border-slate-100 bg-white px-3 py-3 sm:px-5 sm:py-4">
      <span className={cn('font-titulo text-[24px] leading-8 font-extrabold tabular-nums sm:text-[30px] sm:leading-9', tono === 'exito' ? 'text-exito' : tono === 'error' ? 'text-error' : 'text-marino-950')}>{valor}</span>
      <span className="text-sm leading-5 text-slate-600">{etiqueta}</span>
    </div>
  )
}

/** Cómo corregir cada error, según el mensaje que da el servidor (lang/es/validation.php e Importador). */
const COMO_CORREGIR: [RegExp, string][] = [
  [/es obligatori/i, 'Escriba este dato: no puede quedar vacío.'],
  [/debe ser un número/i, 'Escriba solo el número, sin «S/», comas de texto ni letras.'],
  [/no es una fecha válida/i, 'Use el formato DD/MM/AAAA, por ejemplo 15/12/2026.'],
  [/formato inválido \(use AAAA-MM\)/i, 'Escriba el mes como AAAA-MM, por ejemplo 2026-12.'],
  [/debe tener (\d+) dígitos/i, 'Revise que tenga todos los dígitos, sin espacios ni guiones.'],
  [/ya existe en el sistema|repetid|duplicad/i, 'Quite la fila repetida o revise si ya se cargó antes.'],
  [/no está registrada/i, 'Escriba la razón social o el RUC tal como figura en Empresas.'],
  [/valor no permitido|no válido/i, 'Use uno de los valores de la lista de la plantilla.'],
  [/no puede ser menor|no puede ser mayor|debe estar entre/i, 'Revise la cifra: está fuera del rango permitido.'],
  [/encabezados|formato de la plantilla/i, 'Use la plantilla sin mover ni borrar las filas de encabezado.'],
  [/supera el máximo/i, 'Divida el archivo en dos y súbalos por separado.'],
]
const comoCorregir = (m: string) => COMO_CORREGIR.find(([r]) => r.test(m))?.[1] ?? 'Corrija el dato en el Excel y vuelva a subirlo.'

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

  // Una línea por problema: una fila del Excel puede tener varios.
  const problemas = revision ? revision.hojas.flatMap((h) => h.errores.flatMap((e) => e.mensajes.map((m) => ({ hoja: h.hoja, fila: e.fila, mensaje: m })))) : []
  const sinMostrar = revision ? revision.hojas.reduce((t, h) => t + Math.max(0, h.total_errores - h.errores.length), 0) : 0
  const hojasCargadas = revision?.hojas.filter((h) => !h.omitida) ?? []

  function descargarErrores() {
    if (!revision || !archivo) return
    descargarCsv(`errores_${archivo.name.replace(/\.xlsx$/i, '')}`, [['Hoja', 'Fila', 'Qué pasa', 'Cómo corregirlo'], ...problemas.map((e) => [e.hoja, e.fila, e.mensaje, comoCorregir(e.mensaje)])])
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
            <dl className="flex flex-col gap-3 text-sm leading-5">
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
          <div className="flex flex-col gap-3 text-sm leading-5 text-slate-600">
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
            <div className="relative overflow-x-auto">
              <table className="w-full text-sm leading-5">
                <thead>
                  <tr className="text-left text-xs leading-4 font-semibold tracking-[0.04em] text-slate-400 uppercase">
                    <th className="rounded-l-[10px] bg-slate-50 px-4 py-2.5">Archivo</th><th className="bg-slate-50 px-4 py-2.5">Cargado por</th><th className="bg-slate-50 px-4 py-2.5">Fecha</th>
                    <th className="bg-slate-50 px-4 py-2.5 text-right">Filas</th><th className="bg-slate-50 px-4 py-2.5 text-right">Error</th><th className="bg-slate-50 px-4 py-2.5">Estado</th><th className="rounded-r-[10px] bg-slate-50 px-4 py-2.5"><span className="sr-only">Acciones</span></th>
                  </tr>
                </thead>
                <tbody>
                  {lotes.map((l) => (
                    <tr key={l.id} className="border-b border-slate-100 align-middle">
                      <td className="px-4 py-3"><span className="block font-semibold break-all text-marino-950">{l.archivo}</span><span className="block text-xs leading-4 text-slate-400">{tiposDe(l)}</span></td>
                      <td className="px-4 py-3 text-slate-800">{l.user?.name ?? '—'}</td>
                      <td className="px-4 py-3 whitespace-nowrap text-slate-800">{fecha(l.created_at)}</td>
                      <td className="px-4 py-3 text-right tabular-nums">{registros(l).toLocaleString('es-PE')}</td>
                      <td className="px-4 py-3 text-right tabular-nums text-slate-400">0</td>
                      <td className="px-4 py-3">{l.revertida_at ? <Insignia tono="neutro" punto>Revertida</Insignia> : <Insignia tono="exito" punto>Cargado</Insignia>}</td>
                      <td className="px-4 py-3 text-right">{!l.revertida_at && <Boton variante="peligro" className="px-3 py-1.5 text-sm" onClick={() => void revertir(l)}>Revertir</Boton>}</td>
                    </tr>
                  ))}
                  {lotes.length === 0 && <tr><td colSpan={7} className="p-0"><EstadoVacio icono={<FileSpreadsheet size={28} />} titulo="Aún no ha subido archivos" texto="Arrastre su Excel al recuadro «Subir Excel». Antes de guardar, el sistema le muestra qué filas están bien y cuáles corregir." /></td></tr>}
                </tbody>
              </table>
            </div>
          )}
        </Tarjeta>
      </div>

      <section ref={refs.errores} className="scroll-mt-20">
        <Tarjeta titulo="Errores por revisar" subtitulo="Un dato con error no entra en los cálculos hasta corregirlo" derecha={nPendientes > 0 ? <Insignia tono="error" punto>{nPendientes} pendientes</Insignia> : undefined}>
          {pendientes.length === 0 ? (
            <p className="py-6 text-center text-base text-slate-600">Sin errores pendientes. Aquí aparecen los de los archivos que revise.</p>
          ) : (
            <ul className="flex flex-col">
              {pendientes.map((p) => {
                const primero = p.resultado.hojas.flatMap((h) => h.errores.map((e) => ({ hoja: h.hoja, ...e })))[0]
                return (
                  <li key={p.archivo.name} className="flex items-center gap-4 border-b border-slate-100 py-4 last:border-0">
                    <span className="grid size-[34px] shrink-0 place-items-center rounded-[10px] bg-error/10 text-error"><AlertCircle className="size-[18px]" aria-hidden /></span>
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-sm leading-5 font-semibold text-marino-950">{p.archivo.name} · {p.resultado.total_errores} {p.resultado.total_errores === 1 ? 'fila' : 'filas'}</p>
                      {primero && <p className="text-sm leading-5 text-slate-600">{primero.hoja}, fila {primero.fila}: {primero.mensajes.join(' ')}</p>}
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
          subtitulo="Revise lo que se va a cargar. Nada entra al sistema hasta que confirme."
          onClose={cerrar}
          cerrarConEsc={!ocupado}
          ancho="max-w-4xl"
          pie={<>
            <span className="mr-auto hidden text-sm leading-5 text-slate-600 md:block">Al cancelar no queda nada pendiente ni guardado.</span>
            <Boton variante="borde" onClick={cerrar} disabled={ocupado}>Cancelar</Boton>
            {revision && !revision.ok ? (
              <Boton disabled={ocupado} onClick={() => entrada.current?.click()} className="inline-flex items-center gap-2"><Upload className="size-4" aria-hidden /> Subir el archivo corregido</Boton>
            ) : (
              <Boton disabled={ocupado || !revision?.ok || revision.total_creadas === 0} onClick={() => void enviar(archivo, false)} className="inline-flex items-center gap-2">
                <Check className="size-4" aria-hidden /> {ocupado && revision ? 'Cargando…' : revision?.ok && revision.total_creadas > 0 ? `Cargar ${revision.total_creadas.toLocaleString('es-PE')} registros` : 'Cargar'}
              </Boton>
            )}
          </>}
        >
          <div className="flex flex-col gap-5">
            <Pasos actual={revision?.ok ? 3 : 2} />
            {errorModal && <Aviso>{errorModal}</Aviso>}
            {!revision && !errorModal && <p className="py-10 text-center text-base text-slate-600" role="status">Revisando el archivo…</p>}
            {revision && (
              <>
                <div className="grid grid-cols-3 gap-2 sm:gap-3">
                  <Dato etiqueta={revision.ok ? 'registros listos para cargar' : 'filas correctas'} valor={revision.total_creadas.toLocaleString('es-PE')} tono="exito" />
                  <Dato etiqueta="filas con errores" valor={revision.total_errores.toLocaleString('es-PE')} tono={revision.total_errores ? 'error' : undefined} />
                  <Dato etiqueta={hojasCargadas.length === 1 ? 'hoja revisada' : 'hojas revisadas'} valor={hojasCargadas.length} />
                </div>

                {revision.ok ? (
                  <Aviso tipo="ok">Todo está bien: se cargarán {revision.total_creadas.toLocaleString('es-PE')} registro(s). Todavía no se guardó nada; confirme con «Cargar».</Aviso>
                ) : (
                  <section aria-labelledby="corregir" className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-start gap-3">
                      <div className="mr-auto">
                        <h3 id="corregir" className="text-lg leading-7">Corrija {revision.total_errores === 1 ? 'esta fila' : `estas ${revision.total_errores.toLocaleString('es-PE')} filas`} en su Excel</h3>
                        <p className="text-sm leading-5 text-slate-600">No se carga nada hasta que todas estén bien. Así se evitan datos a medias.</p>
                      </div>
                      <Boton variante="borde" onClick={descargarErrores} className="inline-flex items-center gap-2"><Download className="size-4" aria-hidden /> Descargar filas con error</Boton>
                    </div>
                    {/* En el celular, cada error es una ficha corta en vez de una tabla que se desliza. */}
                    <ul className="flex flex-col gap-2 md:hidden">
                      {problemas.map((e, k) => (
                        <li key={k} className="flex flex-col gap-1 rounded-[14px] border border-slate-100 p-3.5 text-sm leading-5">
                          <span className="font-semibold text-marino-950">{e.hoja}, fila {e.fila}</span>
                          <span className="inline-flex items-start gap-1.5 text-error"><AlertCircle className="mt-0.5 size-4 shrink-0" aria-hidden />{e.mensaje}</span>
                          <span className="text-slate-700">{comoCorregir(e.mensaje)}</span>
                        </li>
                      ))}
                      {sinMostrar > 0 && <li className="px-1 text-slate-600">… y {sinMostrar.toLocaleString('es-PE')} fila(s) más. Descargue la lista para verlas todas.</li>}
                    </ul>
                    <div className="overflow-x-auto rounded-[14px] border border-slate-100 max-md:hidden">
                      <table className="w-full text-sm leading-5">
                        <thead>
                          <tr className="bg-slate-50 text-left"><th className="px-3.5 py-2.5">Hoja</th><th className="px-3.5 py-2.5 text-right">Fila</th><th className="px-3.5 py-2.5">Qué pasa</th><th className="px-3.5 py-2.5">Cómo corregirlo</th></tr>
                        </thead>
                        <tbody>
                          {problemas.map((e, k) => (
                            <tr key={k} className="border-t border-slate-100 align-top">
                              <td className="px-3.5 py-3 text-slate-700">{e.hoja}</td>
                              <td className="px-3.5 py-3 text-right font-semibold tabular-nums text-marino-950">{e.fila}</td>
                              <td className="px-3.5 py-3 text-error"><span className="inline-flex items-start gap-1.5"><AlertCircle className="mt-0.5 size-4 shrink-0" aria-hidden />{e.mensaje}</span></td>
                              <td className="px-3.5 py-3 text-slate-700">{comoCorregir(e.mensaje)}</td>
                            </tr>
                          ))}
                          {sinMostrar > 0 && <tr className="border-t border-slate-100"><td colSpan={4} className="px-3.5 py-3 text-slate-600">… y {sinMostrar.toLocaleString('es-PE')} fila(s) más. Descargue la lista para verlas todas.</td></tr>}
                        </tbody>
                      </table>
                    </div>
                  </section>
                )}

                {revision.hojas.length > 1 && (
                  <details className="rounded-[14px] border border-slate-100 px-4 py-3">
                    <summary className="min-h-11 cursor-pointer content-center text-sm font-semibold text-marino-950">Ver el resultado de cada hoja ({revision.hojas.length})</summary>
                    <ul className="mt-2 flex flex-col divide-y divide-slate-100 text-sm leading-5">
                      {revision.hojas.map((h) => (
                        <li key={h.hoja} className="flex flex-wrap items-center gap-3 py-2.5">
                          <span className="mr-auto font-semibold text-marino-950">{h.hoja}</span>
                          {h.omitida ? <span className="text-slate-600">{h.omitida}</span>
                            : h.total_errores === 0 ? <Insignia tono="exito" punto>Correcta · {h.creadas.toLocaleString('es-PE')}</Insignia>
                              : <Insignia tono="error" punto>{h.total_errores} con error</Insignia>}
                        </li>
                      ))}
                    </ul>
                  </details>
                )}
              </>
            )}
          </div>
        </Modal>
      )}
    </div>
  )
}

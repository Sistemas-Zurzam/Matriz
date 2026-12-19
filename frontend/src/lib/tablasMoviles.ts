import { useEffect, type RefObject } from 'react'

/**
 * Tablas legibles en pantallas angostas. A cada celda se le pone `data-label` con el título de su columna y a la tabla un
 * `data-modo`: «tarjetas» (cada fila pasa a ser un bloque con «título: valor») o «matriz» (se desliza de lado con la primera
 * columna fija). Es matriz un cuadro ancho de cifras, como un estado financiero; todo lo demás, tarjetas. Una tabla puede fijar
 * su modo escribiendo `data-modo`. Los estilos viven en index.css y solo actúan por debajo de 768 px; en escritorio no cambia nada.
 */
const texto = (el: Element) => (el.textContent ?? '').replace(/\s+/g, ' ').trim()
/** Lo que no dice nada en una ficha: una celda vacía o con solo un guion. */
const sinDato = (t: string) => t === '' || t === '—' || t === '-'
const CIFRA = /^[\s\d.,\-−+()%/]*(S\/|\$|USD|PEN)?[\s\d.,\-−+()%/]*$|^—$/

/** Cuadro ancho y casi todo cifras (sin contar la primera columna): conviene verlo como cuadro y no como fichas. */
function esMatriz(columnas: number, filas: Element[]) {
  if (columnas < 7) return false
  const celdas = filas.flatMap((f) => [...f.children].slice(1).map(texto)).filter(Boolean)
  return celdas.length > 0 && celdas.filter((c) => CIFRA.test(c)).length / celdas.length >= 0.7
}

function fijar(el: HTMLElement, modo: string) {
  if (el.dataset.modo && el.dataset.auto !== '1') return // lo fijó quien escribió la pantalla
  el.dataset.modo = modo
  el.dataset.auto = '1'
}

function marcar(celda: Element, etiqueta: string, i: number) {
  const el = celda as HTMLElement
  el.dataset.label = etiqueta
  if (i > 0 && etiqueta && sinDato(texto(el)) && !el.querySelector('img,svg,button,a,input,select')) el.dataset.vacio = '1'
  else delete el.dataset.vacio
}

function etiquetarTabla(t: HTMLTableElement) {
  const cab = [...t.querySelectorAll(':scope > thead > tr')].pop()
  if (!cab) return
  const ths = [...cab.children]
  if (ths.some((th) => Number((th as HTMLTableCellElement).colSpan) > 1)) return
  const filas = [...t.querySelectorAll(':scope > tbody > tr, :scope > tfoot > tr')].filter((tr) => tr.children.length === ths.length)
  fijar(t, esMatriz(ths.length, filas) ? 'matriz' : 'tarjetas')
  const etiquetas = ths.map(texto)
  filas.forEach((tr) => [...tr.children].forEach((td, i) => marcar(td, etiquetas[i], i)))
}

function etiquetarRejilla(t: HTMLElement) {
  const filas = [...t.querySelectorAll(':scope [role=row]')]
  const cab = filas.find((f) => f.querySelector(':scope > [role=columnheader]'))
  if (!cab) return
  const etiquetas = [...cab.children].map(texto)
  const datos = filas.filter((f) => f !== cab && f.children.length === etiquetas.length)
  fijar(t, esMatriz(etiquetas.length, datos) ? 'matriz' : 'tarjetas')
  datos.forEach((f) => [...f.children].forEach((c, i) => marcar(c, etiquetas[i], i)))
}

export function etiquetarTablas(raiz: ParentNode) {
  raiz.querySelectorAll<HTMLTableElement>('table').forEach(etiquetarTabla)
  raiz.querySelectorAll<HTMLElement>('[role=table]').forEach(etiquetarRejilla)
}

/** Etiqueta las tablas de un contenedor ahora y cada vez que cambie su contenido. */
export function useTablasMoviles(ref: RefObject<HTMLElement | null>) {
  useEffect(() => {
    const raiz = ref.current
    if (!raiz) return
    let pendiente = 0
    const pasar = () => { cancelAnimationFrame(pendiente); pendiente = requestAnimationFrame(() => etiquetarTablas(raiz)) }
    pasar()
    const obs = new MutationObserver(pasar)
    obs.observe(raiz, { childList: true, subtree: true })
    return () => { obs.disconnect(); cancelAnimationFrame(pendiente) }
  }, [ref])
}

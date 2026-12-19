import { FileSpreadsheet, Printer } from 'lucide-react'
import { useAuth } from '@/auth/AuthContext'
import { Boton } from '@/components/ui'
import { descargar } from '@/lib/api'

/** Excel y PDF (impresión) de un estado financiero. El Excel se baja ya armado desde el servidor, con los mismos filtros de la pantalla. */
export function BotonesExportar({ excel, archivo, onError, pdf = true }: { excel: string; archivo: string; onError: (m: string) => void; pdf?: boolean }) {
  return (
    <>
      <Boton variante="borde" className="no-print" onClick={() => descargar(excel, archivo).catch((e: Error) => onError(e.message))}><FileSpreadsheet className="mr-1 inline size-4" aria-hidden />Excel</Boton>
      {pdf && <Boton variante="borde" className="no-print" onClick={() => window.print()}><Printer className="mr-1 inline size-4" aria-hidden />PDF</Boton>}
    </>
  )
}

/** Encabezado que solo sale al imprimir: identifica el reporte, qué abarca y quién lo generó. */
export function EncabezadoImpresion({ titulo, detalle }: { titulo: string; detalle: string }) {
  const { user } = useAuth()
  return (
    <div className="mb-4 hidden border-b-2 border-slate-800 pb-2 print:block">
      <div className="text-xs font-semibold tracking-widest text-slate-600 uppercase">Grupo Zurzam · Información de uso interno</div>
      <div className="text-xl font-semibold">{titulo}</div>
      <div className="text-sm text-slate-700">{detalle}</div>
      <div className="text-xs text-slate-500">Generado el {new Date().toLocaleString('es-PE', { dateStyle: 'short', timeStyle: 'short' })}{user ? ` por ${user.name}` : ''}. Importes en soles.</div>
    </div>
  )
}

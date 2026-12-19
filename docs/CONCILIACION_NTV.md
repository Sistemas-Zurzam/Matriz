# Conciliación de ventas (NTV)

Pantalla: Tesorería → «Conciliación de ventas (NTV)» (`/tesoreria/ntv`). Permiso: módulo `ntv-lineas` (Tesorería: ver, registrar, exportar).

## Reportes de origen (Excel/CSV, columnas reconocidas por nombre)
| Reporte | Columnas que usa |
|---|---|
| Comercial (`ntv`) | NTV, empresa vendedora (razón social o RUC), fecha venta, total, costo de productos, separación (+ fecha, medio, cuenta, n.º de operación), estado Vigente/Anulada; el resto queda como dato adicional |
| Logístico (`entregas`) | NTV, estado logístico, fecha, cobrado, medio, cuenta, op, costo de distribución, devoluciones, compensaciones |
| Pasarela (`pasarela`) | NTV, medio, fecha, op, bruto, comisión, neto, fecha de abono, cuenta destino, documento de abono |
| Comprobantes (`comprob`) | tipo (Boleta/Factura/Nota de crédito), serie-número, NTV, total |

Carga todo-o-nada; una línea idéntica a otra ya cargada se omite. La NTV es única en todo el grupo.

## Cruce y estados
Por NTV: **Conciliada** (sin diferencias), **Con diferencias**, **Anulada**. Nunca se marca conciliada con diferencias.
Lo que no se cargó no se asume: sin banco no se evalúan las reglas que lo necesitan; sin reporte logístico/comprobantes tampoco SRZ/CPB/CPI/NC.

## 17 alertas (código · área)
SC cobro sin cuenta receptora · Tesorería — NI separación no hallada en banco · Comercial — IB ingreso bancario sin NTV · Comercial — DUP operación en más de una NTV · Comercial — EFE efectivo sin depósito · Logística — CXC entregado sin cobro del saldo · Logística — IMP importe cobrado ≠ NTV · Logística — EST estado inconsistente · Comercial — SRZ venta sin reporte logístico · Logística — DEV retornado/anulado con dinero sin devolver · Tesorería — CPB entregado sin comprobante · Contador junior — CPI comprobante por otro importe · Contador junior — NC retornado sin nota de crédito · Contador junior — PAS pasarela sin abono en banco · Tesorería — LOG costo logístico no registrado · Logística — CMP extravío sin compensación · Logística — FON fondos cobrados en cuenta de otra empresa · Tesorería.

«Conciliar y abrir alertas» crea las alertas (sin duplicar) y deja «Con evidencia» las que el cruce ya no detecta; Gerencia las valida (ver FLUJO_ESTADOS_Y_ALERTAS.md).

## Supuestos a confirmar con las áreas
Formato real de los 4 reportes (hoy se reconoce por alias de columna), tolerancia de S/ 0.05, regla de EFE (efectivo sin n.º de depósito hallado en banco), ventana de abonos de pasarela (−3/+7 días), asignación automática de responsables por área.

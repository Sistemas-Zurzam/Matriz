# Roadmap — Módulo Tesorería (versión con las 9 pestañas del prototipo)

Responsable de negocio: Sharon (Tesorería). Referencia: prototipo HTML «Zurzam Gestión y Control Corporativo», sección Tesorería.
Regla que rige todo el módulo: **no se asume cero**. Un dato incompleto no se suma, se cuenta aparte y se avisa («5 cuentas sin saldo registrado»).

## 1. Las 9 pestañas del prototipo frente a lo que ya existe

| # | Pestaña del prototipo | Qué muestra | Estado hoy |
|---|---|---|---|
| 1 | **Resumen y flujo proyectado** | 8 tarjetas (liquidez, deuda, costo financiero, por cobrar, por pagar, capital de trabajo, cobertura 30 días, ejecución del presupuesto); alertas (posible pago duplicado, diferencias por conciliar); proyección 30/60/90 con semáforo; detalle de movimientos proyectados; gráficos de egresos por categoría y saldo de caja mensual | 🟡 Solo liquidez, deuda y por cobrar vencido, en Inicio |
| 2 | **Cierre de caja diario** | Fecha de cierre y su estado; saldo total en soles; saldo en dólares aparte (sin convertir); variación contra el día anterior; cuentas sin saldo registrado; tabla por cuenta con una columna por tipo de saldo (banco soles, dólares, efectivo, Ligo, página web), variación del día y validación; gráfico del saldo por día | ❌ No existe (Bancos guarda cortes, pero no por día ni por tipo de saldo) |
| 3 | **Flujo de caja diario** | Por cuenta bancaria y mes: saldo inicial, ingresos, egresos, flujo neto, saldo final; control de cuadre con el extracto; narrativa «¿Cómo estuvo el periodo?»; ingresos y egresos por categoría; flujo neto y saldo por día; tabla diaria; detalle de cada movimiento (328 operaciones) con categoría, beneficiario, sustento y validación | ❌ No existe (requiere cargar los movimientos del banco) |
| 4 | **Pagos observados** | Egresos con categoría genérica o sin proveedor; prioridad alta/media/baja por monto (umbrales configurables: alta desde S/ 10,000, media desde S/ 3,000); beneficiario, sustento pendiente/sustentado, observación de qué falta | ❌ No existe |
| 5 | **Bancos y caja** | Por cuenta: moneda, tipo de cambio, saldo extracto, saldo libros, fondos restringidos, disponible, diferencia por conciliar, sustento, validación | ✅ Existe |
| 6 | **Préstamos** | Tipo de deuda (bancario, tarjeta/línea, leasing, de vinculada, de socio), TCEA, interés mensual, próximo vencimiento, cuotas pendientes, garantía, estado | ✅ Existe (el «tipo» hoy es texto libre) |
| 7 | **Por cobrar y pagar** | Contraparte, vinculada, documento, emisión, vencimiento, saldo, estado de pago, días de atraso | ✅ Existe |
| 8 | **Ingresos y egresos** | Periodo, tipo de corte, entrada/salida, categoría, importe, sustento, validación | ✅ Existe |
| 9 | **Transferencias internas** | Origen y destino, tipo, concepto, importe, saldo pendiente; nota: no cuentan como ventas ni gastos operativos | ✅ Existe |

Lo que ya tienen todas las pantallas existentes: alta y edición, carga por Excel (todo o nada), validación por otra persona, archivo de sustento, bitácora, permisos por perfil y por empresa, exportar a Excel/PDF.

## 2. Datos nuevos que el prototipo necesita

1. **Cuentas** (nueva tabla): empresa, nombre, entidad (BCP, BBVA, Interbank, Caja, Ligo, Web), últimos 4 dígitos, moneda y **tipo de saldo** (banco, efectivo, pasarela, página web). Hoy cada fila de Bancos repite estos datos.
2. **Saldos diarios por cuenta** (nueva tabla): cuenta, fecha, saldo, estado (Registrado / Validado). Alimenta el cierre de caja diario, el gráfico de saldo por día y la liquidez del resumen.
3. **Movimientos bancarios** (nueva tabla): cuenta, fecha de operación, n.º de documento, código, concepto según el banco, importe (+ ingreso / − egreso), categoría, beneficiario, sustento y validación.
4. **Categorías de movimiento** y **reglas de clasificación** por concepto del banco (ej.: «ABONO PLIN / QR» → «Cobranzas PLIN / QR»), editables, para no clasificar a mano 300 filas por mes.
5. **Contrapartes** (clientes y proveedores) como tabla propia, igual que Personas, para no repetir nombres ni RUC. Los beneficiarios de los movimientos salen de aquí.
6. **Observación del pago** en los movimientos: estado (pendiente / sustentado), responsable y fecha.
7. Configuración: umbrales de prioridad de pagos observados, días del horizonte de proyección.
8. Limpieza ya identificada: tipo de deuda como lista, origen/destino de transferencias solo por empresa.

## 3. Fases

### T1 — Cuentas y cierre de caja diario (base de todo lo demás)
- [x] Tabla de **cuentas** y de **saldos diarios**; registro manual (pantalla «Cuentas» y carga por lote del día). *Carga por Excel: pendiente hasta tener la plantilla real de Sharon.*
- [x] Pantalla **Cierre de caja diario**: selector de fecha, estado del cierre, tarjetas (total en soles, dólares aparte sin convertir, variación contra el día anterior, cuentas sin saldo), tabla por cuenta con una columna por tipo de saldo, validación del cierre por otra persona.
- [x] Gráfico de saldo total por día.
- [x] Migrar los cortes actuales de Bancos a cuentas + saldos sin perder datos (la tabla Bancos se conserva; solo se copia el saldo del extracto, nunca se asume cero).

### T2 — Resumen de Tesorería
- [x] Las 8 tarjetas del prototipo (la de presupuesto queda en blanco), con filtro por empresa y periodo en los gráficos; la vista de todo el grupo **excluye las cuentas entre vinculadas**.
- [x] Alertas (el «posible duplicado» se detecta por proveedor, importe y vencimiento, porque el documento ya es único por empresa): posible pago duplicado (misma contraparte, documento y monto), diferencias por conciliar, cuentas vencidas, deudas atrasadas, datos incompletos.
- [x] **Flujo proyectado a 30, 60 y 90 días** con semáforo (Cubierto / Ajustado / Descubierto), supuestos visibles (cobros y pagos en su fecha de vencimiento, cuotas, tributos y obligaciones laborales confirmadas, sin ventas futuras) y detalle de movimientos; siempre marcado como **Proyección**.
- [x] Gráficos: egresos por categoría y saldo de caja mensual (entradas menos salidas, sin transferencias internas).
- [ ] Ejecución del presupuesto (tarjeta lista): queda en blanco hasta cargar el presupuesto 2027.

### T3 — Movimientos bancarios y flujo de caja diario
- [x] Cargar el **extracto del banco** (Excel/CSV, validando todo o nada y avisando duplicados por n.º de documento). *Formato genérico: se reconocen las columnas por su nombre; hay que ajustarlo con un extracto real.*.
- [x] Categorización automática por reglas (texto del concepto → categoría, editable) y cola de «sin categoría». *Las categorías son texto con una lista base; falta el catálogo formal de categorías y la tabla de contrapartes (el beneficiario es texto).*
- [x] Pantalla **Flujo de caja diario** por cuenta y mes: tarjetas, **control de cuadre con el extracto** (diferencia y movimientos sin categoría deben quedar en cero para cerrar el periodo), tabla diaria, ingresos y egresos por categoría, flujo neto diario, saldo por día y detalle de movimientos con búsqueda y filtro de validación.
- [x] Texto «¿Cómo estuvo el periodo?» generado con reglas fijas a partir de las cifras (saldo más alto y más bajo, día con más ingresos y egresos, días con flujo negativo, costo bancario, concentración de ingresos). Sin inventar nada.

### T4 — Pagos observados
- [x] Detección automática: egresos con categoría genérica («Asesorías, gestión y otros pagos»), «Sin categoría» o sin beneficiario.
- [x] Prioridad por monto con umbrales configurables (solo Gerencia; por defecto S/ 10,000 y S/ 3,000, por confirmar con Sharon); tarjetas (total pendiente, % de los egresos, prioridad alta, ya sustentados).
- [x] Flujo de sustento: Tesorería abre el pago, registra beneficiario, adjunta archivo y marca «Sustentado»; otra persona valida.
- [x] Anexo imprimible con «puntos a revisar» y documentos a solicitar. Las observaciones **no acusan irregularidad**: solo indican qué falta sustentar.

### T5 — Conciliación y reportes
- [x] Conciliación bancaria: cruzar saldo del extracto con libros, partidas conciliadas y pendientes.
- [x] Antigüedad de cuentas por cobrar y por pagar (corriente, 1–30, 31–60, 61–90, +90 días).
- [x] Reportes para Gerencia: Excel con resumen, antigüedad, conciliación y pagos observados (cada hoja solo si el perfil puede exportar esos datos); PDF con «Imprimir / guardar PDF» del navegador en cada pantalla.

### Fuera de alcance por ahora
Conexión directa con bancos o con sistemas que expongan datos internos al área contable. Solo carga por archivo y solo si el jefe lo autoriza.

## 4. Orden y dependencias
**T1 → T2 → T3 → T4 → T5.** T2 necesita los saldos de T1 para la liquidez; T3 necesita las cuentas de T1; T4 se alimenta de los movimientos de T3. T1 y T2 se pueden hacer con datos que ya existen; T3 en adelante necesita un extracto real.

## 5. Preguntas abiertas para Sharon y Gerencia
1. **Quién aprueba**: el prototipo dice «Registra: Tesorería · Aprueba: Contador principal», pero el jefe no quiere exponer datos internos al área contable. ¿Aprueba Gerencia u otra jefatura? (en el sistema se asigna con el permiso «validar»).
2. ¿Qué es exactamente «Disponible» (saldo en libros menos fondos restringidos, como hoy) y qué cuentas entran al capital de trabajo?
3. ¿Se cierra caja todos los días, incluidos sábados y domingos? ¿Quién registra y quién valida el cierre?
4. ¿Qué cajas y pasarelas manejan (efectivo, Ligo, Yape/QR, página web, POS)? ¿Se registran en dólares aparte?
5. ¿Los umbrales de pagos observados (S/ 10,000 y S/ 3,000) son los definitivos?
6. ¿Qué categorías de ingresos y egresos usa Tesorería? (para fijar el catálogo y las reglas).
7. **Archivos reales para probar:** un extracto bancario de un mes (Excel o CSV), el reporte de cierre diario actual y el presupuesto 2027.

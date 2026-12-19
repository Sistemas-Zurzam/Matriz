# Roadmap — Matriz (Gestión y Control Corporativo)

Alcance inicial: **Tesorería** y **RR. HH.** con registro diario, histórico 2024–2026 y proyección 2027.
La conciliación de NTV ya está dentro de Tesorería. Contabilidad, tributario y legal quedan para después.

## Arquitectura
Monolito modular: API Laravel (un solo despliegue) + React (SPA) + MySQL. Cada área es un módulo;
los permisos viven en un único catálogo (`backend/app/Registros/Catalogo.php`).

## Fase 0 · Base (hecha)
Estructura del proyecto · 8 tablas de la Matriz Maestra · API de registros con permisos por rol ·
flujo Registrado → Validado (Gerencia nunca valida lo propio).

## Fase 1 · Acceso y seguridad (hecha, salvo el segundo factor)
- [x] Login JWT, bloqueo tras 5 intentos fallidos (15 min), límite de 10 peticiones/min al login
- [x] Usuarios: crear, editar rol, desactivar/activar, resetear clave (solo Gerencia)
- [x] Baja inmediata: desactivar o resetear invalida los tokens ya emitidos
- [x] Cambio de clave obligatorio en el primer ingreso; claves de 10+ con letras y números
- [x] Bitácora de auditoría de solo escritura (login, usuarios, crear/editar/eliminar/validar/reabrir)
- [x] Pantallas React: login, cambio de clave, administración de usuarios, visor de bitácora
- [x] Perfiles editables con permisos por módulo y acciones (ver, crear, editar, eliminar, revisar y aprobar, validar y reabrir, exportar) y alcance por empresa
- [ ] Segundo factor de autenticación (mejora posterior)
- [ ] Rol técnico de TI sin acceso ordinario a contenido financiero, salarial o legal; acceso excepcional autorizado, limitado y auditado
- [ ] Cifrado de datos sensibles en reposo

## Fase 2 · Datos de entrada
- [x] Maestro de empresas (pantalla propia; solo Gerencia edita, todos consultan)
- [x] Importador del Excel «Matriz Maestra 2027»: revisión previa sin guardar, todo o nada, error por fila, duplicados rechazados, reversión por lote.
      Carga las 8 hojas de Tesorería, RR. HH. y Empresas; Socios y C_* se avisan como «no se cargan en esta versión».
- [x] Pantallas de Tesorería (bancos, deudas, cobros y pagos, flujo, transferencias internas): tabla, filtros, alta/edición, validación
- [x] Pantallas de RR. HH. (dotación, obligaciones laborales) — solo datos agregados
- [x] Mensajes de validación en español · `php artisan datos:demo` (datos de ejemplo marcados [DEMO]; `--borrar` los quita)
- [x] Módulo Empresas con 5 pestañas (fichas, registro, socios, estructura y relaciones, marcas y catálogos); hoja «Socios» del Excel; búsqueda y descarga a Excel en todas las tablas; sugerencias de área y marca desde los catálogos
- [x] Ficha completa de la razón social (condición, gerente, sedes, servicios, costos de estructura, licencias, contratos, estado operativo, revisión, registrado/validado por) y modal corporativo por secciones
- [x] Importador y plantilla ampliados con las columnas de la ficha (docs/plantillas/Zurzam_Matriz_Maestra_2027_v2.xlsx; se regenera con `php artisan plantilla:matriz`)
- [x] Indicador de completitud por ficha de empresa (10 criterios verificables)
- [x] Alertas en Inicio (RUC suspendido/no habido, licencia por vencer o vencida, revisión > 90 días)
- [x] Lector de ficha RUC en PDF (propone datos; se revisa antes de guardar). Probado con un PDF de ejemplo propio: falta validarlo con fichas reales
- [x] Filtros y contador en las fichas; ficha en PDF por empresa
- [x] Estructura societaria con cadena (empresa socia de otra) y participación efectiva
- [x] Permisos por empresa (usuario limitado a empresas asignadas; Gerencia ve todo)
- [ ] Pendiente: probar el importador con el Excel real ya lleno · confirmar lista de empresas y RUC

## Fase 3 · Lo que ve gerencia
- [x] Diseño del panel elegido (propuesta 1, menú lateral oscuro) aplicado a todo el sistema
- [x] Panel inicial (`GET /api/panel`): liquidez, deuda, por cobrar vencido, costo laboral, cobros vs costo laboral por empresa, pendientes de revisión y plan de acción. Cada tarjeta se abre y se desglosa por empresa y partida; lo incompleto no se suma como cero.
- [x] Flujo de estados común: Registrado → En revisión → Observado → Aprobado → Validado → Cerrado. Observar exige comentario y abre una alerta con responsable y fecha límite.
- [x] Alertas y planes de acción (responsable, plazo, evidencia, validación por Gerencia)
- [x] **Tesorería completa** (ver `ROADMAP_TESORERIA.md`): cuentas y cierre de caja con revisión, resumen y flujo proyectado 30/60/90 días con alerta de caja mínima, flujo de caja diario con indicadores, pagos observados (sustento, conformidad, puntos a revisar, plan de acción), antigüedad de cuentas, conciliación bancaria, reporte Excel, conciliación de NTV con 17 tipos de diferencia e indicadores comerciales, calendario de vencimientos y programación de pagos con doble aprobación por monto.
- [ ] Panel: por pagar, rentabilidad de caja por empresa, histórico mes a mes
- [ ] Costo por persona · reportes en Excel del panel
- [ ] Ejecución del presupuesto (espera el presupuesto 2027 de Tesorería)

## Fase 4 · Puesta en marcha
- [x] Pruebas del backend contra **MySQL 8** además de SQLite (113+ pruebas pasan en ambos); pruebas de navegador en `e2e/`
- [x] **Prueba de carga con 500 000 filas** (`php artisan carga:medir`, solo en base de pruebas): ver resultados abajo
- [x] Copia de seguridad diaria programada (02:30) y prueba de restauración automática (`respaldo:crear`, `respaldo:probar`)
- [ ] Prueba de concurrencia en el servidor real (10–20 usuarios, 5 minutos) · importación de 5 000 filas medida
- [ ] Servidor, HTTPS, ambiente de pruebas separado de producción; copias fuera del servidor
- [ ] Documentación: modelo de datos, diccionario de datos, API, flujos, manual por rol
- [ ] Carga piloto con una empresa real · capacitación por área

### Resultados de la prueba de carga (500 000 filas, MySQL 8, un usuario, p95)
Listados paginados 20–40 ms · panel 160 ms · flujo de caja diario 140 ms · pagos observados 390 ms · antigüedad de cuentas 630 ms · calendario 60 ms · resumen de Tesorería 1,7 s.
Antes de optimizar, el panel tardaba 3,4 s, el resumen 16 s, pagos observados 8,9 s y antigüedad 5,4 s: se leían todas las filas como modelos. Ahora se filtra y suma en la base y se leen solo columnas necesarias.
Con 15 usuarios simultáneos en una máquina de 4 núcleos (que también generaba la carga) el resumen y el calendario superaron los 2 s: **pendiente repetir en el servidor real**, y valorar un caché corto del resumen si hace falta.
Criterio: listados < 500 ms p95, panel < 2 s p95, importación de 5 000 filas < 60 s.

### Prueba de carga (cómo repetirla)
1. En una base de pruebas: `php artisan carga:medir --confirmar --generar --filas=500000`
2. Medir: `php artisan carga:medir --confirmar --medir`
3. Limpiar: `php artisan carga:medir --confirmar --borrar`

### Copias de seguridad
`php artisan respaldo:crear` guarda un `.sql.gz` en `storage/app/private/respaldos` (14 copias). Se programa a diario con el planificador de Laravel (`php artisan schedule:work` o cron `* * * * * php artisan schedule:run`). `php artisan respaldo:probar` restaura la última copia en una base temporal y compara las filas tabla por tabla. Falta enviar las copias fuera del servidor.

## Contabilidad (en curso)
- **C1 hecha:** registro de resultados y de balance (hojas `C_Resultados` y `C_Balance` de la Matriz Maestra), con perfil «Contabilidad» que solo ve lo contable, flujo de validación, Excel, sustento y carga masiva.
- **C2 hecha:** Estado de resultados por empresa con eliminaciones entre vinculadas y grupo (gerencial), estado de cada columna y aviso de descuadre. Datos de ejemplo: `php artisan contabilidad:demo` (`--borrar` los quita).
- **C3 hecha:** Situación financiera por empresa (activo, pasivo, patrimonio, cuadre, endeudamiento), eliminaciones entre vinculadas y grupo, por fecha de corte.
- **C4 hecha:** Flujo de efectivo mensual (operación, financiamiento y entre empresas del grupo) desde los ingresos y egresos de Tesorería; la demo `contabilidad:demo` también carga flujos.
- **C5 hecha:** Cierre mensual por empresa: 5 condiciones, resultados y balance del mes pasan a Cerrado (sin altas ni ediciones, tampoco por importación); reabrir solo Gerencia, con motivo y bitácora.
- **C6 hecha:** Cruce con Tesorería: efectivo vs. saldo en libros de Bancos y caja, CxC/CxP (terceros y vinculadas) vs. Por cobrar y pagar y obligaciones financieras vs. Préstamos; tolerancia S/ 1; cada cruce con diferencia abre una alerta sin duplicar. Solo lo ve quien puede ver ambos registros.
- **C7 hecha:** Plan de cuentas (base PCGE a 2 dígitos, editable): sugiere la cuenta al registrar, completa concepto y clasificación y avisa si la cuenta no existe o la clasificación no coincide.
- **C8 hecha:** Exportación a Excel de los cuatro estados (resultados, situación financiera, flujo, cruce) con permiso de exportar y bitácora; PDF por impresión con encabezado formal (grupo, reporte, alcance, quién y cuándo).
- **C3** Situación financiera y cuadre · **C4** Flujo de efectivo desde Tesorería · **C5** Cierre mensual con bloqueo del periodo · **C6** Cruces con Tesorería (efectivo y cuentas por cobrar y pagar) con alertas.

## Fase 5 · Después de la primera entrega
Histórico 2024–2026 validado · presupuesto 2027 · cierre de periodos · reportes PDF ·
Contabilidad, Socios, Vinculadas · Conciliación · Tributario y Legal.

## Fase 6 · Integraciones (solo si hacen falta)
Registros de ventas/compras de SUNAT, API del ERP comercial, pasarelas de pago.

## Limpieza técnica (módulo Empresas)
- `RegistroController` dividido en servicios pequeños (`app/Registros/*`) y controladores de una sola tarea (`ValidacionController`, `SustentoController`, `HistorialController`).
- Marcas normalizadas: viven solo en la tabla `marcas` (la columna `empresas.marcas` se copió y se eliminó; la ficha las sigue recibiendo como lista separada por comas).
- Pruebas: `php artisan test` (55 pruebas) pasa en SQLite y en MySQL 8; las de navegador están en `e2e/` (`bash e2e/run.sh`).
- `Catalogo` partido en `Recursos` (qué recursos y permisos), `Presentacion` (etiquetas y secciones) y `EsquemaFormulario` (esquema que consume el frontend).
- Área, marca y centro de costo son claves (`area_id`, `marca_id`, `centro_costo_id`) hacia `catalogos` y `marcas`; la marca debe ser de la empresa del registro. En la plantilla Excel se siguen escribiendo por nombre: la marca debe existir; el área y el centro de costo nuevos se crean.
- Tabla `personas`: cada socio apunta a una persona (`persona_id`) o a una empresa del grupo (`socio_empresa_id`); una persona en varias empresas es una sola fila.
- Pendiente a propósito: `transferencias` origen/destino como texto además de los ids, partir `EmpresasModulo.tsx`, pantalla para editar/fusionar personas (hoy solo por API).

Probar en MySQL: `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=matriz_test DB_USERNAME=matriz DB_PASSWORD=... DB_URL= php artisan test`

## Perfiles y permisos
- Los perfiles (roles) se crean y editan en **Perfiles y permisos** (solo Gerencia). Cada perfil marca, por módulo, qué puede hacer: ver, registrar, editar, eliminar, validar y reabrir, exportar a Excel.
- Gerencia es el perfil del sistema: acceso total, no se modifica. Tesorería y RR. HH. se crearon con los mismos permisos que tenían antes.
- Socios, marcas y personas siguen los permisos de Empresas. Todo perfil con algún permiso ve además Empresas y Catálogos (los formularios los necesitan).
- «Validar» no permite validar lo que la misma persona registró. Quien valida solo alcanza las empresas que tenga asignadas.
- Además del perfil, a cada usuario se le puede limitar a ciertas empresas (Usuarios → Empresas).
- Pendiente: ocultar campos sensibles por perfil (capital social, costos, aportes), si se necesita.

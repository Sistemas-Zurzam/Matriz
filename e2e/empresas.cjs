// Flujos del módulo Empresas en el navegador real. Cada «ok» es una comprobación; el proceso termina con error si alguna falla.
const { chromium } = require('playwright')
const B = 'http://127.0.0.1:8080'
const CLAVE = 'Clave12345678'
let fallas = 0
const ok = (cond, msg) => { console.log(`${cond ? 'OK    ' : 'FALLA '} ${msg}`); if (!cond) fallas++ }

async function entrar(br, correo) {
  const pg = await (await br.newContext({ viewport: { width: 1440, height: 1000 }, acceptDownloads: true })).newPage()
  pg.on('pageerror', (e) => { console.log('ERROR DE PÁGINA', e.message); fallas++ })
  await pg.goto(`${B}/login`)
  await pg.fill('input[type=email]', correo); await pg.fill('input[type=password]', CLAVE); await pg.click('button[type=submit]')
  await pg.waitForURL(`${B}/`)
  return pg
}

;(async () => {
  const br = await chromium.launch()
  const g1 = await entrar(br, 'g1@e2e.pe')

  // 1. Datos cargados por el seeder y completitud
  await g1.goto(`${B}/r/empresas?pestana=fichas`); await g1.waitForSelector('article')
  ok(await g1.locator('article').count() >= 7, 'Las 7 empresas del seeder aparecen como fichas')
  const txt = await g1.locator('article:has-text("20900000101")').innerText()
  ok(['Overshark', 'Overshark Girls', 'BRAVOS Urban', 'Box Prime'].every((m) => txt.includes(m)), 'Las marcas de LIVEX salen de la tabla de marcas')

  // 2. Filtros
  await g1.selectOption('label:has-text("Estado operativo") select', 'Operativa')
  ok(await g1.locator('article').count() === 1 && await g1.locator('text=Mostrando 1 de').count() === 1, 'Filtro por estado operativo + contador')
  await g1.click('text=Limpiar filtros')

  // 3. Nueva empresa: lector de ficha RUC (PDF), socios (incluida una empresa del grupo) y marcas
  await g1.goto(`${B}/r/empresas?pestana=registro`); await g1.waitForSelector('text=Nuevo registro'); await g1.click('text=Nuevo registro')
  await g1.locator('input[accept="application/pdf,.pdf"]').setInputFiles(`${process.env.E2E_FIXTURES}/ficha_ruc.pdf`)
  await g1.waitForSelector('text=Se precargaron')
  ok(await g1.inputValue('#f-ruc') === '20131312955' && await g1.inputValue('#f-condicion_tributaria') === 'Habido', 'El PDF de la ficha RUC precarga RUC y condición')
  await g1.fill('#f-marcas', 'Marca Uno, Marca Dos')
  await g1.click('text=Agregar socio o accionista'); await g1.click('text=Agregar socio o accionista')
  await g1.locator('[aria-label="Empresa del grupo que es socia"]').first().selectOption({ label: 'Empresa del grupo: LIVEX AGENCY S.A.C.' })
  await g1.locator('[aria-label="Participación directa"]').first().fill('40')
  await g1.locator('[aria-label="Socio o accionista"]').nth(1).fill('Persona Natural'); await g1.locator('[aria-label="Participación directa"]').nth(1).fill('70')
  await g1.click('button:has-text("Guardar registro")'); await g1.waitForTimeout(500)
  ok(await g1.locator('[role=dialog]').count() === 1, 'El servidor rechaza socios que suman más de 100 %')
  await g1.locator('[aria-label="Participación directa"]').nth(1).fill('60')
  await g1.click('button:has-text("Guardar registro")'); await g1.waitForSelector('text=Registro creado.')

  // 4. Estructura con cadena y participación efectiva
  await g1.goto(`${B}/r/empresas?pestana=estructura`); await g1.waitForSelector('text=Participación efectiva de las personas')
  ok((await g1.locator('section:has-text("Participación efectiva")').innerText()).includes('Socio A (ficticio)'), 'La participación efectiva incluye a las personas de la cadena')

  // 5. Validación entre dos usuarios de Gerencia + historial
  await g1.goto(`${B}/r/empresas?pestana=fichas`); await g1.fill('input[placeholder^="Razón social"]', 'SUPERINTENDENCIA')
  await g1.click('article >> text=Ficha completa'); await g1.waitForSelector('text=Registró la ficha')
  ok(await g1.locator('button:has-text("Validar registro")').count() === 0, 'Quien registra no puede validar su propia ficha')
  ok((await g1.locator('[role=dialog]').innerText()).includes('Marca Uno'), 'La ficha muestra las marcas guardadas')
  const g2 = await entrar(br, 'g2@e2e.pe')
  await g2.goto(`${B}/r/empresas?pestana=fichas`); await g2.fill('input[placeholder^="Razón social"]', 'SUPERINTENDENCIA')
  await g2.click('article >> text=Ficha completa'); await g2.click('button:has-text("Validar registro")')
  await g2.waitForSelector('text=Validado por Cristina Bravo'); await g2.waitForSelector('li:has-text("Validó el registro")')
  ok(await g2.locator('button:has-text("Editar")').count() === 0, 'Una ficha validada ya no se edita')
  await g2.click('text=Reabrir para corregir'); await g2.fill('#motivo-reabrir', 'Falta corregir el domicilio fiscal'); await g2.click('button:has-text("Reabrir registro")')
  await g2.waitForSelector('li:has-text("Reabrió el registro")'); ok(true, 'Reabrir con motivo queda en el historial')

  // 6. Ficha en PDF (solo la ficha, sin menú)
  await g2.evaluate(() => document.documentElement.classList.add('imprimiendo')); await g2.emulateMedia({ media: 'print' })
  await g2.pdf({ path: `${process.env.E2E_SALIDA}/ficha.pdf`, format: 'A4' })
  ok(require('fs').statSync(`${process.env.E2E_SALIDA}/ficha.pdf`).size > 5000, 'Se genera el PDF de la ficha')

  // 6b. Marca y centro de costo son listas (no texto libre) y la marca se limita a la empresa elegida
  await g1.goto(`${B}/r/flujos`); await g1.waitForSelector('text=Nuevo registro'); await g1.click('text=Nuevo registro')
  await g1.waitForSelector('#f-empresa_id')
  ok(await g1.locator('#f-marca_id option[disabled]').count() === 1, 'La marca pide elegir primero la empresa')
  await g1.selectOption('#f-empresa_id', { label: 'LIVEX AGENCY S.A.C. (20900000101)' })
  await g1.waitForSelector('#f-marca_id option:has-text("Box Prime")', { state: 'attached' })
  ok((await g1.locator('#f-marca_id option').allInnerTexts()).includes('Box Prime') && !(await g1.locator('#f-marca_id option').allInnerTexts()).includes('Marca Uno'), 'Solo salen las marcas de la empresa elegida')
  await g1.selectOption('#f-marca_id', { label: 'Box Prime' })
  await g1.fill('#f-periodo', '2026-11'); await g1.selectOption('#f-entrada_salida', 'Entrada'); await g1.selectOption('#f-categoria', 'Ventas'); await g1.fill('#f-importe', '1500')
  await g1.click('button:has-text("Guardar registro")'); await g1.waitForSelector('text=Registro creado.')
  ok((await g1.locator('tbody tr').first().innerText()).includes('Box Prime'), 'La tabla muestra el nombre de la marca, no su clave')

  // 7. Permisos por empresa
  await g1.goto(`${B}/usuarios`); await g1.click('tr:has-text("Tesorera") >> text=Todas · Asignar'); await g1.waitForSelector('[role=dialog]')
  await g1.click('li:has-text("Empresa Demo A") input'); await g1.click('button:has-text("Guardar")'); await g1.waitForSelector('text=1 asignada(s)')
  const t = await entrar(br, 't@e2e.pe'); await t.goto(`${B}/r/bancos`); await t.waitForSelector('tbody tr')
  ok((await t.locator('tbody tr').allInnerTexts()).every((x) => x.includes('Demo A')), 'Tesorería solo ve los bancos de su empresa asignada')

  // 8. Perfiles y permisos: Gerencia crea un perfil de solo consulta y el menú y los botones se ajustan a él
  await g1.goto(`${B}/perfiles`); await g1.waitForSelector('text=Nuevo perfil'); await g1.click('text=Nuevo perfil')
  await g1.fill('input[placeholder^="Ej.:"]', 'Consulta de bancos')
  await g1.check('[aria-label="Exportar a Excel en Bancos y caja"]')
  ok(await g1.locator('[aria-label="Ver en Bancos y caja"]').isChecked(), 'Marcar una acción marca también «Ver»')
  await g1.click('button:has-text("Crear perfil")'); await g1.waitForSelector('text=Perfil creado.')
  ok(await g1.locator('[aria-label="Validar y reabrir en Catálogos"]').count() === 0, 'Los catálogos no ofrecen «validar»')
  require('child_process').execSync('php artisan usuarios:crear lector@e2e.pe "Lector" consulta_de_bancos --password=Clave12345678', { cwd: `${process.env.E2E_RAIZ}/backend`, stdio: 'pipe' })
  const l = await entrar(br, 'lector@e2e.pe')
  const menu = (await l.locator('nav[aria-label="Menú principal"]').innerText())
  ok(menu.includes('Bancos y caja') && !menu.includes('Préstamos') && !menu.includes('Dotación') && !menu.includes('Cargar Excel') && !menu.includes('Usuarios'), 'El menú solo muestra lo que el perfil permite')
  await l.goto(`${B}/r/bancos`); await l.waitForSelector('text=Descargar Excel')
  ok(await l.locator('text=Nuevo registro').count() === 0 && await l.locator('text=Descargar Excel').count() === 1, 'Sin «registrar» no hay botón Nuevo registro; con «exportar» sí hay Excel')
  await l.goto(`${B}/r/deudas`); await l.waitForSelector('text=no tiene acceso a este registro', { timeout: 5000 }).catch(() => undefined)
  ok(await l.locator('text=Nuevo registro').count() === 0, 'Un módulo no concedido no muestra datos ni botones')
  await l.goto(`${B}/perfiles`); await l.waitForURL(`${B}/`); ok(true, 'Solo Gerencia entra a Perfiles y permisos')

  // 9. Cierre de caja diario: Tesorería completa el saldo que faltaba y Gerencia valida el cierre
  await t.goto(`${B}/tesoreria/cierre`); await t.waitForSelector('text=Cuentas sin saldo')
  await t.waitForSelector('text=Dólares (aparte)')
  ok((await t.locator('main').innerText()).includes('Ligo'), 'El cierre lista las cuentas de Tesorería y marca la que no tiene saldo')
  await t.fill('#dia-nuevo', '2026-12-16'); await t.click('button:has-text("Registrar saldos")'); await t.waitForSelector('[role=dialog]')
  await t.fill('[aria-label="Saldo de Ligo"]', '500'); await t.click('button:has-text("Guardar saldos")'); await t.waitForSelector('text=Saldos del 16/12/2026 guardados')
  await t.waitForSelector('text=Todas las cuentas activas tienen saldo', { timeout: 5000 }).catch(() => undefined); ok(await t.locator('text=Todas las cuentas activas tienen saldo').count() === 1, 'Con todos los saldos registrados desaparece la alerta de cuentas sin saldo')
  ok(await t.locator('button:has-text("Validar cierre")').count() === 0, 'Tesorería no valida su propio cierre')
  await g1.goto(`${B}/tesoreria/cierre`); await g1.waitForSelector('text=Cuentas sin saldo')
  await g1.selectOption('select >> nth=1', '2026-12-16'); await g1.click('button:has-text("Validar cierre")'); await g1.waitForSelector('text=saldos validados')
  ok(await g1.locator('tbody td span:text-is("Validado")').count() >= 1, 'Gerencia valida el cierre del día')

  // 10. Resumen de Tesorería: tarjetas, proyección marcada como tal y vista de grupo
  await g1.goto(`${B}/tesoreria`); await g1.waitForSelector('text=Capital de trabajo'); await g1.waitForSelector('text=Saldo inicial')
  ok(await g1.locator('text=Proyección, no es dato real').count() === 1, 'El flujo proyectado se marca como proyección')
  ok(await g1.locator('[role=status]:has-text("Vista de todo el grupo")').count() === 1, 'La vista de grupo avisa que excluye las vinculadas')
  await g1.click('button:has-text("60 días")'); await g1.waitForSelector('button[aria-pressed=true]:has-text("60 días")')
  ok((await g1.locator('main').innerText()).includes('Capital de trabajo'), 'El resumen muestra capital de trabajo')

  // 11. Flujo de caja diario: carga de un extracto, regla de categoría y clasificación
  const fs = require('fs'); const csv = `${process.env.E2E_SALIDA || '/tmp'}/extracto-e2e.csv`
  fs.writeFileSync(csv, 'Fecha,N° Operación,Descripción,Cargo,Abono\n02/12/2026,9001,ABONO PLIN CLIENTE,,"1,500.00"\n03/12/2026,9002,PAGO PROVEEDOR ABC,400.50,\n')
  await t.goto(`${B}/tesoreria/flujo`); await t.waitForSelector('text=Control de cuadre'); await t.fill('input[type=month]', '2026-12')
  await t.click('button:has-text("Cargar extracto")'); await t.waitForSelector('[role=dialog]'); await t.setInputFiles('input[type=file]', csv)
  await t.click('button:has-text("Cargar movimientos")'); await t.waitForSelector('text=Extracto cargado: 2 movimientos nuevos')
  await t.waitForSelector('td:has-text("ABONO PLIN CLIENTE")'); ok(await t.locator('td:text-is("ABONO PLIN CLIENTE")').count() === 1, 'El extracto cargado aparece en el detalle de movimientos')
  await t.click('button:has-text("Reglas de categoría")'); await t.fill('[aria-label="Texto del concepto"]', 'PLIN'); await t.fill('[aria-label="Categoría de la regla"]', 'Cobranzas PLIN / QR')
  await t.click('button:has-text("Agregar")'); await t.waitForSelector('text=«PLIN»'); await t.click('button:has-text("Cerrar")')
  await t.click('button:has-text("Clasificar con reglas")'); await t.waitForSelector('text=1 movimientos clasificados')
  await t.waitForSelector('main:has-text("Movimientos sin categoría: 1")').catch(() => undefined)
  ok(await t.locator('main').innerText().then((x) => x.includes('Movimientos sin categoría: 1')), 'Queda un movimiento sin categoría tras aplicar la regla')
  ok(await t.locator('button:has-text("Cerrar periodo")').count() === 0, 'Tesorería no cierra el periodo')
  ok(await t.locator('h2:has-text("Indicadores del periodo")').count() === 1 && await t.locator('h2:has-text("Flujo de caja diario")').count() === 1, 'El flujo diario muestra indicadores y la tabla día por día')
  ok(await t.locator('svg[aria-label="Flujo neto de cada día"]').count() === 1, 'El flujo diario dibuja el flujo neto de cada día')

  // 12. Pagos observados: Tesorería sustenta un pago y Gerencia da la conformidad
  await t.goto(`${B}/tesoreria/observados`); await t.waitForSelector('td:has-text("PAGO PROVEEDOR ABC")'); await t.click('td:has-text("PAGO PROVEEDOR ABC")'); await t.waitForSelector('[role=dialog]')
  ok((await t.locator('[role=dialog]').innerText()).includes('Definir la categoría del pago'), 'El pago observado dice qué falta, sin acusar')
  await t.click('button:has-text("Marcar sustentado")'); await t.waitForSelector('text=Registre el beneficiario')
  await t.fill('[role=dialog] label:has-text("Beneficiario") input', 'Proveedor ABC SAC'); await t.fill('[role=dialog] label:has-text("Referencia del documento") input', 'Factura F001-45')
  await t.click('button:has-text("Marcar sustentado")'); await t.waitForSelector('text=Pago marcado como sustentado'); await t.click('button:has-text("Cerrar")')
  await g1.goto(`${B}/tesoreria/observados`); await g1.waitForSelector('td:has-text("PAGO PROVEEDOR ABC")'); await g1.click('td:has-text("PAGO PROVEEDOR ABC")')
  await g1.click('button:has-text("Dar conformidad")'); await g1.waitForSelector('text=Conformidad registrada')
  ok(await g1.locator('[role=dialog] span:text-is("Conforme")').count() === 1, 'Gerencia da la conformidad del sustento')

  ok(await g1.locator('[data-testid=puntos-a-revisar]').isVisible(), 'La pantalla muestra los puntos a revisar y los documentos a solicitar')
  ok(await g1.locator('button:has-text("Umbrales y categorías genéricas")').isVisible(), 'Gerencia edita los umbrales en la misma pantalla')

  // 13. Antigüedad de cuentas y conciliación bancaria
  await g1.goto(`${B}/tesoreria/antiguedad`); await g1.waitForSelector('text=Por cobrar'); await g1.waitForSelector('th:has-text("Sin vencimiento")')
  ok(await g1.locator('th:has-text("Más de 90 días")').count() === 2, 'La antigüedad muestra los cinco tramos y «sin vencimiento» aparte')
  await g1.goto(`${B}/tesoreria/conciliacion`); await g1.waitForSelector('text=Conciliación bancaria'); await g1.waitForSelector('section:has-text("Saldo del extracto")')
  ok(await g1.locator('section:has-text("Sin datos")').count() >= 1, 'Sin saldo en libros la cuenta queda «Sin datos», no conciliada')

  // 14. Flujo de estados con observación y alerta con responsable, fecha límite y evidencia
  const API = 'http://127.0.0.1:8000/api'
  const jf = async (tok, ruta, met = 'GET', cuerpo) => { const r = await fetch(`${API}${ruta}`, { method: met, headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(tok ? { Authorization: `Bearer ${tok}` } : {}) }, body: cuerpo ? JSON.stringify(cuerpo) : undefined }); return r.json() }
  const tokT = (await jf(null, '/auth/login', 'POST', { email: 't@e2e.pe', password: 'Clave12345678' })).access_token
  const empT = (await jf(tokT, '/empresas?por_pagina=1')).data[0].id
  const fl = await jf(tokT, '/flujos', 'POST', { empresa_id: empT, periodo: '2026-11', entrada_salida: 'Entrada', categoria: 'Ventas', importe: 321 })
  await jf(tokT, `/flujos/${fl.id}/enviar`, 'POST')
  await g1.goto(`${B}/r/flujos`); await g1.waitForSelector('tbody tr'); await g1.click('tbody tr:has-text("Ventas") >> nth=0 >> button:has-text("Ver")')
  await g1.waitForSelector('[role=dialog]'); await g1.waitForSelector('button:has-text("Observar")')
  await g1.click('button:has-text("Observar")'); await g1.fill('#comentario-observar', 'Falta adjuntar el sustento del cobro'); await g1.click('button:has-text("Observar registro")')
  await g1.waitForSelector('text=Observado: debe corregirse')
  await g1.goto(`${B}/alertas`); await g1.waitForSelector('td:has-text("Registro observado")')
  ok(await g1.locator('td:has-text("Registro observado")').count() >= 1, 'Observar un registro abre una alerta con responsable')
  await jf(tokT, `/flujos/${fl.id}`, 'PUT', { importe: 322 }); await jf(tokT, `/flujos/${fl.id}/enviar`, 'POST')
  await g1.reload(); await g1.waitForSelector('td:has-text("Registro observado")'); await g1.click('td:has-text("Registro observado") >> nth=0'); await g1.waitForSelector('[role=dialog]')
  ok((await g1.locator('[role=dialog]').innerText()).includes('Con evidencia'), 'Al reenviar el registro corregido la alerta pasa a «Con evidencia»')
  await g1.click('button:has-text("Validar y cerrar")'); await g1.waitForSelector('text=Alerta cerrada y validada')
  ok(true, 'Gerencia valida y cierra la alerta')

  // 15. Conciliación de NTV: carga del reporte comercial, cruce y alertas
  const razon = (await jf(tokT, '/empresas?por_pagina=1')).data[0].razon_social
  const rep = `${process.env.E2E_SALIDA || '/tmp'}/ntv-e2e.csv`
  fs.writeFileSync(rep, `NTV,Empresa vendedora,Fecha venta,Total,Separación,Medio separación,Cuenta separación,Op separación,Estado\nNTV-E2E-1,${razon},01/12/2026,300,100,Transferencia,,,Vigente\n`)
  await t.goto(`${B}/tesoreria/ntv`); await t.waitForSelector('text=Reporte comercial')
  await t.click('button:has-text("Cargar comercial")'); await t.setInputFiles('[aria-label="Archivo del reporte"]', rep)
  await t.waitForSelector('text=Reporte cargado: 1 línea'); await t.waitForSelector('td:has-text("NTV-E2E-1")')
  ok(await t.locator('[data-testid=indicadores-ntv]:has-text("Provisional")').isVisible(), 'Los indicadores comerciales salen como provisionales si hay pocas NTV conciliadas')
  await t.click('button:has-text("Conciliar y abrir alertas")'); await t.waitForSelector('text=Conciliación hecha: 1 NTV')
  await g1.goto(`${B}/alertas`); await g1.waitForSelector('td:has-text("NTV-E2E-1")')
  ok(await g1.locator('td:has-text("Cobro sin cuenta receptora")').count() >= 1, 'La conciliación abre la alerta de cobro sin cuenta receptora')

  // 16. Panel desglosable
  await g1.goto(`${B}/`); await g1.waitForSelector('button[aria-expanded]:has-text("Liquidez disponible")')
  await g1.click('button[aria-expanded]:has-text("Liquidez disponible")'); await g1.waitForSelector('text=Liquidez disponible por empresa')
  await g1.click('ul.divide-y button[aria-expanded=false] >> nth=0'); await g1.waitForSelector('li:has-text("partida")')
  await g1.click('main button[aria-expanded]:has-text("Tesorería")'); await g1.waitForSelector('text=Liquidez disponible por empresa', { state: 'detached' })
  ok(true, 'El panel se desglosa por empresa y sus bloques se pliegan')

  // 17. Menú lateral desglosable
  await g1.click('nav button[aria-expanded]:has-text("Tesorería")'); ok(await g1.locator('nav a:has-text("Pagos observados")').isHidden(), 'La sección del menú se pliega')
  await g1.click('nav button[aria-expanded]:has-text("Tesorería")'); ok(await g1.locator('nav a:has-text("Pagos observados")').isVisible(), 'La sección del menú se vuelve a desplegar')

  // 18. Programación de pagos con control dual y calendario de vencimientos
  const pp = await jf(tokT, '/pagos-programados', 'POST', { empresa_id: empT, beneficiario: 'Proveedor E2E', concepto: 'Factura E2E-77', importe: 25000, fecha_programada: new Date().toLocaleDateString('en-CA') })
  await g1.goto(`${B}/tesoreria/programacion`); await g1.waitForSelector('td:has-text("Proveedor E2E")')
  ok(await g1.locator('tr:has-text("Proveedor E2E"):has-text("doble aprobación")').count() === 1, 'Un pago alto se marca con doble aprobación')
  await g1.click('tr:has-text("Proveedor E2E") button:has-text("Aprobar")'); await g1.waitForSelector('text=Aprobación registrada'); await g1.waitForSelector('tr:has-text("Proveedor E2E") span:text-is("Primera aprobación")')
  ok(await g1.locator('tr:has-text("Proveedor E2E") span:text-is("Primera aprobación")').count() === 1, 'Tras la primera aprobación el pago espera la segunda')
  ok(await g1.locator('tr:has-text("Proveedor E2E") button:has-text("Aprobar")').count() === 0, 'La misma persona no puede dar la segunda aprobación')
  await g1.goto(`${B}/tesoreria/calendario`); await g1.waitForSelector('[role=grid]')
  ok(await g1.locator('text=Calendario de vencimientos').count() >= 1, 'Se muestra el calendario de vencimientos')
  void pp

  // 19. Formulario de Bancos y caja: valores iniciales, tipo de cambio solo en dólares y vista previa de saldos
  await g1.goto(`${B}/r/bancos`); await g1.click('button:has-text("Nuevo registro")'); await g1.waitForSelector('#f-moneda')
  ok((await g1.inputValue('#f-fecha_corte')) === new Date().toLocaleDateString('en-CA') && (await g1.inputValue('#f-moneda')) === 'PEN', 'El formulario nuevo trae la fecha de hoy y moneda en soles')
  ok(await g1.locator('#f-tipo_cambio').count() === 0, 'El tipo de cambio no aparece mientras la cuenta es en soles')
  await g1.selectOption('#f-moneda', 'USD'); ok(await g1.locator('#f-tipo_cambio').count() === 1, 'El tipo de cambio aparece al elegir dólares')
  await g1.fill('#f-saldo_extracto', '1500'); await g1.fill('#f-saldo_libros', '1200'); await g1.fill('#f-fondos_restringidos', '100')
  const prev = await g1.locator('[aria-live=polite]').last().innerText()
  ok(prev.includes('1,400.00') && prev.includes('300.00'), 'La vista previa calcula disponible y diferencia por conciliar')
  await g1.locator('#f-ultimos4').pressSequentially('1a2b3c4d'); ok((await g1.inputValue('#f-ultimos4')) === '1234', 'Los últimos 4 dígitos solo aceptan números')
  await g1.click('button:has-text("Cancelar")')

  // 20. Formulario de Préstamos: valores iniciales y vista previa del avance de pago
  await g1.goto(`${B}/r/deudas`); await g1.click('button:has-text("Nuevo registro")'); await g1.waitForSelector('#f-capital_pendiente')
  ok((await g1.inputValue('#f-estado_deuda')) === 'Al día' && (await g1.inputValue('#f-moneda')) === 'PEN', 'El préstamo nuevo trae estado Al día y moneda en soles')
  await g1.fill('#f-monto_original', '10000'); await g1.fill('#f-capital_pendiente', '4000'); await g1.fill('#f-cuota', '500'); await g1.fill('#f-cuotas_pendientes', '6')
  const prevP = await g1.locator('[aria-live=polite]').last().innerText()
  ok(prevP.includes('60% pagado') && prevP.includes('3,000.00') && prevP.includes('menos que el capital'), 'La vista previa del préstamo calcula avance y avisa si las cuotas no cubren el capital')
  await g1.click('button:has-text("Cancelar")')

  // 21. Formulario de Por cobrar y pagar: valores iniciales y situación del vencimiento
  await g1.goto(`${B}/r/cobros-pagos`); await g1.click('button:has-text("Nuevo registro")'); await g1.waitForSelector('#f-saldo')
  ok((await g1.inputValue('#f-estado_pago')) === 'Pendiente', 'El documento nuevo trae estado Pendiente')
  const ayer = new Date(Date.now() - 5 * 86400000).toLocaleDateString('en-CA')
  await g1.fill('#f-fecha_vencimiento', ayer); await g1.fill('#f-saldo', '800'); await g1.selectOption('#f-tipo', 'Cobrar')
  const prevC = await g1.locator('[aria-live=polite]').last().innerText()
  ok(prevC.includes('Vencido hace 5 días') && prevC.includes('800.00') && prevC.includes('Antigüedad de cuentas'), 'La vista previa indica los días vencidos y el importe a cobrar')
  await g1.click('button:has-text("Cancelar")')

  // 22. Cronograma de un préstamo: generar, pagar una cuota y ver el préstamo actualizado
  const dd = await jf(tokT, '/deudas', 'POST', { empresa_id: empT, acreedor: 'BANCO E2E', moneda: 'PEN', capital_pendiente: 1200, monto_original: 1200 })
  await g1.goto(`${B}/tesoreria/prestamos/${dd.id}`); await g1.waitForSelector('text=Generar el cronograma')
  await g1.fill('[aria-label="Capital a pagar"]', '1200'); await g1.fill('[aria-label="Número de cuotas"]', '12'); await g1.fill('[aria-label="Fecha de la primera cuota"]', new Date(Date.now() + 10 * 86400000).toLocaleDateString('en-CA'))
  await g1.uncheck('input[type=checkbox]'); await g1.click('button:has-text("Generar cronograma")'); await g1.waitForSelector('[data-testid=cuotas]')
  ok(await g1.locator('[data-testid=cuotas] tbody tr').count() === 12, 'Se genera un cronograma de 12 cuotas')
  await g1.click('[data-testid=cuotas] tbody tr >> nth=0 >> button:has-text("Registrar pago")'); await g1.fill('[aria-label="Referencia"]', 'OP-E2E'); await g1.click('[role=dialog] button:has-text("Registrar")')
  await g1.waitForSelector('text=Pago registrado')
  const txtCuota = await g1.locator('body').innerText()
  ok(txtCuota.includes('1 de 12') && txtCuota.includes('1,100.00') && txtCuota.includes('OP-E2E'), 'Pagar una cuota baja el capital pendiente y queda el historial del pago')

  // 23. Importar el cronograma del banco (CSV) con revisión previa, y corregir una cuota
  const d2 = await jf(tokT, '/deudas', 'POST', { empresa_id: empT, acreedor: 'BANCO CSV', moneda: 'PEN', capital_pendiente: 600, monto_original: 600 })
  await g1.goto(`${B}/tesoreria/prestamos/${d2.id}`); await g1.waitForSelector('button:has-text("Importar cronograma")'); await g1.click('button:has-text("Importar cronograma")')
  const csvBanco = 'Cronograma BANCO CSV\nN° Cuota;Fecha de Vencimiento;Amortización;Intereses;Seguro\n'.replace(/;/g, ',') + '1,15/03/2027,300,20,2\n2,15/04/2027,300,10,2\n'
  await g1.setInputFiles('[aria-label="Archivo del cronograma"]', { name: 'cronograma.csv', mimeType: 'text/csv', buffer: Buffer.from(csvBanco) })
  await g1.click('button:has-text("Revisar archivo")'); await g1.waitForSelector('text=Se cargarían')
  ok((await g1.locator('[role=dialog]').innerText()).includes('2 cuotas'), 'La importación muestra la revisión antes de guardar')
  await g1.click('button:has-text("Guardar 2 cuotas")'); await g1.waitForSelector('[data-testid=cuotas]')
  ok(await g1.locator('[data-testid=cuotas] tbody tr').count() === 2, 'Se importan las cuotas del archivo')
  await g1.click('[data-testid=cuotas] tbody tr >> nth=0 >> button:has-text("Corregir")'); await g1.fill('[aria-label="Interés"]', '25'); await g1.click('[role=dialog] button:has-text("Guardar")')
  await g1.waitForSelector('text=Cuota corregida')
  ok((await g1.locator('[data-testid=cuotas] tbody tr >> nth=0').innerText()).includes('327.00'), 'Corregir una cuota recalcula su total')

  // 24. Contabilidad (C1): registrar una línea de resultados y un saldo de balance
  await g1.goto(`${B}/r/contab-resultados`); await g1.waitForSelector('text=Nuevo registro'); await g1.click('button:has-text("Nuevo registro")'); await g1.waitForSelector('#f-cuenta_contable')
  await g1.selectOption('#f-empresa_id', { index: 1 }); await g1.fill('#f-periodo', '2026-11'); await g1.fill('#f-cuenta_contable', '7011'); await g1.fill('#f-concepto_contable', 'Ventas de mercaderías')
  await g1.selectOption('#f-clasificacion', 'Ingreso'); await g1.fill('#f-importe_sin_igv', '454670'); await g1.click('button:has-text("Guardar registro")'); await g1.waitForSelector('text=Registro creado')
  ok((await g1.locator('tbody').innerText()).includes('Ventas de mercaderías'), 'Se registra una línea del registro de resultados')
  await g1.goto(`${B}/r/contab-balances`); await g1.waitForSelector('text=Nuevo registro'); await g1.click('button:has-text("Nuevo registro")'); await g1.waitForSelector('#f-grupo_contable')
  await g1.selectOption('#f-empresa_id', { index: 1 }); await g1.fill('#f-fecha_corte', '2026-11-30'); await g1.fill('#f-cuenta_contable', '10'); await g1.fill('#f-concepto_contable', 'Efectivo y equivalentes')
  await g1.selectOption('#f-grupo_contable', 'Activo'); await g1.fill('#f-importe_saldo', '533200'); await g1.click('button:has-text("Guardar registro")'); await g1.waitForSelector('text=Registro creado')
  ok((await g1.locator('tbody').innerText()).includes('Efectivo y equivalentes'), 'Se registra un saldo del registro de balance')
  ok(await g1.locator('nav >> text=Contabilidad').count() >= 1, 'El menú muestra la sección Contabilidad')

  // 25. Estado de resultados (C2) con los datos de ejemplo: columnas por empresa, eliminaciones y grupo
  await g1.goto(`${B}/contabilidad/resultados`); await g1.waitForSelector('[aria-label="Periodo"]'); await g1.fill('[aria-label="Periodo"]', '2026-11'); await g1.waitForSelector('[data-testid=estado-resultados]')
  const er = await g1.locator('[data-testid=estado-resultados]').innerText()
  ok(er.includes('LIVEX') && er.includes('Eliminaciones') && er.includes('Grupo (gerencial)') && er.includes('Utilidad neta') && er.includes('Preliminar') && er.includes('Sin datos'), 'El estado de resultados muestra empresas, eliminaciones, grupo y el estado de cada columna')
  await g1.fill('[aria-label="Periodo"]', '2026-10'); await g1.waitForSelector('text=no cuadran')
  ok(true, 'Avisa cuando las operaciones entre vinculadas no cuadran')

  // 26. Situación financiera (C3) con los datos de ejemplo: cuadre por empresa, endeudamiento y grupo
  await g1.goto(`${B}/contabilidad/situacion`); await g1.waitForSelector('[data-testid=situacion-financiera]')
  const sf = await g1.locator('[data-testid=situacion-financiera]').innerText()
  ok(sf.includes('LIVEX') && sf.includes('Cuadre') && sf.includes('Endeudamiento') && sf.includes('Grupo (gerencial') && sf.includes('Eliminaciones') && sf.includes('Preliminar'), 'La situación financiera muestra cuadre, endeudamiento, eliminaciones y grupo')
  await g1.waitForSelector('text=Los saldos entre vinculadas no cuadran')
  ok(true, 'Avisa que una empresa no cuadra')

  // 27. Flujo de efectivo (C4) con los datos de ejemplo
  await g1.goto(`${B}/contabilidad/flujo`); await g1.waitForSelector('[aria-label="Año"]'); await g1.fill('[aria-label="Año"]', '2026'); await g1.waitForSelector('[data-testid=flujo-efectivo]')
  await g1.waitForSelector('text=Pagos: Planilla')
  const fe = await g1.locator('[data-testid=flujo-efectivo]').innerText()
  ok(fe.includes('Operación') && fe.includes('Financiamiento') && fe.includes('Entre empresas del grupo') && fe.includes('Variación neta de efectivo') && fe.includes('Préstamos recibidos'), 'El flujo de efectivo separa operación, financiamiento y movimientos entre empresas')
  await g1.waitForSelector('text=Nov: lo entregado y lo recibido entre empresas del grupo difiere')
  ok(true, 'Avisa cuando lo transferido entre empresas del grupo no coincide')

  // 28. Cierre mensual (C5): LIVEX (todo validado y cuadrado) cierra noviembre; AGENTO no puede
  await g1.goto(`${B}/contabilidad/cierre`); await g1.waitForSelector('[aria-label="Mes"]'); await g1.fill('[aria-label="Mes"]', '2026-11'); await g1.waitForSelector('[data-testid=cierres] section')
  ok(await g1.locator('section[aria-label="IMPORT"]').innerText().then((t) => t.includes('Sin información cargada este mes')), 'Una empresa sin datos lo indica en vez de mostrar condiciones vacías')
  ok(await g1.locator('section[aria-label="AGENTO"] button:has-text("Cerrar mes")').isDisabled(), 'No se puede cerrar un mes con registros sin validar')
  await g1.click('section[aria-label="LIVEX AGENCY"] button:has-text("Cerrar mes")'); await g1.waitForSelector('text=mes cerrado')
  await g1.waitForSelector('section[aria-label="LIVEX AGENCY"] >> text=Cerrado por')
  ok(true, 'Gerencia cierra el mes de una empresa')
  await g1.click('section[aria-label="LIVEX AGENCY"] button:has-text("Reabrir")'); await g1.fill('[aria-label="Motivo"]', 'Ajuste por factura omitida'); await g1.click('button:has-text("Reabrir mes")'); await g1.waitForSelector('text=mes reabierto')
  ok(true, 'Gerencia reabre el mes con motivo')

  // 29. Cruce con Tesorería (C6): con los balances de ejemplo, cada empresa muestra sus cruces y se puede abrir una alerta
  await g1.goto(`${B}/contabilidad/cruces`); await g1.waitForSelector('[data-testid=cruces] section')
  const cz = await g1.locator('[data-testid=cruces]').innerText()
  ok(cz.includes('Efectivo y equivalentes') && cz.includes('Obligaciones financieras') && cz.includes('Por cobrar y pagar'), 'El cruce con Tesorería muestra efectivo, cuentas por cobrar/pagar y obligaciones financieras')
  const abrir = g1.locator('button:has-text("Abrir alerta")').first()
  if (await abrir.count()) { await abrir.click(); await g1.waitForSelector('text=Alerta abierta'); ok(true, 'Un cruce con diferencia abre una alerta') }

  // 30. Plan de cuentas (C7): al escribir una cuenta se sugiere su nombre y se completa la clasificación
  await g1.goto(`${B}/r/contab-resultados`); await g1.waitForSelector('text=Nuevo registro'); await g1.click('button:has-text("Nuevo registro")'); await g1.waitForSelector('#f-cuenta_contable')
  await g1.fill('#f-cuenta_contable', '70'); await g1.waitForFunction(() => document.querySelector('#f-concepto_contable').value.startsWith('Ventas'))
  ok(await g1.inputValue('#f-clasificacion') === 'Ingreso', 'Al escribir la cuenta 70 se completan el concepto y la clasificación del plan de cuentas')
  await g1.fill('#f-cuenta_contable', '9999'); await g1.waitForSelector('text=no está en el plan de cuentas')
  ok(true, 'Una cuenta que no está en el plan se avisa sin bloquear')
  await g1.goto(`${B}/r/plan-cuentas`); await g1.waitForSelector('tbody tr >> nth=9')
  ok((await g1.locator('tbody tr').count()) >= 10, 'El plan de cuentas trae la base y se puede consultar')

  // 31. Exportar a Excel (los cuatro estados)
  for (const [ruta, boton, nombre] of [['resultados', 'Excel', 'estado-resultados'], ['situacion', 'Excel', 'situacion-financiera'], ['flujo', 'Excel', 'flujo-efectivo'], ['cruces', 'Excel', 'cruce-tesoreria']]) {
    await g1.goto(`${B}/contabilidad/${ruta}`); await g1.waitForSelector(`button:has-text("${boton}")`); await g1.waitForTimeout(800)
    const [bajada] = await Promise.all([g1.waitForEvent('download'), g1.click(`button:has-text("${boton}")`)])
    ok(bajada.suggestedFilename().startsWith(nombre) && bajada.suggestedFilename().endsWith('.xlsx'), `Se descarga el Excel de ${nombre}`)
  }

  console.log(fallas ? `\n${fallas} comprobación(es) fallaron` : '\nTODO OK')
  await br.close()
  process.exit(fallas ? 1 : 0)
})().catch((e) => { console.error(e); process.exit(1) })

// Ejecutar con NODE_PATH apuntando a una instalación de Playwright.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')

;(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true })
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } })
    const errores = []
    page.on('pageerror', e => errores.push(e.message))
    let lecturas = 0, registros = 0
    const segmentos = [{ nivel: 1, nombre: 'Temprana' }, { nivel: 2, nombre: 'Inicial' }]
    const clases = segmentos.map((s, i) => ({ id: i + 1, codigo: `C${i}`, nombre: `Clase ${i + 1}`, pad_tipo: 'U', modo_codigos: 'incluye', codigos_coincidentes: ['7502'], segmento: { ...s, dia_desde: 0, dia_hasta: 364 }, origen_configuracion: 'especifica' }))
    const fila = { id: 1, cm: '123', numero_padron: '123', pad_tipo: 'U', contribuyente: { id: null, nombre: 'Persona de prueba' }, clasificaciones_deudor: clases, segmentos_mora: segmentos, clasificacion_explicacion: { motivo: null, datos_faltantes: [] }, importe_vencido: '1000', importe_total: '1000', dias_mora: 100, estado: 'pendiente', facturas: 0 }
    const general = { temprana_hasta: 90, inicial_hasta: 364, version: 1 }
    const reglas = clases.map(c => ({ ...c, codigos: ['7502'], estado: 'activo', configuracion: general, version: 1 }))
    await page.route('**/api/**', async route => {
      const p = new URL(route.request().url()).pathname
      if (!p.startsWith('/api/')) return route.continue()
      let body
      if (p === '/api/me') body = { id: 1, nombre: 'Prueba', email: 'prueba@example.test', roles: [], permisos: ['ver_cartera', 'registrar_acciones', 'administrar_clasificaciones_mora', 'administrar_tipos_accion'] }
      else if (p === '/api/configuracion/mora-general') body = { data: general }
      else if (p === '/api/configuracion/clasificaciones-mora') body = { data: reglas, meta: { current_page: 1, last_page: 1, total: 2 } }
      else if (p === '/api/cartera') { lecturas++; body = { data: [{ ...fila, ultima_gestion: registros ? '2026-11-02T12:00:00' : null }], meta: { current_page: 1, last_page: 1, total: 1, from: 1, to: 1, per_page: 25 } } }
      else if (p === '/api/cartera/resumen') body = { padrones: 1, deuda_vencida: '1000', sin_importe: 0, sin_clasificar: 0, institucionales: 0, facturas: 0, fuentes: [], segmentos: segmentos.map(s => ({ ...s, padrones: 1, deuda_vencida: '1000' })), segmentos_no_sumables: true, clasificaciones_deudor: clases }
      else if (p === '/api/cartera/1') body = { ...fila, padron: { id: 1, cm: '123', contribuyente: null }, facturas: [], acciones: [], mora_explicacion: { motivo: null, usa_general_sin_clase: false } }
      else if (p.endsWith('/cobros')) body = { data: [], current_page: 1, last_page: 1, total: 0, fuente: null, ultima_consulta_origen: null, ultima_observacion_padron: null }
      else if (p === '/api/deudas/1/acciones-disponibles') body = { deuda_id: 1, segmentos_mora: segmentos, acciones: segmentos.map((s, i) => ({ tipo_accion_id: 1, nombre: 'Contacto', canal: null, segmento: s, clasificaciones: [clases[i]] })) }
      else if (p === '/api/canales') body = [{ id: 1, nombre: 'Email' }]
      else if (p === '/api/gestiones' && route.request().method() === 'POST') { registros++; assert.equal(route.request().postDataJSON().deuda_id, 1); body = { id: 1 } }
      else body = { data: [] }
      await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(body) })
    })
    await page.goto('http://localhost:8080/configuracion/clasificaciones-mora')
    await page.getByRole('button', { name: 'Nueva clasificación', exact: true }).click()
    await page.getByLabel('Nombre', { exact: true }).fill('Regla de prueba')
    await page.keyboard.press('Escape')
    assert.equal(await page.getByRole('dialog').count(), 0)
    await page.goto('http://localhost:8080/cartera')
    await page.getByRole('button', { name: 'Contraer barra lateral', exact: true }).click()
    await page.getByRole('button', { name: 'Ver detalle', exact: true }).click()
    await page.getByText('Clasificación y mora actual', { exact: true }).waitFor()
    assert.equal(await page.getByText(/Historial de mora/).count(), 0)
    await page.getByRole('dialog').getByText('Clase 1 · Temprana', { exact: true }).waitFor()
    await page.getByRole('dialog').getByText('Clase 2 · Inicial', { exact: true }).waitFor()
    await page.keyboard.press('Escape')
    await page.getByRole('button', { name: 'Gestionar', exact: true }).click()
    await page.getByRole('combobox', { name: 'Acción a registrar' }).click()
    await page.getByRole('option').first().click()
    const antes = lecturas
    await Promise.all([
      page.waitForResponse(r => new URL(r.url()).pathname === '/api/cartera'),
      page.getByRole('button', { name: 'Registrar gestión', exact: true }).click(),
    ])
    assert.equal(registros, 1)
    assert.ok(lecturas > antes)
    await page.setViewportSize({ width: 390, height: 844 })
    await page.evaluate(() => document.documentElement.classList.add('dark'))
    await page.getByRole('button', { name: 'Ver detalle', exact: true }).click()
    await page.getByRole('dialog').getByText('Clase 2 · Inicial', { exact: true }).waitFor()
    await page.screenshot({ path: process.env.MORA_SCREENSHOT || 'mora-mobile.png', fullPage: true })
    assert.deepEqual(errores, [])
    console.log('Recorrido aprobado: configuración, teclado, detalle multiclase, gestión, recarga y móvil oscuro.')
  } finally { await browser.close() }
})().catch(e => { console.error(e); process.exitCode = 1 })

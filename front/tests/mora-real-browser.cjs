// API real sobre una base desechable preparada por validar-mora-institucional.php.
const { chromium } = require('playwright')
const assert = require('node:assert/strict')
const origen = 'http://localhost:8080'
const backend = 'http://127.0.0.1:8091'

;(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true })
  const errores = []
  const nombre = `Validación S3 ${Date.now()}`
  async function sesion(usuario) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } })
    // Solo transporte: todas las respuestas proceden del servidor Laravel real.
    await context.route(url => url.pathname.startsWith('/api/') || url.pathname.startsWith('/sanctum/'), async route => {
      const url = new URL(route.request().url())
      const respuesta = await route.fetch({ url: backend + url.pathname + url.search })
      await route.fulfill({ response: respuesta })
    })
    const page = await context.newPage()
    page.on('pageerror', e => errores.push(e.message))
    await page.goto(origen + '/login')
    await page.getByLabel('Correo institucional').fill(usuario + '@validacion.example.test')
    await page.getByLabel('Contraseña', { exact: true }).fill('Validacion-S3-local-2026!')
    const [login] = await Promise.all([
      page.waitForResponse(r => new URL(r.url()).pathname === '/api/login'),
      page.getByRole('button', { name: 'Ingresar', exact: true }).click(),
    ])
    assert.equal(login.status(), 200, await login.text())
    await page.waitForURL('**/cartera')
    return page
  }
  async function guardar(page, status, method = 'PUT') {
    const [respuesta] = await Promise.all([
      page.waitForResponse(r => new URL(r.url()).pathname.startsWith('/api/configuracion/') && r.request().method() === method),
      page.getByRole('button', { name: 'Guardar', exact: true }).click(),
    ])
    assert.equal(respuesta.status(), status)
    return respuesta.json()
  }
  async function configuracion(page) {
    await page.goto(origen + '/configuracion/clasificaciones-mora')
    await page.getByRole('button', { name: 'Nueva clasificación', exact: true }).waitFor()
  }
  try {
    const a = await sesion('editor')
    const b = await sesion('editor')
    const resumen = await a.evaluate(async () => (await fetch('/api/cartera/resumen', { headers: { Accept: 'application/json' } })).json())
    assert.equal(resumen.institucionales, 1000)
    await configuracion(a)
    await a.getByRole('button', { name: 'Nueva clasificación', exact: true }).click()
    await a.getByLabel('Nombre', { exact: true }).fill(nombre)
    await a.getByLabel('PADTIPO', { exact: true }).fill(`V${Date.now()}`)
    await a.getByLabel('Códigos incluidos', { exact: true }).fill('009001; 9001')
    await a.getByRole('combobox', { name: 'Rangos de mora', exact: true }).click()
    await a.getByRole('option', { name: 'Definir rangos propios' }).click()
    await a.getByLabel('Temprana: último día').fill('30')
    await a.getByLabel('Inicial: último día').fill('100')
    const creada = await guardar(a, 201, 'POST')
    assert.deepEqual(creada.data.codigos, ['9001'])
    assert.equal(creada.data.configuracion.temprana_hasta, 30)

    await configuracion(b)
    await a.getByRole('button', { name: `Editar ${nombre}`, exact: true }).click()
    await b.getByRole('button', { name: `Editar ${nombre}`, exact: true }).click()
    await a.getByLabel('Nombre', { exact: true }).fill(`${nombre} primera`)
    await b.getByLabel('Nombre', { exact: true }).fill(`${nombre} obsoleta`)
    await guardar(a, 200)
    await guardar(b, 409)
    assert.equal(await b.getByLabel('Nombre', { exact: true }).inputValue(), `${nombre} obsoleta`)
    assert.equal(await b.getByRole('button', { name: 'Guardar', exact: true }).isDisabled(), true)
    await b.getByRole('button', { name: 'Cargar versión guardada' }).click()
    await b.waitForFunction(valor => document.querySelector('#mora-nombre')?.value === valor, `${nombre} primera`)
    await b.getByRole('combobox', { name: 'Rangos de mora', exact: true }).click()
    await b.getByRole('option', { name: 'Usar configuración general' }).click()
    const heredada = await guardar(b, 200)
    assert.equal(heredada.data.configuracion, null)
    for (const accion of ['Desactivar', 'Activar']) {
      const [respuesta] = await Promise.all([
        b.waitForResponse(r => r.request().method() === 'PATCH' && r.url().endsWith('/estado')),
        b.getByRole('button', { name: `${accion} ${nombre} primera`, exact: true }).click(),
      ])
      assert.equal(respuesta.status(), 200)
    }
    await configuracion(a)
    await a.getByRole('button', { name: 'Editar rangos generales' }).click()
    await b.getByRole('button', { name: 'Editar rangos generales' }).click()
    const limite = await a.getByLabel('Temprana: último día').inputValue()
    await a.getByLabel('Temprana: último día').fill(limite === '60' ? '59' : '60')
    await b.getByLabel('Temprana: último día').fill('45')
    await guardar(a, 200)
    await guardar(b, 409)
    await b.getByRole('button', { name: 'Cancelar', exact: true }).click()

    const lector = await sesion('lector')
    await lector.getByRole('button', { name: 'Ver detalle', exact: true }).first().waitFor()
    assert.equal(await lector.getByRole('button', { name: 'Gestionar', exact: true }).count(), 0)
    const prohibido = await lector.evaluate(async () => (await fetch('/api/configuracion/mora-general', { headers: { Accept: 'application/json' } })).status)
    assert.equal(prohibido, 403)
    await lector.goto(origen + '/configuracion/clasificaciones-mora')
    await lector.waitForURL('**/cartera')

    // Configura una acción local en la copia y registra una gestión sobre una deuda importada.
    const preparada = await a.evaluate(async nombre => {
      async function api(ruta, metodo = 'GET', cuerpo) {
        const token = document.cookie.split('; ').find(c => c.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=')
        const r = await fetch('/api' + ruta, { method: metodo, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token || '') }, body: cuerpo ? JSON.stringify(cuerpo) : undefined })
        if (!r.ok) throw new Error(`Falló preparación de acción: ${r.status}`)
        return r.json()
      }
      const catalogos = await api('/tipos-accion/catalogos')
      const tipo = await api('/tipos-accion', 'POST', { nombre: `${nombre} contacto`, descripcion: 'Prueba en copia desechable' })
      await api(`/tipos-accion/${tipo.data.id}/segmentos`, 'PUT', { configuraciones: catalogos.segmentos.map(s => ({ rango_mora_id: s.id, canal_id: null })) })
      return catalogos.segmentos.length
    }, nombre)
    assert.ok(preparada > 0)
    await a.goto(origen + '/cartera')
    await a.getByRole('button', { name: 'Gestionar', exact: true }).first().click()
    await a.getByRole('combobox', { name: 'Acción a registrar' }).click()
    await a.getByRole('option', { name: new RegExp(`${nombre} contacto`) }).first().click()
    const [gestion, cartera, resumenActualizado] = await Promise.all([
      a.waitForResponse(r => new URL(r.url()).pathname === '/api/gestiones' && r.request().method() === 'POST'),
      a.waitForResponse(r => new URL(r.url()).pathname === '/api/cartera'),
      a.waitForResponse(r => new URL(r.url()).pathname === '/api/cartera/resumen'),
      a.getByRole('button', { name: 'Registrar gestión', exact: true }).click(),
    ])
    assert.equal(gestion.status(), 201)
    assert.ok((await cartera.json()).data[0].ultima_gestion)
    assert.equal((await resumenActualizado.json()).institucionales, 1000)
    assert.deepEqual(errores, [])
    console.log('API real aprobada: 1000 deudas institucionales, alta, rangos propios/generales, activación, dos sesiones con conflictos 409, permisos 403, acción y gestión persistida con recarga de Cartera.')
  } finally {
    await Promise.all(browser.contexts().map(context => context.unrouteAll({ behavior: 'wait' })))
    await browser.close()
  }
})().catch(e => { console.error(e); process.exitCode = 1 })

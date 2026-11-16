import assert from 'node:assert/strict'
import { test } from 'node:test'
import { api, ApiError } from '../src/shared/api/http.ts'

Object.defineProperty(globalThis, 'document', {
  value: { cookie: 'XSRF-TOKEN=prueba' },
  configurable: true,
})

test('comparte GET simultáneos y vuelve a consultar después de completarlos', async (t) => {
  const respuesta = Promise.withResolvers<Response>()
  const fetch = t.mock.method(globalThis, 'fetch', () => respuesta.promise)
  const primera = api.get('/estado')
  const segunda = api.get('/estado')
  assert.equal(fetch.mock.callCount(), 1)
  respuesta.resolve(Response.json({ estado: 'ok' }))
  assert.deepEqual(await primera, { estado: 'ok' })
  assert.deepEqual(await segunda, { estado: 'ok' })
  fetch.mock.mockImplementation(() => Promise.resolve(Response.json({ estado: 'nuevo' })))
  assert.deepEqual(await api.get('/estado'), { estado: 'nuevo' })
  assert.equal(fetch.mock.callCount(), 2)
})

test('el ciclo montaje, limpieza y remontaje de StrictMode usa un solo GET', async (t) => {
  const respuesta = Promise.withResolvers<Response>()
  const fetch = t.mock.method(globalThis, 'fetch', () => respuesta.promise)
  const montaje = new AbortController()
  const primera = api.get('/me', { signal: montaje.signal })
  const cancelada = assert.rejects(primera, { name: 'AbortError' })
  montaje.abort()
  const remontaje = new AbortController()
  const segunda = api.get('/me', { signal: remontaje.signal })
  respuesta.resolve(Response.json({ nombre: 'Matías' }))
  await cancelada
  assert.deepEqual(await segunda, { nombre: 'Matías' })
  assert.equal(fetch.mock.callCount(), 1)
})

test('cancelar un consumidor no interrumpe a los demás', async (t) => {
  const respuesta = Promise.withResolvers<Response>()
  let signal: AbortSignal | undefined
  t.mock.method(globalThis, 'fetch', (_url: string, init: RequestInit) => {
    signal = init.signal ?? undefined
    return respuesta.promise
  })
  const controlador = new AbortController()
  const primera = api.get('/compartida', { signal: controlador.signal })
  const segunda = api.get('/compartida')
  const cancelada = assert.rejects(primera, { name: 'AbortError' })
  controlador.abort()
  await cancelada
  assert.equal(signal?.aborted, false)
  respuesta.resolve(Response.json({ ok: true }))
  assert.deepEqual(await segunda, { ok: true })
})

test('cancela la petición de red cuando ya no quedan consumidores', async (t) => {
  let signal: AbortSignal | undefined
  t.mock.method(globalThis, 'fetch', (_url: string, init: RequestInit) => {
    signal = init.signal ?? undefined
    return new Promise<Response>((_resolve, reject) => {
      signal?.addEventListener('abort', () => reject(new DOMException('', 'AbortError')), { once: true })
    })
  })
  const controlador = new AbortController()
  const pendiente = api.get('/cancelable', { signal: controlador.signal })
  const cancelada = assert.rejects(pendiente, { name: 'AbortError' })
  controlador.abort()
  await cancelada
  assert.equal(signal?.aborted, true)
})

test('no conserva errores y permite reintentar', async (t) => {
  const fetch = t.mock.method(globalThis, 'fetch', () =>
    Promise.resolve(Response.json({ message: 'Sin sesión.' }, { status: 401 })),
  )
  await assert.rejects(api.get('/error'), (error: unknown) => error instanceof ApiError && error.status === 401)
  fetch.mock.mockImplementation(() => Promise.resolve(Response.json({ ok: true })))
  assert.deepEqual(await api.get('/error'), { ok: true })
  assert.equal(fetch.mock.callCount(), 2)
})

test('los POST no se deduplican y no reutilizan lecturas de otra sesión', async (t) => {
  const anterior = Promise.withResolvers<Response>()
  let lecturas = 0
  let escrituras = 0
  t.mock.method(globalThis, 'fetch', (_url: string, init: RequestInit) => {
    if (init.method === 'POST') {
      escrituras++
      return Promise.resolve(Response.json({ ok: true }))
    }
    lecturas++
    return lecturas === 1 ? anterior.promise : Promise.resolve(Response.json({ nombre: 'Nuevo usuario' }))
  })
  const previa = api.get('/sesion')
  await Promise.all([api.post('/login'), api.post('/login')])
  assert.deepEqual(await api.get('/sesion'), { nombre: 'Nuevo usuario' })
  anterior.resolve(Response.json({ nombre: 'Usuario anterior' }))
  await previa
  assert.equal(escrituras, 2)
  assert.equal(lecturas, 2)
})

Object.defineProperty(globalThis, 'window', { value: new EventTarget(), configurable: true })

test('distingue sesión revocada de permisos modificados sin generar bucles en /me', async (t) => {
  const eventos: string[] = []
  const guardar = (evento: Event) => eventos.push(evento.type)
  window.addEventListener('sesion-expirada', guardar)
  window.addEventListener('permisos-desactualizados', guardar)
  t.after(() => {
    window.removeEventListener('sesion-expirada', guardar)
    window.removeEventListener('permisos-desactualizados', guardar)
  })
  const fetch = t.mock.method(globalThis, 'fetch', () => Promise.resolve(Response.json({ codigo: 'SESION_REVOCADA' }, { status: 403 })))
  await assert.rejects(api.get('/me'), ApiError)
  fetch.mock.mockImplementation(() => Promise.resolve(Response.json({}, { status: 403 })))
  await assert.rejects(api.get('/cartera'), ApiError)
  await assert.rejects(api.get('/me'), ApiError)
  assert.deepEqual(eventos, ['sesion-expirada', 'permisos-desactualizados'])
})

test('PATCH envía versión y CSRF, y conserva el conflicto para resolverlo sin reintentos automáticos', async (t) => {
  const fetch = t.mock.method(globalThis, 'fetch', (_url: string, init: RequestInit) => {
    assert.equal(init.method, 'PATCH')
    assert.equal(new Headers(init.headers).get('X-XSRF-TOKEN'), 'prueba')
    assert.deepEqual(JSON.parse(String(init.body)), { estado: 'inactivo', version: 3 })
    return Promise.resolve(Response.json({ message: 'La configuración cambió.' }, { status: 409 }))
  })
  await assert.rejects(api.patch('/configuracion/clasificaciones-mora/1/estado', { estado: 'inactivo', version: 3 }),
    (error: unknown) => error instanceof ApiError && error.status === 409 && error.message === 'La configuración cambió.')
  assert.equal(fetch.mock.callCount(), 1)
})

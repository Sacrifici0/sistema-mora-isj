import { test } from 'node:test'
import assert from 'node:assert/strict'
import { combinarEjecuciones, type Ejecucion } from '../src/features/sincronizacion/ejecuciones.ts'

const fila = (id: number, version: number, estado = 'en_curso') => ({ id, version, estado } as Ejecucion)

test('una recuperación HTTP tardía no reemplaza el evento final del WebSocket', () => {
  const final = fila(2, 8, 'ok')
  const resultado = combinarEjecuciones([final], [fila(2, 3), fila(1, 1)])
  assert.equal(resultado[0], final)
  assert.equal(resultado[1]?.id, 1)
})

test('eventos repetidos o desordenados no duplican ejecuciones ni retroceden versiones', () => {
  const resultado = combinarEjecuciones([fila(1, 4)], [fila(1, 4), fila(1, 2), fila(2, 1)])
  assert.deepEqual(resultado.map(({ id, version }) => [id, version]), [[2, 1], [1, 4]])
})

test('limita el historial a las veinte ejecuciones más recientes', () => {
  const resultado = combinarEjecuciones([], Array.from({ length: 30 }, (_, i) => fila(i + 1, 1)))
  assert.equal(resultado.length, 20)
  assert.equal(resultado[0]?.id, 30)
  assert.equal(resultado[19]?.id, 11)
})

test('los parámetros de una ejecución se resumen en una línea', async () => {
  const { parametrosEjecucion } = await import('../src/features/sincronizacion/ejecuciones.ts')
  assert.equal(parametrosEjecucion({ limite_por_origen: null, fecha_desde: null }), null)
  assert.equal(parametrosEjecucion({ limite_por_origen: 1500, fecha_desde: '2025-01-31' }), 'Hasta 1.500 por origen · Primer vencimiento desde 31/01/2025')
})

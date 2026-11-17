import assert from 'node:assert/strict'
import { test } from 'node:test'
import { escribirEstadoUrl, leerEstadoUrl } from '../src/shared/lib/estadoUrl.ts'

const defectos = { q: '', page: 1, estado: 'todos', segmentos: [] as string[] }

test('lee strings, números y arrays, con defectos ante ausencia o valores inválidos', () => {
  assert.deepEqual(leerEstadoUrl(new URLSearchParams(''), defectos), defectos)
  assert.deepEqual(
    leerEstadoUrl(new URLSearchParams('q=Pérez&page=3&estado=activos&segmentos=a&segmentos=b'), defectos),
    { q: 'Pérez', page: 3, estado: 'activos', segmentos: ['a', 'b'] },
  )
  assert.equal(leerEstadoUrl(new URLSearchParams('page=abc'), defectos).page, 1)
  assert.equal(leerEstadoUrl(new URLSearchParams('page='), defectos).page, 1)
})

test('omite los valores por defecto y conserva las claves ajenas', () => {
  const previos = new URLSearchParams('otra=x&page=4&q=viejo')
  assert.equal(escribirEstadoUrl(previos, { ...defectos }, defectos).toString(), 'otra=x')
  assert.equal(
    escribirEstadoUrl(previos, { q: 'San José', page: 2, estado: 'todos', segmentos: ['a', 'b'] }, defectos).toString(),
    'otra=x&q=San+Jos%C3%A9&page=2&segmentos=a&segmentos=b',
  )
  assert.equal(previos.toString(), 'otra=x&page=4&q=viejo', 'no muta los parámetros recibidos')
})

test('leer lo escrito devuelve el mismo estado', () => {
  const estado = { q: 'a&b=c', page: 7, estado: 'vencidos', segmentos: ['x y', 'z'] }
  assert.deepEqual(leerEstadoUrl(escribirEstadoUrl(new URLSearchParams(), estado, defectos), defectos), estado)
})

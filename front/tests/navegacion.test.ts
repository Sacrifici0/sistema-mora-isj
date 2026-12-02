import assert from 'node:assert/strict'
import { test } from 'node:test'
import type { Icon } from '@phosphor-icons/react'
import { itemsVisibles, perteneceA, type ItemNav } from '../src/app/layout/navegacion.ts'

const icono = null as unknown as Icon
const padre: ItemNav = {
  clave: 'padre', etiqueta: 'Padre', icono, ruta: '/padre',
  hijos: [
    { clave: 'a', etiqueta: 'A', icono, ruta: '/padre/a' },
    { clave: 'b', etiqueta: 'B', icono, ruta: '/padre/b' },
  ],
}
const items: ItemNav[] = [{ clave: 'suelto', etiqueta: 'Suelto', icono, ruta: '/suelto' }, { clave: 'futuro', etiqueta: 'Futuro', icono }, padre]

test('oculta subopciones sin permiso y al padre si no le queda ninguna', () => {
  const permitidas = (lista: string[]) => itemsVisibles(items, (ruta) => lista.includes(ruta))
  assert.deepEqual(permitidas(['/suelto', '/padre/b']).map((i) => [i.clave, i.hijos?.map((h) => h.clave)]), [['suelto', undefined], ['padre', ['b']]])
  assert.deepEqual(permitidas(['/suelto', '/padre']).map((i) => i.clave), ['suelto'])
  assert.equal(padre.hijos?.length, 2, 'no muta la definición original')
})

test('el padre pertenece a la ruta de cualquiera de sus subopciones', () => {
  const sinRuta: ItemNav = { ...padre, ruta: undefined, hijos: [{ clave: 'c', etiqueta: 'C', icono, ruta: '/otra/c' }] }
  assert.equal(perteneceA(sinRuta, '/otra/c'), true)
  assert.equal(perteneceA(sinRuta, '/otra'), false)
  assert.equal(perteneceA(padre, '/padre/a/10'), true)
})

test('Sincronización y Configuración muestran sus opciones según el acceso', async () => {
  const { navegacion } = await import('../src/app/layout/navegacion.ts')
  const { puedeAcceder } = await import('../src/shared/auth/accesos.ts')

  const perfil = {
    roles: [],
    permisos: [
      'ver_sincronizacion',
      'administrar_tipos_accion',
      'administrar_canales',
    ],
  }

  const visibles = itemsVisibles(
    navegacion,
    (ruta) => puedeAcceder(perfil, ruta),
  )

  assert.deepEqual(
    visibles.map((i) => [
      i.clave,
      i.hijos?.map((h) => h.ruta),
    ]),
    [
      ['sincronizacion', undefined],
      [
        'configuracion',
        [
          '/configuracion/tipos-accion',
          '/configuracion/canales',
        ],
      ],
    ],
  )

  const sincronizacion = visibles.find(
    (i) => i.clave === 'sincronizacion',
  )

  assert.equal(
    sincronizacion?.ruta,
    '/sincronizacion/pendientes',
  )

  const sinPermisos = itemsVisibles(
    navegacion,
    (ruta) =>
      puedeAcceder(
        { roles: [], permisos: [] },
        ruta,
      ),
  )

  assert.equal(
    sinPermisos.some(
      (i) => i.clave === 'sincronizacion',
    ),
    false,
  )
})

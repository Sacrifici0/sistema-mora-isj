import assert from 'node:assert/strict'
import { test } from 'node:test'
import { destinoInicial, puedeAcceder } from '../src/shared/auth/accesos.ts'

test('inicio usa la primera sección habilitada y nunca obliga a entrar en Cartera', () => {
  for (const [permisos, esperado] of [
    [[], '/sin-accesos'], [['registrar_acciones'], '/sin-accesos'], [['ver_auditoria'], '/auditoria'],
    [['ver_sincronizacion'], '/sincronizacion'], [['administrar_tipos_accion'], '/configuracion'],
    [['ver_cartera', 'ver_auditoria'], '/cartera'],
    [['ver_seguimiento'], '/seguimiento'],
  ] as [string[], string][]) assert.equal(destinoInicial({ roles: [], permisos }), esperado)
  assert.equal(destinoInicial({ roles: ['ADMINISTRADOR'], permisos: [] }), '/configuracion')
})

test('rutas y pestañas usan el permiso específico y el rol administrativo real', () => {
  const lector = { roles: ['ANALISTA'], permisos: ['ver_cartera', 'administrar_tipos_accion'] }
  for (const ruta of ['/cartera', '/contribuyentes/10', '/gestiones', '/configuracion/tipos-accion']) assert.equal(puedeAcceder(lector, ruta), true)
  for (const ruta of ['/auditoria', '/sincronizacion', '/configuracion/clasificaciones-mora', '/configuracion/usuarios', '/configuracion/roles-permisos', '/configuracion/sincronizacion']) assert.equal(puedeAcceder(lector, ruta), false)
  assert.equal(puedeAcceder({ roles: [], permisos: ['administrar_usuarios'] }, '/configuracion/usuarios'), false)
  assert.equal(puedeAcceder({ roles: ['ADMINISTRADOR'], permisos: [] }, '/configuracion/usuarios'), true)
  assert.equal(puedeAcceder({ roles: [], permisos: [] }, '/cartera'), false)
  assert.equal(puedeAcceder({ roles: [], permisos: ['ver_seguimiento'] }, '/seguimiento/12'), true)
  assert.equal(puedeAcceder(lector, '/seguimiento/12'), false)
})

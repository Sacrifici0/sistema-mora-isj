import assert from 'node:assert/strict'
import { test } from 'node:test'
import { configuracionesPermitidas } from '../src/features/configuracion/permisos.ts'
import { etiquetasRangos, limitesValidos, normalizarCodigos } from '../src/features/configuracion/mora/formulario.ts'

test('configuración admite cada permiso independiente y no expone pestañas ajenas', () => {
  assert.deepEqual(configuracionesPermitidas(['ver_cartera', 'configurar_rangos']), [])
  assert.deepEqual(configuracionesPermitidas(['administrar_tipos_accion']).map(p => p.valor), ['tipos-accion'])
  assert.deepEqual(configuracionesPermitidas(['administrar_canales']).map(p => p.valor), ['canales'])
  assert.deepEqual(configuracionesPermitidas(['administrar_clasificaciones_mora']).map(p => p.valor), ['clasificaciones-mora'])
  assert.equal(configuracionesPermitidas(['administrar_tipos_accion', 'administrar_clasificaciones_mora']).length, 2)
})

test('usuarios exige el rol administrador, incluso si otro rol tiene el permiso nominal', () => {
  assert.deepEqual(configuracionesPermitidas(['administrar_usuarios'], ['ANALISTA']), [])
  assert.deepEqual(configuracionesPermitidas([], ['ANALISTA', 'ADMINISTRADOR']).map(p => p.valor), ['usuarios', 'roles-permisos', 'sincronizacion'])
  assert.deepEqual(configuracionesPermitidas(['administrar_tipos_accion'], ['ADMINISTRADOR']).map(p => p.valor), ['tipos-accion', 'usuarios', 'roles-permisos', 'sincronizacion'])
  assert.deepEqual(configuracionesPermitidas(['administrar_roles_permisos'], ['APROBADOR']), [])
})

test('códigos conservan precisión y normalizan separadores, ceros y duplicados', () => {
  assert.deepEqual(normalizarCodigos(' 07502;7503\n7502,000 99999999999999999999 '), ['0', '7502', '7503', '99999999999999999999'])
  for (const valor of ['', 'texto', '1.5', '-1', '1e3', '123456789012345678901']) assert.throws(() => normalizarCodigos(valor))
  assert.throws(() => normalizarCodigos(Array.from({ length: 51 }, (_, i) => String(i)).join(',')))
})

test('los límites evitan huecos, superposiciones, fracciones y desbordes', () => {
  assert.equal(limitesValidos('30', '364'), true)
  assert.deepEqual(etiquetasRangos({ temprana_hasta: 30, inicial_hasta: 364 }), ['0–30', '31–364', 'Desde 365'])
  for (const [temprana, inicial] of [['', '364'], ['90', '90'], ['91', '30'], ['-1', '364'], ['1.5', '364'], ['1e2', '364'], ['30', '2147483647']]) {
    assert.equal(limitesValidos(temprana!, inicial!), false)
  }
})

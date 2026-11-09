import assert from 'node:assert/strict'
import { test } from 'node:test'
import { datosGuardado, type MatrizPermisos } from '../src/features/configuracion/roles/matriz.ts'

test('el guardado excluye roles y permisos protegidos y conserva revocaciones completas', () => {
  const matriz: MatrizPermisos = {
    version: 'vigente',
    roles: [
      { id: 1, nombre: 'ADMINISTRADOR', protegido: true, permisos: ['administrar_usuarios'] },
      { id: 2, nombre: 'ANALISTA', protegido: false, permisos: ['ver_cartera'] },
      { id: 3, nombre: 'APROBADOR', protegido: false, permisos: ['validar_acciones'] },
    ],
    permisos: [
      { nombre: 'administrar_usuarios', descripcion: '', protegido: true },
      { nombre: 'ver_cartera', descripcion: '', protegido: false },
      { nombre: 'validar_acciones', descripcion: '', protegido: false },
    ],
  }
  assert.deepEqual(datosGuardado(matriz, { 1: [], 2: [], 3: ['ver_cartera', 'ver_cartera', 'administrar_usuarios', 'inventado'] }), {
    version: 'vigente', roles: [{ id: 2, permisos: [] }, { id: 3, permisos: ['ver_cartera'] }],
  })
  assert.deepEqual(matriz.roles[1]?.permisos, ['ver_cartera'])
})

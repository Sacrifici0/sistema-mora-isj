import { test } from 'node:test'
import assert from 'node:assert/strict'
import { formatearDiasMora } from '../src/shared/lib/formato.ts'

test('muestra días hasta 365 y años con un decimal después', () => {
  assert.equal(formatearDiasMora(null), 'Sin calcular')
  assert.equal(formatearDiasMora(0), '0 días')
  assert.equal(formatearDiasMora(1), '1 día')
  assert.equal(formatearDiasMora(365), '365 días')
  assert.equal(formatearDiasMora(366), '1 año')
  assert.equal(formatearDiasMora(548), '1,5 años')
  assert.equal(formatearDiasMora(876), '2,4 años')
  assert.equal(formatearDiasMora(1095), '3 años')
  assert.equal(formatearDiasMora(4015), '11 años')
})

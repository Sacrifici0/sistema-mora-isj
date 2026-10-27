import { test } from 'node:test'
import assert from 'node:assert/strict'
import { formatearImporteInformado, sumarImportes } from '../src/shared/lib/decimal.ts'

test('distingue importes desconocidos, cero, negativos y centésimos sin perder precisión', () => {
  assert.equal(formatearImporteInformado(null), 'n/d')
  assert.equal(formatearImporteInformado('0.00'), '$ 0,00')
  assert.equal(formatearImporteInformado('-12.30'), '-$ 12,30')
  assert.equal(formatearImporteInformado('999999999999999999.99'), '$ 999.999.999.999.999.999,99')
  assert.equal(sumarImportes(['0.10', '0.20', null]), '0.30')
  assert.equal(sumarImportes(['999999999999.99', '0.01']), '1000000000000.00')
  assert.equal(sumarImportes(['-12.30', '2.10']), '-10.20')
  assert.equal(sumarImportes([null]), null)
})

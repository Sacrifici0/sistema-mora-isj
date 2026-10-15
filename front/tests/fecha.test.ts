import assert from 'node:assert/strict'
import { test } from 'node:test'
import { fechaDesdeApi, fechaParaApi, fechaVisible } from '../src/shared/lib/fecha.ts'

test('muestra dd/mm/aaaa y conserva el formato del backend', () => {
  const fecha = fechaDesdeApi('2026-10-14')
  assert.ok(fecha)
  assert.equal(fechaVisible('2026-10-14'), '14/10/2026')
  assert.equal(fechaParaApi(fecha), '2026-10-14')
})

test('rechaza fechas inexistentes, vacías y formatos no canónicos', () => {
  for (const valor of ['', '2026-02-29', '2026-13-01', '2026-04-31', '14/10/2026', '2026-1-1']) {
    assert.equal(fechaDesdeApi(valor), undefined)
    assert.equal(fechaVisible(valor), '')
  }
  assert.equal(fechaVisible('2024-02-29'), '29/02/2024')
})

test('no desplaza el día por zona horaria ni por cambios de horario', () => {
  const original = process.env.TZ
  try {
    for (const zona of ['America/Montevideo', 'America/New_York', 'Pacific/Auckland']) {
      process.env.TZ = zona
      for (const valor of ['2026-03-08', '2026-10-14', '2026-11-01']) {
        const fecha = fechaDesdeApi(valor)
        assert.ok(fecha)
        assert.equal(fechaParaApi(fecha), valor, zona)
        assert.equal(fecha.getDate(), Number(valor.slice(8)), zona)
        assert.equal(fecha.getHours(), 0, zona)
      }
    }
  } finally {
    if (original === undefined) delete process.env.TZ
    else process.env.TZ = original
  }
})

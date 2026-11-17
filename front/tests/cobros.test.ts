import { test } from 'node:test'
import assert from 'node:assert/strict'
import { combinarCobros, ensambladorCobros, periodoIncorporado, type EjecucionCobros } from '../src/features/sincronizacion/cobros.ts'

const ejecucion = (version: number): EjecucionCobros => ({ id: 1, version, estado: 'en_curso', modo: 'manual', mensaje: '', fecha_inicio: '', fecha_fin: null, tareas: [] })

test('una recuperación tardía no retrocede el progreso ni la cobertura de cobros', () => {
  const cobertura = [{ origen: 'SUCIVE', desde: '2026-10-20', hasta_exclusivo: '2026-10-27', dias_pendientes: 0 }]
  const r = combinarCobros({ historial: [ejecucion(5)], cobertura }, { historial: [ejecucion(3)], cobertura: [] })
  assert.equal(r.historial[0].version, 5)
  assert.deepEqual(r.cobertura, cobertura)
})

test('solo aplica una versión completa aunque sus fragmentos lleguen repetidos o desordenados', () => {
  const unir = ensambladorCobros()
  const a = { ...ejecucion(2), tareas: [{ origen: 'Geo Tributo', desde: '2026-10-20', hasta: '2026-10-21', estado: 'ok' }] }
  const b = { ...ejecucion(2), tareas: [{ origen: 'SUCIVE', desde: '2026-10-20', hasta: '2026-10-21', estado: 'ok' }] }
  assert.equal(unir({ ejecucion: b, fragmento: 1, fragmentos: 2 }), undefined)
  assert.equal(unir({ ejecucion: b, fragmento: 1, fragmentos: 2 }), undefined)
  assert.deepEqual(unir({ ejecucion: a, fragmento: 0, fragmentos: 2 })?.tareas.map(t => t.origen), ['Geo Tributo', 'SUCIVE'])
})

test('un período provisional o con rechazos no acredita cobertura; un vínculo pendiente sí permite incorporar', () => {
  const t = { origen: 'Geo Tributo', desde: '', hasta: '', estado: 'con_incidencias', provisional: false,
    resumen: { paginas: 1, recibidas: 1, creadas: 1, actualizadas: 0, sin_cambios: 0, rechazadas: 0, con_incidencias: 1 } }
  assert.equal(periodoIncorporado(t), true)
  assert.equal(periodoIncorporado({ ...t, provisional: true }), false)
  assert.equal(periodoIncorporado({ ...t, resumen: { ...t.resumen, rechazadas: 1 } }), false)
})

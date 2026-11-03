import assert from 'node:assert/strict'
import { test } from 'node:test'
import { cambiarConfiguracion } from '../src/features/acciones/configuraciones.ts'
import type { TipoAccion, Segmento } from '../src/features/acciones/types/tipoAccion.ts'

test('editar una celda conserva múltiples canales en las demás y excluye referencias no editables', () => {
  const tipo = { segmentos: [
    { rango_mora_id: 1, canal: { id: 1, nombre: 'Email' } },
    { rango_mora_id: 1, canal: { id: 2, nombre: 'Carta' } },
    { rango_mora_id: 2, canal: null },
    { rango_mora_id: 9, canal: null },
  ] } as TipoAccion
  const segmentos = [{ id: 1 }, { id: 2 }] as Segmento[]
  assert.deepEqual(cambiarConfiguracion(tipo, segmentos, [{ id: 1, nombre: 'Email' }, { id: 2, nombre: 'Carta' }], 2, 'no-aplica'), [
    { rango_mora_id: 1, canal_id: 1 }, { rango_mora_id: 1, canal_id: 2 },
  ])
})

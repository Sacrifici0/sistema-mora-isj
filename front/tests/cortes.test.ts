import assert from 'node:assert/strict'
import { test } from 'node:test'
import { cortesAnteriores, cortesDeVista, esCierreCuatrimestre, parPorDefecto, porcentaje } from '../src/features/seguimiento/cortes.ts'

const corte = (id: number, fecha_corte: string, tipo = 'automatico') => ({ id, fecha_corte, tipo })
const cortes = [corte(4, '2027-04-30'), corte(3, '2027-04-10', 'manual'), corte(2, '2027-03-31'), corte(1, '2026-12-31')]

test('los cierres de cuatrimestre son los automáticos de abril, agosto y diciembre', () => {
  assert.equal(esCierreCuatrimestre(corte(1, '2027-04-30')), true)
  assert.equal(esCierreCuatrimestre(corte(1, '2027-08-31')), true)
  assert.equal(esCierreCuatrimestre(corte(1, '2027-12-31')), true)
  assert.equal(esCierreCuatrimestre(corte(1, '2027-03-31')), false)
  assert.equal(esCierreCuatrimestre(corte(1, '2027-04-10', 'manual')), false)
})

test('la vista cuatrimestral filtra y la mensual conserva todos los cortes', () => {
  assert.deepEqual(cortesDeVista(cortes, 'cuatrimestral').map(c => c.id), [4, 1])
  assert.deepEqual(cortesDeVista(cortes, 'mensual').map(c => c.id), [4, 3, 2, 1])
})

test('solo ofrece cortes anteriores al elegido', () => {
  assert.deepEqual(cortesAnteriores(cortes, 3).map(c => c.id), [2, 1])
  assert.deepEqual(cortesAnteriores(cortes, 1), [])
  assert.deepEqual(cortesAnteriores(cortes, 99), [])
})

test('por defecto compara los dos cortes más recientes y exige dos', () => {
  assert.deepEqual(parPorDefecto(cortes), { hasta: 4, desde: 3 })
  assert.deepEqual(parPorDefecto([cortes[0]]), {})
})

test('el porcentaje redondea y no divide por cero', () => {
  assert.equal(porcentaje(1, 3), 33)
  assert.equal(porcentaje(2, 3), 67)
  assert.equal(porcentaje(5, 0), 0)
})

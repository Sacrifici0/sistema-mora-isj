import assert from 'node:assert/strict'
import { test } from 'node:test'
import { cortesDeVista, esCierreCuatrimestre } from '../src/features/seguimiento/cortes.ts'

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

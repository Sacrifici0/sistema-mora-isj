import { test } from 'node:test'
import assert from 'node:assert/strict'
import { importeInstitucional } from '../src/features/api-institucional/valores.ts'

test('los importes institucionales conservan precisión y signo sin punto flotante', () => {
  assert.equal(importeInstitucional('14018.55'), '$ 14.018,55')
  assert.equal(importeInstitucional('9007199254740993.1200'), '$ 9.007.199.254.740.993,1200')
  assert.equal(importeInstitucional('-0.0100'), '-$ 0,0100')
  assert.equal(importeInstitucional('0.00'), '$ 0,00')
  assert.equal(importeInstitucional(2.5), '$ 2,5')
})

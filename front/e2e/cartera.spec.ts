import { expect, test } from '@playwright/test'
import { iniciarSesion } from './sesion'

test('E2E-01: iniciar sesión, consultar cartera y cerrar sesión', async ({ page }) => {
  await iniciarSesion(page, 'silvana.pereyra@imsj.gub.uy')

  await expect(page).toHaveURL(/\/cartera/)
  await expect(page.getByRole('heading', { name: 'Cartera', level: 1 })).toBeVisible()
  await expect(page.getByRole('region', { name: 'Deudas' }).getByRole('row').nth(1)).toBeVisible()

  await page.getByRole('button', { name: /Silvana Pereyra/ }).click()
  await page.getByRole('menuitem', { name: 'Cerrar sesión' }).click()
  await expect(page).toHaveURL(/\/ingresar/)

  await page.goto('/cartera')
  await expect(page).toHaveURL(/\/ingresar/)
})

test('E2E-02: buscar contribuyente, filtrar y abrir la ficha de deuda', async ({ page }) => {
  await iniciarSesion(page, 'martin.cabrera@imsj.gub.uy')
  const deudas = page.getByRole('region', { name: 'Deudas' })

  await page.getByRole('searchbox', { name: 'Buscar por CM, documento, padrón o nombre' }).fill('Contribuyente E2E')
  await expect(deudas.getByRole('row', { name: /E2E-000[123]/ })).toHaveCount(3)

  await page.getByRole('combobox').filter({ hasText: 'Segmento' }).click()
  await page.getByRole('option', { name: /Tardía/ }).click()
  await expect(deudas.getByRole('row', { name: /Contribuyente E2E/ })).toHaveCount(1)

  // Filtros sin coincidencias: estado vacío en lugar de una tabla en blanco (UI-01).
  await page.getByRole('searchbox', { name: 'Buscar por CM, documento, padrón o nombre' }).fill('sin-coincidencias-e2e')
  await expect(page.getByText('No hay deudas que coincidan con los filtros.')).toBeVisible()
  await expect(deudas.getByRole('table')).toHaveCount(0)
  await page.getByRole('searchbox', { name: 'Buscar por CM, documento, padrón o nombre' }).fill('Contribuyente E2E')
  await expect(deudas.getByRole('row', { name: /Contribuyente E2E/ })).toHaveCount(1)

  await deudas.getByRole('row', { name: /E2E-0001/ }).getByRole('link', { name: 'Ver detalle' }).click()
  await expect(page.getByRole('heading', { name: /CM E2E-0001/ })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Contribuyente E2E' })).toBeVisible()
  await expect(page.getByRole('heading', { name: /Facturas registradas/ })).toBeVisible()
})

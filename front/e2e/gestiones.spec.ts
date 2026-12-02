import { expect, test } from '@playwright/test'
import { iniciarSesion } from './sesion'

test('E2E-03: registrar una acción y verla primera en el historial', async ({ page }) => {
  const observacion = `e2e-${Date.now()}`
  await iniciarSesion(page, 'lorena.bentancor@imsj.gub.uy')

  await page.goto('/cartera?q=E2E-0001')
  await page.getByRole('row', { name: /E2E-0001/ }).getByRole('button', { name: 'Gestionar' }).click()
  const panel = page.getByRole('dialog', { name: 'Registrar gestión' })
  await panel.getByRole('combobox', { name: 'Acción a registrar' }).click()
  await page.getByRole('option', { name: /Clearing de informes/ }).click()
  await panel.getByRole('textbox', { name: 'Descripción' }).fill(observacion)
  await panel.getByRole('button', { name: 'Registrar gestión' }).click()
  await expect(panel).toBeHidden()

  await page.goto('/gestiones')
  const primera = page.getByRole('region', { name: 'Gestiones' }).getByRole('row').nth(1)
  await expect(primera).toContainText('Contribuyente E2E')
  await expect(primera).toContainText('Clearing de informes')
  await expect(primera).toContainText('Lorena Bentancor')

  await primera.getByRole('button', { name: /Ver detalle/ }).click()
  await expect(page.getByText(observacion)).toBeVisible()
})

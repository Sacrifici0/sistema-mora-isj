import { expect, type Page } from '@playwright/test'

/** Ingresa con un usuario de AuthSeeder (contraseña «password»). */
export async function iniciarSesion(page: Page, email: string): Promise<void> {
  await page.goto('/ingresar')
  await page.getByLabel('Correo institucional').fill(email)
  await page.getByLabel('Contraseña', { exact: true }).fill('password')
  await page.getByRole('button', { name: 'Ingresar' }).click()
  await expect(page).not.toHaveURL(/\/ingresar/)
}

import { expect, test } from '@playwright/test'
import { iniciarSesion } from './sesion'

test('E2E-04: una URL sin permiso muestra acceso denegado y no entrega datos', async ({ page }) => {
  await iniciarSesion(page, 'lorena.bentancor@imsj.gub.uy')
  const auditoriaEntregada: string[] = []
  page.on('response', (respuesta) => {
    if (respuesta.url().includes('/api/auditoria') && respuesta.ok()) auditoriaEntregada.push(respuesta.url())
  })

  await page.goto('/auditoria')

  await expect(page.getByRole('heading', { name: 'Acceso denegado' })).toBeVisible()
  await expect(page.getByText('No tenés permiso para acceder a esta sección.')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Auditoría' })).toHaveCount(0)
  expect(auditoriaEntregada).toEqual([])
  // Con la sesión de Lorena (Sanctum la reconoce por el Referer) la API también se niega.
  const directa = await page.request.get('/api/auditoria', { headers: { Accept: 'application/json', Referer: page.url() } })
  expect(directa.status()).toBe(403)
})

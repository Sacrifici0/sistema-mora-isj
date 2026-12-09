import { act, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Navigate, Route, Routes } from 'react-router'
import { expect, it, vi } from 'vitest'
import { renderizar } from '@/test/renderizar'
import { ContribuyentePage } from './ContribuyentePage'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@/shared/api/http', () => ({ api: { get } }))
vi.mock('@/shared/auth/useAuth', () => ({ useAuth: () => ({ puede: () => false }) }))

it('muestra la deuda local mientras el resumen y la pestaña esperan la misma consulta', async () => {
  const usuario = userEvent.setup()
  const ruta = '/contribuyentes/1101'
  let responder!: (valor: unknown) => void
  const pendientes = new Promise(resolve => { responder = resolve })
  get.mockImplementation(async (url: string) => {
    if (url === ruta) return { data: {
      id: 1101, documento: '123', padrones: [{ id: 1, cm: '1', deudas: [{
        id: 2, importe_vencido: '35.00', fuente: 'SUCIVE', clasificaciones_deudor: [], segmentos_mora: [],
      }] }],
    } }
    if (url === `${ruta}/pendientes/facturas`) return pendientes
    return []
  })
  renderizar(<Routes>
    <Route path="/" element={<Navigate to={ruta} />} />
    <Route path="/contribuyentes/:id" element={<ContribuyentePage />} />
  </Routes>)

  const resumen = within(await screen.findByRole('region', { name: 'Deuda y contactos del contribuyente' }))
  expect(resumen.getByText('$ 35,00')).toBeVisible()
  expect(resumen.getByText('1 padrón registrado')).toBeVisible()
  const aviso = resumen.getByText('Consultando la deuda actualizada en SUCIVE…')
  expect(aviso).toBeVisible()
  expect(aviso).toAppearBefore(resumen.getByText('$ 35,00'))
  await usuario.click(screen.getByRole('tab', { name: 'Facturas pendientes' }))
  await act(async () => responder({ data: [], sin_origen: false, origenes: ['SUCIVE'] }))
  expect(resumen.getByText('Deuda informada por SUCIVE')).toBeVisible()
  expect(aviso).not.toBeInTheDocument()
  expect(resumen.getByText('$ 0,00')).toBeVisible()
  expect(resumen.getByText('0 padrones con pendientes')).toBeVisible()
  expect(screen.getByText('Sin facturas pendientes.')).toBeVisible()
  expect(get.mock.calls.filter(([url]) => url === `${ruta}/pendientes/facturas`)).toHaveLength(1)
})

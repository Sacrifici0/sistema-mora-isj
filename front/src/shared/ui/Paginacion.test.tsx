import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { renderizar } from '@/test/renderizar'
import { Paginacion } from './Paginacion'

describe('Paginacion (CAR-01)', () => {
  it('avanza a la página siguiente', async () => {
    const onCambiar = vi.fn()
    renderizar(<Paginacion meta={{ current_page: 1, last_page: 3, total: 60, from: 1, to: 25 }} sustantivo="deudas" onCambiar={onCambiar} />)

    expect(screen.getByRole('button', { name: /Anterior/ })).toBeDisabled()
    await userEvent.setup().click(screen.getByRole('button', { name: /Siguiente/ }))

    expect(onCambiar).toHaveBeenCalledExactlyOnceWith(2)
  })

  it('en la última página no permite seguir avanzando', () => {
    renderizar(<Paginacion meta={{ current_page: 3, last_page: 3, total: 60, from: 51, to: 60 }} sustantivo="deudas" onCambiar={() => {}} />)

    expect(screen.getByRole('button', { name: /Siguiente/ })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Última página' })).toBeDisabled()
  })
})

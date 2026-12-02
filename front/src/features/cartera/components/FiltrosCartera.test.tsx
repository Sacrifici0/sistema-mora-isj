import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { renderizar } from '@/test/renderizar'
import { FiltrosDeCartera } from './FiltrosCartera'

describe('FiltrosDeCartera (CAR-02)', () => {
  it('aplica la deuda vencida mínima como número', async () => {
    const onAplicar = vi.fn()
    renderizar(<FiltrosDeCartera filtros={{}} clasificaciones={[]} onAplicar={onAplicar} />)
    const usuario = userEvent.setup()

    await usuario.click(screen.getByRole('button', { name: 'Más filtros' }))
    await usuario.type(screen.getByLabelText('Deuda vencida mínima'), '5000')
    await usuario.click(screen.getByRole('button', { name: 'Aplicar' }))

    expect(onAplicar).toHaveBeenCalledExactlyOnceWith({ importe_min: 5000 })
  })

  it('cuenta los filtros activos y los limpia todos juntos', async () => {
    const onAplicar = vi.fn()
    renderizar(<FiltrosDeCartera filtros={{ con_contacto: true, importe_min: 100 }} clasificaciones={[]} onAplicar={onAplicar} />)
    const usuario = userEvent.setup()

    await usuario.click(screen.getByRole('button', { name: 'Más filtros, 2 activos' }))
    await usuario.click(screen.getByRole('button', { name: /Limpiar/ }))

    expect(onAplicar).toHaveBeenCalledWith({ con_contacto: undefined, convenio_informado: undefined, importe_min: undefined })
  })
})

import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { SinResultados } from '@/shared/ui/BarraFiltros'
import { renderizar } from '@/test/renderizar'
import type { FilaCartera } from '../types/cartera'
import { TablaCartera } from './TablaCartera'

vi.mock('@/shared/auth/useAuth', () => ({ useAuth: () => ({ puede: () => true }) }))

const fila = {
  id: 7, cm: '48-000001', estado: 'vencida', institucional: false, persona_informada: null,
  contribuyente: { id: 3, codigo: null, nombre: 'Contribuyente E2E', documento: null },
  pad_tipo: null, numero_padron: null, matricula: null, tributos_informados: null, convenio_informado: null,
  tiene_contacto: false, cantidad_gestiones: 0, tiene_convenio: false, tributo: null, fuente: null, segmento: null,
  dias_mora: 400, importe_vencido: '1000.00', importe_total: '1000.00', facturas: 1, ultima_gestion: null,
  acciones_sugeridas: [], segmentos_mora: [], clasificaciones_deudor: [],
} as unknown as FilaCartera

const props = { orden: 'mora', direccion: 'desc', onOrdenar: () => {} } as const

describe('TablaCartera (UI-01)', () => {
  it('mientras carga muestra el esqueleto y ninguna fila', () => {
    renderizar(<TablaCartera {...props} filas={[fila]} cargando onGestionar={() => {}} />)

    expect(screen.queryByText('Contribuyente E2E')).not.toBeInTheDocument()
    expect(within(screen.getByRole('table')).getAllByRole('row').length).toBeGreaterThan(1)
  })

  it('con datos permite gestionar la deuda de la fila', async () => {
    const onGestionar = vi.fn()
    renderizar(<TablaCartera {...props} filas={[fila]} cargando={false} onGestionar={onGestionar} />)

    expect(screen.getByText('Contribuyente E2E')).toBeInTheDocument()
    await userEvent.setup().click(screen.getByRole('button', { name: 'Gestionar' }))

    expect(onGestionar).toHaveBeenCalledExactlyOnceWith(7)
  })

  it('sin resultados muestra el mensaje y permite limpiar los filtros', async () => {
    const onLimpiar = vi.fn()
    renderizar(<SinResultados mensaje="No hay deudas que coincidan con los filtros." onLimpiar={onLimpiar} />)

    expect(screen.getByText('No hay deudas que coincidan con los filtros.')).toBeInTheDocument()
    await userEvent.setup().click(screen.getByRole('button', { name: 'Limpiar filtros' }))

    expect(onLimpiar).toHaveBeenCalledOnce()
  })
})

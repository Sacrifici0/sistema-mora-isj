import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/shared/api/http'
import { renderizar } from '@/test/renderizar'
import { LoginPage } from './LoginPage'

let falla: Error
const ingresar = vi.fn(async (..._datos: unknown[]) => { throw falla })
vi.mock('@/shared/auth/useAuth', () => ({ useAuth: () => ({ ingresar }) }))

async function ingresarCon(email: string, password: string) {
  renderizar(<LoginPage />)
  const usuario = userEvent.setup()
  await usuario.type(screen.getByLabelText('Correo institucional'), email)
  await usuario.type(screen.getByLabelText('Contraseña'), password)
  await usuario.click(screen.getByRole('button', { name: 'Ingresar' }))
}

describe('LoginPage (AUTH-02)', () => {
  it('muestra el error de credenciales y vuelve a habilitar el envío', async () => {
    falla = new ApiError(422, 'Datos inválidos.', { email: ['Las credenciales no son válidas.'] })

    await ingresarCon('silvana.pereyra@imsj.gub.uy', 'incorrecta')

    expect(await screen.findByRole('alert')).toHaveTextContent('Las credenciales no son válidas.')
    expect(screen.getByLabelText('Correo institucional')).toHaveAttribute('aria-invalid', 'true')
    expect(screen.getByRole('button', { name: 'Ingresar' })).toBeEnabled()
    expect(ingresar).toHaveBeenLastCalledWith('silvana.pereyra@imsj.gub.uy', 'incorrecta', false)
  })

  it('avisa cuando no hay conexión con el servidor', async () => {
    falla = new TypeError('Failed to fetch')

    await ingresarCon('silvana.pereyra@imsj.gub.uy', 'password')

    expect(await screen.findByRole('alert')).toHaveTextContent('No se pudo conectar con el servidor.')
  })
})

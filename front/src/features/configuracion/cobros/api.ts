import { api } from '@/shared/api/http'

export type UnidadSeguimiento =
  | 'dias'
  | 'semanas'
  | 'meses'

export type ConfiguracionSeguimientoCobros = {
  cantidad: number
  unidad: UnidadSeguimiento
  version: number
  actualizada_en: string | null
}

export type ActualizarSeguimientoCobros = {
  cantidad: number
  unidad: UnidadSeguimiento
  version: number
}

const ruta = '/configuracion/seguimiento-cobros'

export async function obtenerConfiguracionSeguimiento(
  signal?: AbortSignal
): Promise<ConfiguracionSeguimientoCobros> {
  const { data } = await api.get<{
    data: ConfiguracionSeguimientoCobros
  }>(ruta, { signal })

  return data
}

export async function actualizarConfiguracionSeguimiento(
  datos: ActualizarSeguimientoCobros
): Promise<ConfiguracionSeguimientoCobros> {
  const { data } = await api.put<{
    data: ConfiguracionSeguimientoCobros
  }>(ruta, datos)

  return data
}
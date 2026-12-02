
import { api } from '@/shared/api/http'
import { construirQuery } from '@/features/cartera/api/cartera'
import type { RespuestaCobrosGestion } from '../types/gestiones'
import type {
  DetalleGestion,
  FiltrosGestiones,
  OpcionesFiltrosGestiones,
  RespuestaGestiones,
} from '../types/gestiones'

export function listarGestiones(
  filtros: FiltrosGestiones
): Promise<RespuestaGestiones> {
  return api.get<RespuestaGestiones>(
    `/gestiones${construirQuery(filtros)}`
  )
}

export async function obtenerGestion(
  id: number
): Promise<DetalleGestion> {
  const respuesta = await api.get<{ data: DetalleGestion }>(
    `/gestiones/${id}`
  )

  return respuesta.data
}

export function obtenerOpcionesFiltros(): Promise<OpcionesFiltrosGestiones> {
  return api.get<OpcionesFiltrosGestiones>('/gestiones/filtros')
}

export type DatosActualizarGestion = {
  hubo_respuesta: boolean
  respuesta: string | null
  resultado: string | null
  descripcion: string | null
}

export async function actualizarGestion(
  id: number,
  datos: DatosActualizarGestion
): Promise<DetalleGestion> {
  const respuesta = await api.patch<{ data: DetalleGestion }>(
    `/gestiones/${id}`,
    datos
  )

  return respuesta.data
}


export async function validarGestion(id: number): Promise<DetalleGestion> {
  const respuesta = await api.post<{ data: DetalleGestion }>(
    `/gestiones/${id}/validar`
  )
  return respuesta.data
}

export async function observarGestion(
  id: number,
  observacion: string
): Promise<DetalleGestion> {
  const respuesta = await api.post<{ data: DetalleGestion }>(
    `/gestiones/${id}/observar`,
    { observacion }
  )
  return respuesta.data
}

export function consultarCobrosGestion(
  id: number
): Promise<RespuestaCobrosGestion> {
  return api.get<RespuestaCobrosGestion>(
    `/gestiones/${id}/cobros`
  )
}


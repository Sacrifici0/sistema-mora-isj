import { api } from '@/shared/api/http'
import { construirQuery } from '@/features/cartera/api/cartera'
import type { DetalleGestion, FiltrosGestiones, OpcionesFiltrosGestiones, RespuestaGestiones } from '../types/gestiones'

export function listarGestiones(filtros: FiltrosGestiones): Promise<RespuestaGestiones> {
  return api.get<RespuestaGestiones>(`/gestiones${construirQuery(filtros)}`)
}

export async function obtenerGestion(id: number): Promise<DetalleGestion> {
  const respuesta = await api.get<{ data: DetalleGestion }>(`/gestiones/${id}`)
  return respuesta.data
}

export function obtenerOpcionesFiltros(): Promise<OpcionesFiltrosGestiones> {
  return api.get<OpcionesFiltrosGestiones>('/gestiones/filtros')
}

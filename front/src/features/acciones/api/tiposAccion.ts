import { api } from '@/shared/api/http'
import type {
  CatalogosTipoAccion,
  ConfiguracionSegmento,
  DatosTipoAccion,
  TipoAccion,
} from '../types/tipoAccion'

export async function listarTiposAccion(signal?: AbortSignal): Promise<TipoAccion[]> {
  const respuesta = await api.get<{ data: TipoAccion[] }>('/tipos-accion', { signal })
  return respuesta.data
}

export function obtenerCatalogos(signal?: AbortSignal): Promise<CatalogosTipoAccion> {
  return api.get<CatalogosTipoAccion>('/tipos-accion/catalogos', { signal })
}

export async function crearTipoAccion(datos: DatosTipoAccion): Promise<TipoAccion> {
  const respuesta = await api.post<{ data: TipoAccion }>('/tipos-accion', datos)
  return respuesta.data
}

export async function actualizarTipoAccion(id: number, datos: DatosTipoAccion): Promise<TipoAccion> {
  const respuesta = await api.put<{ data: TipoAccion }>(`/tipos-accion/${id}`, datos)
  return respuesta.data
}

export function darDeBajaTipoAccion(id: number): Promise<void> {
  return api.delete<void>(`/tipos-accion/${id}`)
}

export async function guardarSegmentos(
  id: number,
  configuraciones: ConfiguracionSegmento[],
): Promise<TipoAccion> {
  const respuesta = await api.put<{ data: TipoAccion }>(`/tipos-accion/${id}/segmentos`, { configuraciones })
  return respuesta.data
}

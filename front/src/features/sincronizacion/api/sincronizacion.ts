import { api } from '@/shared/api/http'
import { construirQuery } from '@/features/cartera/api/cartera'
import type { DetalleSincronizacion, EstadoGeneral, FiltrosSincronizacion, RespuestaHistorial } from '../types/sincronizacion'

export function obtenerEstado(signal?: AbortSignal): Promise<EstadoGeneral> {
  return api.get<EstadoGeneral>('/sincronizacion/estado', { signal })
}

export function listarSincronizaciones(filtros: FiltrosSincronizacion): Promise<RespuestaHistorial> {
  return api.get<RespuestaHistorial>(`/sincronizacion${construirQuery(filtros)}`)
}

export function obtenerSincronizacion(id: number): Promise<DetalleSincronizacion> {
  return api.get<DetalleSincronizacion>(`/sincronizacion/${id}`)
}

export function ejecutarSincronizacion(): Promise<{ message: string; ejecucion_id: string }> {
  return api.post<{ message: string; ejecucion_id: string }>('/sincronizacion/ejecutar')
}

export function probarConexion(): Promise<{ message: string }> {
  return api.post<{ message: string }>('/sincronizacion/probar')
}

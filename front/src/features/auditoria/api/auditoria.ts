import { api } from '@/shared/api/http'
import { construirQuery } from '@/features/cartera/api/cartera'
import type { DetalleAuditoria, FiltrosAuditoria, OpcionesFiltrosAuditoria, RespuestaAuditoria } from '../types/auditoria'

export function listarAuditoria(filtros: FiltrosAuditoria): Promise<RespuestaAuditoria> {
  return api.get<RespuestaAuditoria>(`/auditoria${construirQuery({ ...filtros, per_page: 25 })}`)
}

export async function obtenerRegistroAuditoria(id: number): Promise<DetalleAuditoria> {
  const respuesta = await api.get<{ data: DetalleAuditoria }>(`/auditoria/${id}`)
  return respuesta.data
}

export function obtenerOpcionesAuditoria(): Promise<OpcionesFiltrosAuditoria> {
  return api.get<OpcionesFiltrosAuditoria>('/auditoria/filtros')
}

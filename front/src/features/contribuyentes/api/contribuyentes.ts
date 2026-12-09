import { api } from '@/shared/api/http'
import type { ContribuyenteDetalle } from '../types/contribuyente'

export async function obtenerContribuyente(
  id: number,
  signal?: AbortSignal,
): Promise<ContribuyenteDetalle> {
  const respuesta = await api.get<{ data: ContribuyenteDetalle }>(
    `/contribuyentes/${id}`,
    { signal },
  )
  return respuesta.data
}

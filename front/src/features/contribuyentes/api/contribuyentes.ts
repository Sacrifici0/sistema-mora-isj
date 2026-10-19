import { api } from '@/shared/api/http'
import type {
  ContribuyenteDetalle,
  PadronDetalle,
} from '../types/contribuyente'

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

export async function obtenerPadronDetalle(
  id: number,
  signal?: AbortSignal,
): Promise<PadronDetalle> {
  const respuesta = await api.get<{ data: PadronDetalle }>(
    `/padrones/${id}`,
    { signal },
  )
  return respuesta.data
}

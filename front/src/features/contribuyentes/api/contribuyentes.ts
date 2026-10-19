import { api } from '@/shared/api/http'
import type {
  ContribuyenteDetalle,
  PadronDetalle,
} from '../types/contribuyente'

export async function obtenerContribuyente(
  id: number,
): Promise<ContribuyenteDetalle> {
  const respuesta = await api.get<{ data: ContribuyenteDetalle }>(
    `/contribuyentes/${id}`,
  )
  return respuesta.data
}

export async function obtenerPadronDetalle(
  id: number,
): Promise<PadronDetalle> {
  const respuesta = await api.get<{ data: PadronDetalle }>(
    `/padrones/${id}`,
  )
  return respuesta.data
}

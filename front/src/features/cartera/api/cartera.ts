import { api } from '@/shared/api/http';
import type {
  DetalleDeuda,
  FiltrosCartera,
  RespuestaCartera,
  ResumenCartera
} from '../types/cartera';


export function construirQuery(filtros: FiltrosCartera): string {
  const params = new URLSearchParams()

  for (const [key, value] of Object.entries(filtros)) {
    if (
      value === undefined ||
      value === null ||
      value === ''
    ) {
      continue
    }

    if (typeof value === 'boolean') {
      params.append(key, value ? '1' : '0')
    } else {
      params.append(key, String(value))
    }
  }

  return params.toString() ? `?${params.toString()}` : ''
}


export async function listarCartera(
  filtros: FiltrosCartera
): Promise<RespuestaCartera> {
  const query = construirQuery(filtros);
  return api.get<RespuestaCartera>(`/cartera${query}`);
}

export async function obtenerResumen(
  filtros: FiltrosCartera
): Promise<ResumenCartera> {
  const query = construirQuery(filtros);
  return api.get<ResumenCartera>(`/cartera/resumen${query}`);
}

export async function obtenerDetalleDeuda(
  id: number
): Promise<DetalleDeuda> {
  return api.get<DetalleDeuda>(`/cartera/${id}`)
}

export function confirmarPago(deudaId: number, revisionId: number) {
  return api.post<void>(`/cartera/${deudaId}/revisiones/${revisionId}/confirmar-pago`, {})
}

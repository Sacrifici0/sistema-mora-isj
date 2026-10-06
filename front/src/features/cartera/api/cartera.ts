import { api } from '@/shared/api/http';
import type {
  FiltrosCartera,
  RespuestaCartera,
  ResumenCartera
} from '../types/cartera';

export function construirQuery(filtros: FiltrosCartera): string {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(filtros)) {
    if (
      value === undefined ||
      value === null ||
      value === '' ||
      (typeof value === 'boolean' && !value)
    ) {
      continue;
    }
    if (typeof value === 'boolean') {
      params.append(key, value ? '1' : '0');
    } else {
      params.append(key, String(value));
    }
  }
  return params.toString() ? `?${params.toString()}` : '';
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

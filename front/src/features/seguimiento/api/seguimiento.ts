import { api } from '@/shared/api/http'
import type { Comparacion, Corte, Movimiento, Muestra, NuevaMuestra, PadronBusqueda, Periodicidad } from '../types/seguimiento'

export async function listarMuestras(): Promise<Muestra[]> {
  return (await api.get<{ data: Muestra[] }>('/muestras')).data
}

export async function obtenerMuestra(id: number): Promise<Muestra> {
  return (await api.get<{ data: Muestra }>(`/muestras/${id}`)).data
}

export async function crearMuestra(datos: NuevaMuestra): Promise<Muestra> {
  return (await api.post<{ data: Muestra }>('/muestras', datos)).data
}

export async function previsualizarRango(desde: string, hasta: string): Promise<number> {
  return (await api.get<{ padrones: number }>(`/muestras/previsualizar?desde=${desde}&hasta=${hasta}`)).padrones
}

export async function cambiarEstadoMuestra(id: number, estado: Muestra['estado']): Promise<Muestra> {
  return (await api.patch<{ data: Muestra }>(`/muestras/${id}/estado`, { estado })).data
}

export async function cambiarPeriodicidad(id: number, periodicidad_meses: Periodicidad): Promise<Muestra> {
  return (await api.patch<{ data: Muestra }>(`/muestras/${id}/periodicidad`, { periodicidad_meses })).data
}

export async function listarCortes(muestra: number): Promise<Corte[]> {
  return (await api.get<{ data: Corte[] }>(`/muestras/${muestra}/cortes`)).data
}

export function generarCorte(muestra: number): Promise<unknown> {
  return api.post(`/muestras/${muestra}/cortes`, {})
}

export function obtenerComparacion(muestra: number, desde: number, hasta: number, page: number, movimiento?: Movimiento, orden: 'cm' | 'variacion' = 'cm'): Promise<Comparacion> {
  const params = new URLSearchParams({ desde: String(desde), hasta: String(hasta), page: String(page), orden })
  if (movimiento) params.set('movimiento', movimiento)
  return api.get<Comparacion>(`/muestras/${muestra}/comparacion?${params}`)
}

export async function buscarPadrones(q: string): Promise<PadronBusqueda[]> {
  const params = new URLSearchParams({ q, per_page: '10' })
  return (await api.get<{ data: PadronBusqueda[] }>(`/padrones?${params}`)).data
}

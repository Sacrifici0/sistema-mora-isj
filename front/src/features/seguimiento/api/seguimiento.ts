import { api } from '@/shared/api/http'
import type { ConsultaCobros, Comparacion, Corte, Movimiento, Muestra, NuevaMuestra, PadronBusqueda, Periodicidad,PrevisualizacionCartera,PeriodosInstitucionales } from '../types/seguimiento'

export async function listarMuestras(): Promise<Muestra[]> {
  return (await api.get<{ data: Muestra[] }>('/muestras')).data
}

export async function obtenerMuestra(id: number): Promise<Muestra> {
  return (await api.get<{ data: Muestra }>(`/muestras/${id}`)).data
}

export async function crearMuestra(datos: NuevaMuestra): Promise<Muestra> {
  return (await api.post<{ data: Muestra }>('/muestras', datos)).data
}

export async function previsualizarCartera(): Promise<PrevisualizacionCartera> {
  return api.get<PrevisualizacionCartera>(
    '/muestras/previsualizar'
  )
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

export function buscarPadrones(q: string, conGestion: boolean | undefined, pagina: number, signal: AbortSignal) {
  const params = new URLSearchParams({ per_page: '10', page: String(pagina) })
  if (q) params.set('q', q)
  if (conGestion !== undefined) params.set('con_gestion', conGestion ? '1' : '0')
  return api.get<{ data: PadronBusqueda[]; meta: { current_page: number; last_page: number; total: number; from: number | null; to: number | null } }>(`/padrones?${params}`, { signal })
}

export async function obtenerCobrosPeriodo(
  muestra: number,
  desde: number,
  hasta: number
): Promise<{
  data: ConsultaCobros | null
  periodos_institucionales: PeriodosInstitucionales
}> {
  const params = new URLSearchParams({
    desde: String(desde),
    hasta: String(hasta),
  })

  return api.get<{
    data: ConsultaCobros | null
    periodos_institucionales: PeriodosInstitucionales
  }>(`/muestras/${muestra}/cobros?${params}`)
}

export async function solicitarCobrosPeriodo(muestra: number, desde: number, hasta: number): Promise<ConsultaCobros> {
  return (await api.post<{ data: ConsultaCobros }>(`/muestras/${muestra}/cobros`, { desde, hasta })).data
}

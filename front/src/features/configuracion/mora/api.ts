import { api } from '@/shared/api/http'

export type Limites = { temprana_hasta: number; inicial_hasta: number }
export type General = Limites & { version: number }
export type DatosClasificacion = {
  nombre: string
  descripcion: string | null
  pad_tipo: string
  modo_codigos: 'incluye' | 'excluye'
  codigos: string[]
  estado: 'activo' | 'inactivo'
  configuracion: Limites | null
}
export type Clasificacion = Omit<DatosClasificacion, 'pad_tipo' | 'modo_codigos' | 'codigos'> & {
  id: number
  codigo: string | null
  version: number
  pad_tipo: string | null
  modo_codigos: 'incluye' | 'excluye' | null
  codigos: string[] | null
}
export type Listado = { data: Clasificacion[]; meta: { current_page: number; last_page: number; total: number; from: number | null; to: number | null } }
const base = '/configuracion/clasificaciones-mora'
export const listar = (pagina: number, signal?: AbortSignal) => api.get<Listado>(`${base}?page=${pagina}`, { signal })
export const obtener = async (id: number, signal?: AbortSignal) => (await api.get<{ data: Clasificacion }>(`${base}/${id}`, { signal })).data
export const obtenerGeneral = async (signal?: AbortSignal) => (await api.get<{ data: General }>('/configuracion/mora-general', { signal })).data
export const crear = async (datos: DatosClasificacion) => (await api.post<{ data: Clasificacion }>(base, datos)).data
export const actualizar = async (id: number, datos: DatosClasificacion, version: number) => (await api.put<{ data: Clasificacion }>(`${base}/${id}`, { ...datos, version })).data
export const cambiarEstado = async (clase: Clasificacion) => (await api.patch<{ data: Clasificacion }>(`${base}/${clase.id}/estado`, {
  estado: clase.estado === 'activo' ? 'inactivo' : 'activo', version: clase.version,
})).data
export const guardarGeneral = async (limites: Limites, version: number) => (await api.put<{ data: General }>('/configuracion/mora-general', { ...limites, version })).data

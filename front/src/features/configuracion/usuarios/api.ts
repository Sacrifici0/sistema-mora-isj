import { api } from '@/shared/api/http'

export type RolUsuario = { id: number; nombre: string; descripcion?: string }
export type CuentaUsuario = {
  id: number; nombre: string; email: string; estado: 'activo' | 'inactivo'
  debe_cambiar_password: boolean; ultimo_acceso: string | null; roles: RolUsuario[]
}
export type ListadoUsuarios = {
  data: CuentaUsuario[]
  meta: { current_page: number; last_page: number; total: number; from: number | null; to: number | null }
}
export type FiltrosUsuarios = { q: string; estado: string; rol_id: string; page: number }
export type DatosUsuario = { nombre: string; email: string; roles: number[]; password?: string }
const base = '/configuracion/usuarios'

export function listarUsuarios(filtros: FiltrosUsuarios, signal: AbortSignal) {
  const params = new URLSearchParams({ page: String(filtros.page), per_page: '25' })
  for (const campo of ['q', 'estado', 'rol_id'] as const) if (filtros[campo]) params.set(campo, filtros[campo])
  return api.get<ListadoUsuarios>(`${base}?${params}`, { signal })
}
export async function obtenerUsuario(id: number, signal: AbortSignal) {
  return (await api.get<{ data: CuentaUsuario }>(`${base}/${id}`, { signal })).data
}
export async function listarRoles(signal: AbortSignal) {
  return (await api.get<{ data: RolUsuario[] }>(`${base}/roles`, { signal })).data
}
export async function guardarUsuario(id: number | null, datos: DatosUsuario) {
  return (id === null ? await api.post<{ data: CuentaUsuario }>(base, datos)
    : await api.put<{ data: CuentaUsuario }>(`${base}/${id}`, datos)).data
}
export async function cambiarEstado(id: number, estado: CuentaUsuario['estado']) {
  return (await api.patch<{ data: CuentaUsuario }>(`${base}/${id}/estado`, { estado })).data
}
export async function restablecerPassword(id: number, password: string) {
  return (await api.put<{ data: CuentaUsuario }>(`${base}/${id}/password`, { password })).data
}

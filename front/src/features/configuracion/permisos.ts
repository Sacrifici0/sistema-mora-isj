import { puedeAcceder } from '../../shared/auth/accesos.ts'

export const pestanasConfiguracion = [
  { valor: 'clasificaciones-mora', nombre: 'Clasificaciones de mora', permiso: 'administrar_clasificaciones_mora' },
  { valor: 'tipos-accion', nombre: 'Tipos de acción', permiso: 'administrar_tipos_accion' },
  { valor: 'canales', nombre: 'Canales', permiso: 'administrar_canales' },
  { valor: 'usuarios', nombre: 'Usuarios', permiso: 'administrar_usuarios' },
  { valor: 'roles-permisos', nombre: 'Roles y permisos', permiso: 'administrar_roles_permisos' },
  { valor: 'sincronizacion', nombre: 'Sincronización', permiso: 'administrar_sincronizacion' },
  { valor: 'seguimiento-cobros', nombre: 'Seguimiento de cobros', permiso: 'administrar_seguimiento_cobros' }
  
] as const

export function configuracionesPermitidas(permisos: readonly string[], roles: readonly string[] = []) {
  return pestanasConfiguracion.filter(pestana => puedeAcceder({ permisos, roles }, `/configuracion/${pestana.valor}`))
}

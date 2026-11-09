export const pestanasConfiguracion = [
  { valor: 'clasificaciones-mora', nombre: 'Clasificaciones de mora', permiso: 'administrar_clasificaciones_mora' },
  { valor: 'tipos-accion', nombre: 'Tipos de acción', permiso: 'administrar_tipos_accion' },
  { valor: 'usuarios', nombre: 'Usuarios', permiso: 'administrar_usuarios' },
  { valor: 'roles-permisos', nombre: 'Roles y permisos', permiso: 'administrar_roles_permisos' },
] as const

export function configuracionesPermitidas(permisos: readonly string[], roles: readonly string[] = []) {
  return pestanasConfiguracion.filter(pestana => pestana.valor === 'usuarios' || pestana.valor === 'roles-permisos'
    ? roles.includes('ADMINISTRADOR') : permisos.includes(pestana.permiso))
}

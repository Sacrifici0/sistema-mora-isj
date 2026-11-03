export const pestanasConfiguracion = [
  { valor: 'clasificaciones-mora', nombre: 'Clasificaciones de mora', permiso: 'administrar_clasificaciones_mora' },
  { valor: 'tipos-accion', nombre: 'Tipos de acción', permiso: 'administrar_tipos_accion' },
] as const

export function configuracionesPermitidas(permisos: readonly string[]) {
  return pestanasConfiguracion.filter(pestana => permisos.includes(pestana.permiso))
}

type PerfilAcceso = { roles: readonly string[]; permisos: readonly string[] }

export const permisosConfiguracion: Record<string, string> = {
  'clasificaciones-mora': 'administrar_clasificaciones_mora',
  'tipos-accion': 'administrar_tipos_accion',
  canales: 'administrar_canales',
    'seguimiento-cobros': 'administrar_seguimiento_cobros',

}

export function puedeAcceder(perfil: PerfilAcceso, ruta: string): boolean {
  const segmentos = ruta.split('/').filter(Boolean)
  const seccion = segmentos[0]
  if (seccion === 'configuracion') {
    const pestaña = segmentos[1]
    if (!pestaña) return perfil.roles.includes('ADMINISTRADOR') || Object.values(permisosConfiguracion).some(p => perfil.permisos.includes(p))
    if (pestaña === 'usuarios' || pestaña === 'roles-permisos' || pestaña === 'sincronizacion') return perfil.roles.includes('ADMINISTRADOR')
    return Boolean(permisosConfiguracion[pestaña] && perfil.permisos.includes(permisosConfiguracion[pestaña]))
  }
  const permisos: Record<string, string> = {
    cartera: 'ver_cartera', contribuyentes: 'ver_cartera', gestiones: 'ver_cartera',
    auditoria: 'ver_auditoria', sincronizacion: 'ver_sincronizacion',
    seguimiento: 'ver_seguimiento',
  }
  return Boolean(seccion && permisos[seccion] && perfil.permisos.includes(permisos[seccion]))
}

export function destinoInicial(perfil: PerfilAcceso): string {
  return ['/cartera', '/gestiones', '/seguimiento', '/auditoria', '/sincronizacion', '/configuracion']
    .find(ruta => puedeAcceder(perfil, ruta)) ?? '/sin-accesos'
}

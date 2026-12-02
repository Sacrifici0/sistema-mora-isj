export type RolMatriz = { id: number; nombre: string; protegido: boolean; permisos: string[] }
export type MatrizPermisos = {
  version: string
  roles: RolMatriz[]
  permisos: { nombre: string; descripcion: string; protegido: boolean }[]
}

export function datosGuardado(matriz: MatrizPermisos, seleccion: Record<number, string[]>) {
  const editables = new Set(matriz.permisos.filter(p => !p.protegido).map(p => p.nombre))
  return {
    version: matriz.version,
    roles: matriz.roles.filter(rol => !rol.protegido).map(rol => ({
      id: rol.id, permisos: [...new Set(seleccion[rol.id] ?? rol.permisos)].filter(p => editables.has(p)).sort((a, b) => (a < b ? -1 : a > b ? 1 : 0)),
    })),
  }
}

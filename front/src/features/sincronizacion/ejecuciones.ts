export type ResultadoOrigen = {
  evaluacion_ausencias?: string
  estado: string
  recibidas?: number
  total?: number | null
  error?: string | null
  resumen?: {
    recibidas: number
    revisadas?: number
    procesadas: number
    creadas: number
    actualizadas: number
    sin_cambios: number
    con_incidencias: number
  }
}

export type Ejecucion = {
  disparo: 'manual' | 'mensual' | 'reintento'
  periodo: string | null
  programada_para: string | null
  procesamiento_inicio: string | null
  reintento_de_id: number | null
  responsable: string
  id: number
  version: number
  estado: string
  origenes: Record<string, ResultadoOrigen>
  mensaje: string
  fecha_inicio: string
  fecha_fin: string | null
  parcial: boolean
  limite_por_origen: number | null
}

/** Un GET de recuperación puede llegar después de un evento más reciente. */
export function combinarEjecuciones(actuales: Ejecucion[], recibidas: Ejecucion[]): Ejecucion[] {
  const porId = new Map(actuales.map((fila) => [fila.id, fila]))
  for (const fila of recibidas) {
    const anterior = porId.get(fila.id)
    if (!anterior || fila.version > anterior.version) porId.set(fila.id, fila)
  }
  return [...porId.values()].sort((a, b) => b.id - a.id).slice(0, 20)
}

export const enCurso = (fila: Ejecucion) => ['en_cola', 'en_curso', 'deteniendo'].includes(fila.estado)

export const estadosImportacion: Record<string, string> = {
  deteniendo: 'Deteniendo…', cancelada: 'Cancelada',
  en_cola: 'En cola', en_curso: 'En curso', pendiente: 'Pendiente', consultando: 'Consultando',
  procesando: 'Procesando', ok: 'Completada', con_incidencias: 'Con incidencias', error: 'Error',
}

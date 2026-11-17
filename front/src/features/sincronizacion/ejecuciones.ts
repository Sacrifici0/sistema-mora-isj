import { fechaVisible } from '../../shared/lib/fecha.ts'
import { formatearEntero } from '../../shared/lib/formato.ts'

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
    /** Cambios de la API durante la consulta (por ejemplo, el total entre páginas). */
    avisos?: string[]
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
  fecha_desde?: string | null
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

/** Texto corto de los parámetros de una ejecución, o null si fue completa. */
export function parametrosEjecucion(fila: Pick<Ejecucion, 'limite_por_origen' | 'fecha_desde'>) {
  const partes = [
    fila.limite_por_origen !== null && `Hasta ${formatearEntero(fila.limite_por_origen)} por origen`,
    fila.fecha_desde && `Primer vencimiento desde ${fechaVisible(fila.fecha_desde)}`,
  ].filter(Boolean)
  return partes.length ? partes.join(' · ') : null
}

export const enCurso = (fila: Ejecucion) => ['en_cola', 'en_curso', 'deteniendo'].includes(fila.estado)

export const estadosImportacion: Record<string, string> = {
  deteniendo: 'Deteniendo…', cancelada: 'Cancelada',
  en_cola: 'En cola', en_curso: 'En curso', pendiente: 'Pendiente', consultando: 'Consultando',
  procesando: 'Procesando', ok: 'Completada', con_incidencias: 'Con incidencias', error: 'Error',
}

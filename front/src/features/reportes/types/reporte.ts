export type TipoReporte =
  | 'cartera'
  | 'gestiones'
  | 'seguimiento'

export type EstadoReporte =
  | 'pendiente'
  | 'procesando'
  | 'completado'
  | 'fallido'
  | 'expirado'

export type ParametrosReporte = Record<
  string,
  string | number | boolean | null | undefined
>

export type Reporte = {
  id: number
  usuario_id: number | null
  tipo: TipoReporte
  parametros: ParametrosReporte
  estado: EstadoReporte
  nombre_archivo?: string | null
  cantidad_registros?: number | null
  iniciado_en?: string | null
  finalizado_en?: string | null
  expira_en?: string | null
  error?: string | null
  created_at: string
  updated_at: string
}

export type SolicitudReporte = {
  tipo: TipoReporte
  parametros: ParametrosReporte
}

export type RespuestaReportes = {
  data: Reporte[]
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export function reporteEnCurso(
  reporte: Reporte
): boolean {
  return (
    reporte.estado === 'pendiente' ||
    reporte.estado === 'procesando'
  )
}

export function reporteDisponible(
  reporte: Reporte
): boolean {
  return (
    reporte.estado === 'completado' &&
    !!reporte.expira_en &&
    new Date(reporte.expira_en).getTime() > Date.now()
  )
}
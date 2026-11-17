import type { MetaPaginacion } from '@/features/cartera/types/cartera'
import type { Referencia } from '@/features/gestiones/types/gestiones'

export type ResultadoAuditoria = 'EXITOSA' | 'FALLIDA'

/** Lo calcula la API: advertencia es una operación exitosa pero parcial o con incidencias. */
export type NivelAuditoria = 'exito' | 'advertencia' | 'peligro'

export type RegistroAuditoria = {
  id: number
  fecha_hora: string
  usuario: Referencia | null
  tipo_operacion: string
  entidad: string
  entidad_id: number | null
  accion: string | null
  resultado: ResultadoAuditoria
  nivel: NivelAuditoria
  fuente: string | null
}

export type DetalleAuditoria = RegistroAuditoria & {
  valores_antes: Record<string, unknown> | null
  valores_despues: Record<string, unknown> | null
}

/** Estado de la URL. Vacío es "todos"; fechas en aaaa-mm-dd, como las espera la API. */
export type FiltrosAuditoria = {
  q: string
  desde: string
  hasta: string
  user_id: string
  entidad: string
  tipo_operacion: string
  resultado: string
  page: number
}

export type OpcionesFiltrosAuditoria = {
  usuarios: Referencia[]
  entidades: string[]
  tipos_operacion: string[]
  resultados: ResultadoAuditoria[]
}

export type RespuestaAuditoria = { data: RegistroAuditoria[]; meta: MetaPaginacion }

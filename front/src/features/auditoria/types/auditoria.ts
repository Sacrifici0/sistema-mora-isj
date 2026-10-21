import type { MetaPaginacion } from '@/features/cartera/types/cartera'
import type { Referencia } from '@/features/gestiones/types/gestiones'

export type ResultadoAuditoria = 'EXITOSA' | 'FALLIDA'

export type RegistroAuditoria = {
  id: number
  fecha_hora: string
  usuario: Referencia | null
  tipo_operacion: string
  entidad: string
  entidad_id: number | null
  accion: string | null
  resultado: ResultadoAuditoria
  fuente: string | null
}

export type DetalleAuditoria = RegistroAuditoria & {
  valores_antes: Record<string, unknown> | null
  valores_despues: Record<string, unknown> | null
  ip: string | null
}

/** Fechas en aaaa-mm-dd, como las espera la API. */
export type FiltrosAuditoria = {
  desde?: string
  hasta?: string
  user_id?: number
  entidad?: string
  tipo_operacion?: string
  resultado?: ResultadoAuditoria
  page?: number
  per_page?: number
}

export type OpcionesFiltrosAuditoria = {
  usuarios: Referencia[]
  entidades: string[]
  tipos_operacion: string[]
  resultados: ResultadoAuditoria[]
}

export type RespuestaAuditoria = { data: RegistroAuditoria[]; meta: MetaPaginacion }

import type { MetaPaginacion } from '@/features/cartera/types/cartera'
import type { Referencia } from '@/features/gestiones/types/gestiones'

export type EstadoSincronizacion = 'en_curso' | 'ok' | 'parcial' | 'error' | 'interrumpida'

export type TipoSincronizacion = 'prueba' | 'completa'

export type Sincronizacion = {
  id: number
  ejecucion_id: string | null
  tipo: TipoSincronizacion
  disparo: 'manual' | 'automatico'
  usuario: Referencia | null
  origen: string | null
  endpoint: string | null
  estado: EstadoSincronizacion
  fecha_inicio: string
  fecha_fin: string | null
  cantidad_registros: number
  cantidad_errores: number
  cantidad_creados: number
  cantidad_actualizados: number
  cantidad_sin_cambios: number
  cantidad_duplicados: number
  cantidad_ausentes: number
  detalle_error: string | null
}

export type ResumenEjecucion = {
  ejecucion_id: string
  fecha_inicio: string | null
  fecha_fin: string | null
  estado: EstadoSincronizacion
  cantidad_registros: number
  cantidad_errores: number
  endpoints: number
}

export type EndpointSincronizado = {
  endpoint: string
  nombre: string
  origen: string
  ultima: Sincronizacion | null
}

export type EstadoGeneral = {
  en_curso: { ejecucion_id: string; fecha_inicio: string; endpoints: Sincronizacion[] } | null
  ultima_ejecucion: ResumenEjecucion | null
  ultima_exitosa: Sincronizacion | null
  automatica: boolean
  proxima_programada: string | null
  por_endpoint: EndpointSincronizado[]
}

/** Fechas en aaaa-mm-dd, como las espera la API. */
export type FiltrosSincronizacion = {
  estado?: EstadoSincronizacion
  origen?: string
  tipo?: TipoSincronizacion
  desde?: string
  hasta?: string
  page?: number
  per_page?: number
}

export type ErrorSincronizacion = {
  id: number
  tipo: 'registro' | 'pagina' | 'duplicado' | 'conexion'
  clave: string | null
  pagina: number | null
  mensaje: string
  created_at: string | null
}

export type DetalleSincronizacion = {
  data: Sincronizacion
  errores: { data: ErrorSincronizacion[]; total: number; current_page: number; last_page: number }
}

export type RespuestaHistorial = { data: Sincronizacion[]; meta: MetaPaginacion }

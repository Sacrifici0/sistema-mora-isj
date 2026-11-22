import { api } from '@/shared/api/http'

export type Cobro = {
  id: number
  cm: string
  numero_cobro: string
  fecha_cobro: string
  hora_cobro: string | null
  importe_informado: string | null
  /** Factura cancelada por pago (MOTIVO_ANULACION = PAGO); otro motivo no es un pago. */
  es_pago: boolean
  motivo_anulacion: string | null
  fuente: { id: number; nombre: string }
  padron_id: number | null
  deuda_id: number | null
  contribuyente: { id: number; nombre: string | null } | null
}

export type DetalleCobro = Cobro & {
  numero_padron: string | null
  incidencias: string[]
  otros_padrones: number
  gestiones: { id: number; fecha_hora: string; estado: string; respuesta: string | null; tipo_accion: string | null; anterior_al_cobro: boolean }[]
}

export type ListadoCobros = {
  data: Cobro[]
  meta: { current_page: number; last_page: number; total: number; from: number | null; to: number | null }
  importe_total: string
  fuentes: { id: number; nombre: string }[]
}

/** Estado de la vista en la URL; '' es sin filtro. Fechas en aaaa-mm-dd, como las espera la API. */
export type FiltrosCobros = {
  q: string
  fuente_id: string
  estado: string
  desde: string
  hasta: string
  orden: string
  direccion: string
  page: number
}

export function listarCobros(filtros: FiltrosCobros, signal?: AbortSignal): Promise<ListadoCobros> {
  const params = new URLSearchParams()
  for (const [clave, valor] of Object.entries(filtros)) {
    if (valor !== '' && valor !== undefined) params.set(clave, String(valor))
  }
  return api.get<ListadoCobros>(`/cobros?${params}`, { signal })
}

export function obtenerCobro(id: number): Promise<DetalleCobro> {
  return api.get<DetalleCobro>(`/cobros/${id}`)
}

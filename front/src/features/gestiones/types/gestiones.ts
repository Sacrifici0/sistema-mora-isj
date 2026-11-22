import type { MetaPaginacion } from '@/features/cartera/types/cartera'

export type Referencia = { id: number; nombre: string }

export type Gestion = {
  id: number
  fecha_hora: string
  estado: string
  resultado: string | null
  hubo_respuesta: boolean
  respuesta: string | null
  descripcion: string | null
  cantidad_revisiones?: number
  tipo_accion: Referencia | null
  canal: Referencia | null
  usuario: Referencia | null
  deuda: {
    id: number
    numero_padron: string | null
    cm: string | null
    contribuyente: {
      id: number
      nombre: string
      documento: string | null
    } | null
  }
}

export type RevisionGestion = {
  id: number
  fecha_hora: string
  resultado: 'VALIDADA' | 'OBSERVADA' | string
  observacion: string | null
  usuario: Referencia | null
}

export type DetalleGestion = Gestion & {
  descripcion: string | null
  contacto: { id: number; tipo: string; valor: string } | null
  revisiones: RevisionGestion[]
  /** Primer cobro vigente del padrón posterior a la gestión: evidencia de que terminó en pago. */
  cobro_relacionado: { id: number; fecha_cobro: string; importe_informado: string | null } | null
}

/** Estado de la vista en la URL; '' es sin filtro. Fechas en aaaa-mm-dd, como las espera la API. */
export type FiltrosGestiones = {
  q: string
  desde: string
  hasta: string
  user_id: string
  tipo_accion_id: string
  canal_id: string
  estado: string
  page: number
}

export type OpcionesFiltrosGestiones = {
  usuarios: Referencia[]
  tipos_accion: Referencia[]
  canales: Referencia[]
  estados: string[]
}

export type RespuestaGestiones = { data: Gestion[]; meta: MetaPaginacion }

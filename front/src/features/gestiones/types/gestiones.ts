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
export type EstadoCobrosGestion =
  | 'PAGO_POSTERIOR'
  | 'HORARIO_INDETERMINADO'
  | 'COBRO_INFORMADO'
  | 'SIN_COBROS'

export type CobroGestion = {
  cm: string
  numero_cobro: string
  fecha_cobro: string
  hora_cobro: string | null
  importe_informado: string | null
  motivo_anulacion: string | null
}

export type RespuestaCobrosGestion = {
  gestion_id: number
  cm: string
  fuente: string
  desde: string
  hasta: string

  periodo_seguimiento: {
    cantidad: number
    unidad: 'dias' | 'semanas' | 'meses'
    version: number
  }

  fecha_limite: string
  consultado_en: string
  estado: EstadoCobrosGestion
  hay_pago_posterior: boolean
  cobros: CobroGestion[]
}
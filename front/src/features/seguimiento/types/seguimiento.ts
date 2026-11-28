export type EstadoGeneracion =
  | 'pendiente'
  | 'procesando'
  | 'completada'
  | 'fallida'

export type Muestra = {
  id: number
  nombre: string
  descripcion: string | null

  criterio:
    | { tipo: 'individual'; padron_ids?: number[] }
    | { tipo: 'cartera' }
    | { tipo: 'rango'; desde: string; hasta: string }

  estado: 'activa' | 'archivada'

  estado_generacion: EstadoGeneracion
  capturada_en: string | null
  generacion_iniciada_en: string | null
  generacion_finalizada_en: string | null
  error_generacion: string | null
  estado_generacion_corte: EstadoGeneracion | null
  corte_solicitado_en: string | null
  error_generacion_corte: string | null

  periodicidad_meses: Periodicidad
  padrones_count: number
  cortes_count: number
  ultimo_corte: string | null
  creador: { id: number; name: string } | null
}

export type Periodicidad = 1 | 4

export type Indicadores = {
  padrones: number
  observados: number
  no_observados: number
  sin_referencia: number
  pagos_confirmados: number
  en_revision: number
  deuda_informada: string | null
  sin_importe: number
  segmentos: { temprana: number; inicial: number; tardia: number; sin_segmento: number }
}

export type ReferenciaInstitucional = {
  id: number
  fuente_id: number
  fecha_inicio: string
  fecha_fin?: string | null
}
export type Corte = {
  id: number
  fecha_corte: string
  fecha_programada: string | null
  tipo: 'automatico' | 'manual'
  usuario: string | null
  generado_en: string
  sincronizacion_en_curso: boolean
  importaciones: ReferenciaInstitucional[]
  indicadores: Indicadores | null
}

export type Movimiento = 'bajo' | 'subio' | 'sin_cambios' | 'dejo_de_observarse' | 'reaparecio' | 'sin_dato'

export type FilaDetalle = {
  estado_desde: string
  estado_hasta: string
  estado_deuda_desde: string | null
  estado_deuda_hasta: string | null
  revision_desde: boolean | null
  revision_hasta: boolean | null
  confirmacion_desde: ConfirmacionCorte | null
  confirmacion_hasta: ConfirmacionCorte | null
  padron_id: number
  cm: string
  contribuyente_id: number | null
  contribuyente: string | null
  importe_desde: string | null
  importe_hasta: string | null
  dias_desde: number | null
  dias_hasta: number | null
  nivel_desde: number | null
  nivel_hasta: number | null
  movimiento: Movimiento
}

export type ConfirmacionCorte = {
  id: number
  usuario_id: number
  usuario_nombre: string
  confirmada_en: string
  observacion_cobro_id: number
  observaciones: string
}

export type Comparacion = {
  desde: { id: number; fecha_corte: string; indicadores: Indicadores | null }
  hasta: { id: number; fecha_corte: string; indicadores: Indicadores | null }
  diferencia_deuda: string | null
  padrones_comparables: number
  deuda_comparable_desde: string | null
  deuda_comparable_hasta: string | null
  movimientos: { gestionados: Record<Movimiento, number>; no_gestionados: Record<Movimiento, number> }
  transiciones: { desde: number | null; hasta: number | null; padrones: number }[]
  gestiones: { total: number; con_respuesta: number; padrones: number; por_tipo: { nombre: string; total: number; con_respuesta: number }[] }
  efectividad: { nombre: string; padrones: number; bajo: number; subio: number; variacion_deuda: string | null }[]
  avisos: string[]
  detalle: { data: FilaDetalle[]; current_page: number; last_page: number; total: number; from: number | null; to: number | null }
}

export type NuevaMuestra =
  | {
      nombre: string
      descripcion?: string
      periodicidad_meses: Periodicidad
      tipo: 'individual'
      padron_ids: number[]
    }
  | {
      nombre: string
      descripcion?: string
      periodicidad_meses: Periodicidad
      tipo: 'cartera'
    }

export type PadronBusqueda = { id: number; cm: string; contribuyente?: { nombre: string | null } | null }
export type PrevisualizacionCartera = {
  padrones: number
  importe_vencido: string | null
}

export type GrupoCobros = {
  padrones: number
  gestiones: number
  pago_informado: number
  otra_anulacion: number
  indeterminado: number
  sin_cobros_informados: number
  sin_informacion_confiable: number
  pagos_posteriores: number
  pagos_anteriores: number
  orden_indeterminado: number
  porcentaje_pago_informado: number | null
  padrones_evaluables: number
  padrones_no_evaluables: number
}

export type ConsultaCobros = {
  id: number
  corte_desde_id: number
  corte_hasta_id: number
  estado: EstadoGeneracion
  fecha_desde: string
  fecha_hasta_exclusiva: string
  solicitada_en: string | null
  iniciada_en: string | null
  finalizada_en: string | null
  error: string | null
  cobertura_completa: boolean
  version_criterio_temporal: number
  periodos_institucionales: PeriodosInstitucionales
  importaciones: { id: number; fuente: string; estado: string; provisional: boolean; resumen: Record<string, number> | null; fecha_inicio: string; fecha_fin: string | null }[]
  indicadores: { totales: GrupoCobros; gestionados: GrupoCobros; no_gestionados: GrupoCobros } | null
}

export type EstadoPeriodoInstitucional =
  | 'disponible'
  | 'sin_referencia'
  | 'sin_nueva_importacion'
  | 'periodo_invalido'

export type PeriodoInstitucional = {
  fuente_id: number
  importacion_desde_id: number | null
  importacion_hasta_id: number | null
  estado: EstadoPeriodoInstitucional
  inicio: string | null
  fin: string | null
  fecha_desde: string | null
  fecha_hasta_exclusiva: string | null
}

export type PeriodosInstitucionales = Record<
  string,
  PeriodoInstitucional
>
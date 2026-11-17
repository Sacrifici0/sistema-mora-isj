export type Muestra = {
  id: number
  nombre: string
  descripcion: string | null
  criterio: { tipo: 'individual' } | { tipo: 'rango'; desde: string; hasta: string }
  estado: 'activa' | 'archivada'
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

export type Corte = {
  id: number
  fecha_corte: string
  tipo: 'automatico' | 'manual'
  usuario: string | null
  generado_en: string
  sincronizacion_en_curso: boolean
  importaciones: { id: number; fuente_id: number; fecha_inicio: string }[]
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
  movimientos: { gestionados: Record<Movimiento, number>; no_gestionados: Record<Movimiento, number> }
  transiciones: { desde: number | null; hasta: number | null; padrones: number }[]
  gestiones: { total: number; con_respuesta: number; padrones: number; por_tipo: { nombre: string; total: number; con_respuesta: number }[] }
  efectividad: { nombre: string; padrones: number; bajo: number; subio: number; variacion_deuda: string | null }[]
  cobros: { total: number; padrones: number; importe_informado: string | null }
  avisos: string[]
  detalle: { data: FilaDetalle[]; current_page: number; last_page: number; total: number; from: number | null; to: number | null }
}

export type NuevaMuestra =
  | { nombre: string; descripcion?: string; periodicidad_meses: Periodicidad; tipo: 'individual'; padron_ids: number[] }
  | { nombre: string; descripcion?: string; periodicidad_meses: Periodicidad; tipo: 'rango'; desde: string; hasta: string }

export type PadronBusqueda = { id: number; cm: string; contribuyente?: { nombre: string | null } | null }

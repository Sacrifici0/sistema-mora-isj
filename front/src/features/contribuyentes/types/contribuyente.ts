export type PadronContribuyente = {
  id: number
  cm: string
  pad_tipo: string | null
  estado: string | null
}

export type ContribuyenteDetalle = {
  id: number
  codigo: string
  nombre: string
  tipo_persona: string | null
  documento: string | null
  estado: string | null
  padrones: PadronContribuyente[]
}

export type DeudaPadron = {
  id: number
  estado: string | null
  importe_total: number
  importe_vencido: number
  dias_mora: number | null
  fecha_primera_vencida: string | null
  tributo: string | null
  fuente: string | null
  rango_mora: string | null
}

export type PadronDetalle = {
  id: number
  cm: string
  pad_tipo: string | null
  estado: string | null
  deudas: DeudaPadron[]
}

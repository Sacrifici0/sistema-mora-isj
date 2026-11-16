import type { ClasificacionDeudor, SegmentoCalculado } from '@/features/cartera/types/cartera'
import type { DatosDeudaInformada, DireccionInformada } from '@/features/cartera/components/DatosPendientes'

export type PadronContribuyente = {
  id: number
  cm: string
  pad_tipo: string | null
  estado: string | null
}

export type ContribuyenteDetalle = {
  id: number
  codigo: string | null
  nombre: string | null
  tipo_persona: string | null
  documento: string | null
  estado: string | null
  padrones: PadronContribuyente[]
}

export type DeudaPadron = DatosDeudaInformada & {
  segmentos_mora: SegmentoCalculado[]
  id: number
  estado: string | null
  importe_total: string | null
  importe_vencido: string | null
  tributos_informados: string | null
  clasificaciones_deudor: ClasificacionDeudor[]
  institucional: boolean
  actualizado_institucional_en: string | null
  dias_mora: number | null
  fecha_primera_vencida: string | null
  tributo: string | null
  fuente: string | null
  rango_mora: string | null
}

export type PadronDetalle = DireccionInformada & {
  numero_padron: string | null
  matricula: string | null
  id: number
  cm: string
  pad_tipo: string | null
  estado: string | null
  deudas: DeudaPadron[]
}

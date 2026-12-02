import { api } from '@/shared/api/http'

export interface FiltrosFacturas {
  origen: string
  estado?: string
  vencida?: boolean
  incluir_convenios?: boolean
}

export interface RespuestaFacturas {
  data: {
    factura_id: string
    cm: number
    tributo: string
    anio: number
    cuota: number
    total_cuotas: number
    monto: string
    moneda: string | null
    estado: string
    vencida: boolean | null
    fecha_vencimiento: string | null
    periodo_desde: string | null
    periodo_hasta: string | null
  }[]
  meta: { total: number }
}

export function listarFacturas(cm: string, filtros: FiltrosFacturas, signal?: AbortSignal) {
  const query = new URLSearchParams({ cm })
  for (const [clave, valor] of Object.entries(filtros)) {
    if (valor !== undefined) query.set(clave, String(valor))
  }
  return api.get<RespuestaFacturas>(`/facturas?${query}`, { signal })
}

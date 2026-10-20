export type EstadoTipoAccion = 'activo' | 'inactivo'

export type CanalResumen = {
  id: number
  nombre: string
}

export type SegmentoTipoAccion = {
  rango_mora_id: number
  nombre: string | null
  canal: CanalResumen | null
}

export type TipoAccion = {
  id: number
  nombre: string
  descripcion: string | null
  estado: EstadoTipoAccion
  cantidad_acciones: number
  segmentos: SegmentoTipoAccion[]
}

export type Segmento = {
  id: number
  nombre: string
  nivel: number
  dia_desde: number
  dia_hasta: number | null
}

export type CatalogosTipoAccion = {
  segmentos: Segmento[]
  canales: CanalResumen[]
}

export type DatosTipoAccion = {
  nombre: string
  descripcion: string | null
  estado?: EstadoTipoAccion
}

export type ConfiguracionSegmento = {
  rango_mora_id: number
  canal_id: number | null
}

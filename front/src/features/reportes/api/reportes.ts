import { api } from '@/shared/api/http'

import type {
  Reporte,
  RespuestaReportes,
  SolicitudReporte,
} from '../types/reporte'

export async function listarReportes(
  page = 1,
  signal?: AbortSignal,
): Promise<RespuestaReportes> {
  return api.get<RespuestaReportes>(
    `/reportes?page=${page}`,
    { signal },
  )
}

export async function solicitarReporte(
  solicitud: SolicitudReporte,
): Promise<Reporte> {
  return api.post<Reporte>(
    '/reportes',
    solicitud,
  )
}

export async function obtenerReporte(
  id: number,
  signal?: AbortSignal,
): Promise<Reporte> {
  return api.get<Reporte>(
    `/reportes/${id}`,
    { signal },
  )
}

export async function descargarReporte(
  reporte: Reporte,
  signal?: AbortSignal,
): Promise<void> {
  const archivo = await api.descargar(
    `/reportes/${reporte.id}/descargar`,
    { signal },
  )

  if (signal?.aborted) return
  guardarDescarga(archivo, reporte.nombre_archivo ?? 'Reporte.xlsx')
}

export function guardarDescarga(archivo: Blob, nombre: string) {
  const url = URL.createObjectURL(archivo)

  const enlace = document.createElement('a')

  enlace.href = url
  enlace.download = nombre

  document.body.appendChild(enlace)

  try {
    enlace.click()
  } finally {
    enlace.remove()

    window.setTimeout(() => {
      URL.revokeObjectURL(url)
    }, 1000)
  }
}

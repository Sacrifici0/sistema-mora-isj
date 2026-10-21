import { useEffect, useState } from 'react'
import type { MetaPaginacion } from '@/features/cartera/types/cartera'
import type { FiltrosAuditoria, OpcionesFiltrosAuditoria, RegistroAuditoria } from '../types/auditoria'
import { listarAuditoria, obtenerOpcionesAuditoria } from './auditoria'

export function useAuditoria(filtros: FiltrosAuditoria) {
  const [filas, setFilas] = useState<RegistroAuditoria[]>([])
  const [meta, setMeta] = useState<MetaPaginacion | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()

  const clave = JSON.stringify(filtros)

  useEffect(() => {
    let vigente = true
    setCargando(true)
    setError(undefined)

    listarAuditoria(filtros)
      .then((respuesta) => {
        if (!vigente) return
        setFilas(respuesta.data)
        setMeta(respuesta.meta)
      })
      .catch((e: unknown) => {
        if (!vigente) return
        setError(e instanceof Error ? e.message : 'No se pudo cargar la bitácora de auditoría.')
      })
      .finally(() => {
        if (vigente) setCargando(false)
      })

    return () => {
      vigente = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave])

  return { filas, meta, cargando, error }
}

/** Las opciones no dependen de los filtros: se piden una sola vez. */
export function useOpcionesAuditoria() {
  const [opciones, setOpciones] = useState<OpcionesFiltrosAuditoria | null>(null)

  useEffect(() => {
    let vigente = true
    obtenerOpcionesAuditoria().then(
      (datos) => {
        if (vigente) setOpciones(datos)
      },
      () => {
        // Sin opciones el menú muestra solo "Todos"; el error de la lista ya se informa aparte.
      }
    )
    return () => {
      vigente = false
    }
  }, [])

  return opciones
}

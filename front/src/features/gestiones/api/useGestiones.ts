import { useCallback, useEffect, useState } from 'react'
import type { MetaPaginacion } from '@/features/cartera/types/cartera'
import type { FiltrosGestiones, Gestion, OpcionesFiltrosGestiones } from '../types/gestiones'
import { listarGestiones, obtenerOpcionesFiltros } from './gestiones'

export function useGestiones(filtros: FiltrosGestiones) {
  const [filas, setFilas] = useState<Gestion[]>([])
  const [meta, setMeta] = useState<MetaPaginacion | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [version, setVersion] = useState(0)

  const clave = JSON.stringify(filtros)
  /** Vuelve a pedir la página actual con los mismos filtros. */
  const recargar = useCallback(() => setVersion(v => v + 1), [])

  useEffect(() => {
    let vigente = true
    setCargando(true)
    setError(undefined)

    listarGestiones(filtros)
      .then((respuesta) => {
        if (!vigente) return
        setFilas(respuesta.data)
        setMeta(respuesta.meta)
      })
      .catch((e: unknown) => {
        if (!vigente) return
        setError(e instanceof Error ? e.message : 'No se pudo cargar el historial de gestiones.')
      })
      .finally(() => {
        if (vigente) setCargando(false)
      })

    return () => {
      vigente = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave, version])

  return { filas, meta, cargando, error, recargar }
}

/** Las opciones no dependen de los filtros: se piden una sola vez. */
export function useOpcionesFiltros() {
  const [opciones, setOpciones] = useState<OpcionesFiltrosGestiones | null>(null)

  useEffect(() => {
    let vigente = true
    obtenerOpcionesFiltros().then(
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

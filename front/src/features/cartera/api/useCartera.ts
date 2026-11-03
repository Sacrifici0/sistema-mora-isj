import { useEffect, useState } from 'react'
import type {
  FilaCartera,
  FiltrosCartera,
  MetaPaginacion,
  ResumenCartera,
} from '../types/cartera'
import { listarCartera, obtenerResumen } from './cartera'

export function useCartera(filtros: FiltrosCartera, revision = 0) {
  const [filas, setFilas] = useState<FilaCartera[]>([])
  const [meta, setMeta] = useState<MetaPaginacion | null>(null)
  const [resumen, setResumen] = useState<ResumenCartera | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()

  const clave = JSON.stringify(filtros)

  useEffect(() => {
    let vigente = true
    setCargando(true)
    setError(undefined)

    Promise.all([listarCartera(filtros), obtenerResumen(filtros)])
      .then(([cartera, totales]) => {
        if (!vigente) return
        setFilas(cartera.data)
        setMeta(cartera.meta)
        setResumen(totales)
      })
      .catch((e: unknown) => {
        if (!vigente) return
        setError(e instanceof Error ? e.message : 'No se pudo cargar la cartera.')
      })
      .finally(() => {
        if (vigente) setCargando(false)
      })

    return () => {
      vigente = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave, revision])

  return { filas, meta, resumen, cargando, error }
}

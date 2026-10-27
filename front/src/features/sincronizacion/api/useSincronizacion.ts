import { useCallback, useEffect, useRef, useState } from 'react'
import type { MetaPaginacion } from '@/features/cartera/types/cartera'
import type { EstadoGeneral, FiltrosSincronizacion, Sincronizacion } from '../types/sincronizacion'
import { listarSincronizaciones, obtenerEstado } from './sincronizacion'

const INTERVALO = 5000
/** El job tarda unos segundos en tomarse: se sigue consultando aunque todavía no haya corrida en curso. */
const ESPERA_INICIO = 30000

const mensajeDeError = (e: unknown, alternativo: string) => (e instanceof Error ? e.message : alternativo)

/** Estado del tablero. Mientras hay una corrida en curso se vuelve a pedir cada 5 segundos. */
export function useEstadoSincronizacion() {
  const [estado, setEstado] = useState<EstadoGeneral | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const solicitud = useRef<AbortController | null>(null)
  const temporizador = useRef<number | undefined>(undefined)
  const esperarHasta = useRef(0)

  const cargar = useCallback(async function cargarEstado() {
    window.clearTimeout(temporizador.current)
    solicitud.current?.abort()
    const controlador = new AbortController()
    solicitud.current = controlador
    try {
      const datos = await obtenerEstado(controlador.signal)
      if (controlador.signal.aborted) return
      setEstado(datos)
      setError(undefined)
      if (datos.en_curso) esperarHasta.current = 0
      if (datos.en_curso || Date.now() < esperarHasta.current) {
        temporizador.current = window.setTimeout(() => void cargarEstado(), INTERVALO)
      }
    } catch (e: unknown) {
      if (controlador.signal.aborted) return
      setError(mensajeDeError(e, 'No se pudo cargar el estado de la sincronización.'))
    } finally {
      if (!controlador.signal.aborted) setCargando(false)
    }
  }, [])

  useEffect(() => {
    void cargar()
    return () => {
      window.clearTimeout(temporizador.current)
      solicitud.current?.abort()
    }
  }, [cargar])

  /** Después de pedir una sincronización: seguir consultando hasta que aparezca y termine. */
  const seguir = useCallback(() => {
    esperarHasta.current = Date.now() + ESPERA_INICIO
    void cargar()
  }, [cargar])

  return { estado, cargando, error, recargar: cargar, seguir }
}

/** Historial paginado. `version` cambia cuando empieza o termina una corrida, para refrescarlo. */
export function useHistorialSincronizaciones(filtros: FiltrosSincronizacion, version: string) {
  const [filas, setFilas] = useState<Sincronizacion[]>([])
  const [meta, setMeta] = useState<MetaPaginacion | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()

  const clave = JSON.stringify(filtros)

  useEffect(() => {
    let vigente = true
    setCargando(true)
    setError(undefined)

    listarSincronizaciones(filtros)
      .then((respuesta) => {
        if (!vigente) return
        setFilas(respuesta.data)
        setMeta(respuesta.meta)
      })
      .catch((e: unknown) => {
        if (vigente) setError(mensajeDeError(e, 'No se pudo cargar el historial de sincronizaciones.'))
      })
      .finally(() => {
        if (vigente) setCargando(false)
      })

    return () => {
      vigente = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave, version])

  return { filas, meta, cargando, error }
}

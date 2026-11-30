import {
  useEffect,
  useRef,
  useState,
} from 'react'

import { toast } from 'sonner'

import {
  descargarReporte,
  listarReportes,
  obtenerReporte,
  solicitarReporte,
} from './reportes'

import {
  reporteDisponible,
  reporteEnCurso,
  type ParametrosReporte,
  type Reporte,
  type TipoReporte,
} from '../types/reporte'

const INTERVALO_CONSULTA = 3000

function mensajeError(
  error: unknown,
  defecto: string,
): string {
  return error instanceof Error
    ? error.message
    : defecto
}

export function useReportes(tipo: TipoReporte) {
  const [reporte, setReporte] =
    useState<Reporte | null>(null)

  const [cargando, setCargando] = useState(true)

  const [solicitando, setSolicitando] =
    useState(false)

  const [descargando, setDescargando] =
    useState(false)

  const [error, setError] =
    useState<string>()

  const [errorConsulta, setErrorConsulta] =
    useState<string>()

  const [revision, setRevision] = useState(0)

  const ocupado = useRef(false)

  const ciclo = useRef<AbortController | null>(null)

  // Controlar el ciclo de vida del componente.
  useEffect(() => {
    const controlador = new AbortController()

    ciclo.current = controlador

    return () => {
      controlador.abort()
    }
  }, [])

  // Recuperar el último reporte del tipo solicitado.
  useEffect(() => {
    const controlador = new AbortController()

    async function recuperar() {
      setCargando(true)
      setErrorConsulta(undefined)
      setReporte(null)

      try {
        let ultimo: Reporte | undefined
        let pendiente: Reporte | undefined
        let pagina = 1

        while (!controlador.signal.aborted) {
          const respuesta = await listarReportes(
            pagina,
            controlador.signal,
          )

          const coincidencias = respuesta.data.filter(
            r => r.tipo === tipo,
          )

          ultimo ??= coincidencias[0]

          pendiente = coincidencias.find(
            reporteEnCurso,
          )

          if (
            pendiente ||
            pagina >= respuesta.last_page
          ) {
            break
          }

          pagina++
        }

        if (controlador.signal.aborted) return

        setReporte(pendiente ?? ultimo ?? null)
      } catch (e: unknown) {
        if (controlador.signal.aborted) return

        setErrorConsulta(
          mensajeError(
            e,
            'No se pudieron recuperar los reportes.',
          ),
        )
      } finally {
        if (!controlador.signal.aborted) {
          setCargando(false)
        }
      }
    }

    void recuperar()

    return () => controlador.abort()
  }, [tipo, revision])

  const reporteId = reporte?.id

  const enCurso =
    reporte !== null && reporteEnCurso(reporte)

  // Consultar periódicamente el estado del reporte.
  useEffect(() => {
    if (!reporteId || !enCurso) return

    const controlador = new AbortController()

    let temporizador: number | undefined

    async function consultar() {
      if (controlador.signal.aborted) return

      try {
        const actualizado = await obtenerReporte(
          reporteId!,
          controlador.signal,
        )

        if (controlador.signal.aborted) return

        setReporte(actualizado)
        setErrorConsulta(undefined)

        if (actualizado.estado === 'completado') {
          toast.success(
            'El reporte Excel está listo para descargar.',
          )

          return
        }

        if (actualizado.estado === 'fallido') {
          toast.error(
            actualizado.error ??
              'No se pudo generar el reporte.',
          )

          return
        }

        if (!reporteEnCurso(actualizado)) return
      } catch (e: unknown) {
        if (controlador.signal.aborted) return

        setErrorConsulta(
          mensajeError(
            e,
            'No se pudo consultar el estado del reporte.',
          ),
        )
      }

      // Programar la próxima consulta después de
      // finalizar la anterior, evitando superposiciones.
      if (!controlador.signal.aborted) {
        temporizador = window.setTimeout(
          consultar,
          INTERVALO_CONSULTA,
        )
      }
    }

    temporizador = window.setTimeout(
      consultar,
      INTERVALO_CONSULTA,
    )

    return () => {
      controlador.abort()

      window.clearTimeout(temporizador)
    }
  }, [reporteId, enCurso])

  // Actualizar la interfaz cuando expire el reporte.
  useEffect(() => {
    if (
      reporte?.estado !== 'completado' ||
      !reporte.expira_en
    ) {
      return
    }

    const restante =
      new Date(reporte.expira_en).getTime() -
      Date.now()

    const temporizador = window.setTimeout(() => {
      setReporte(actual =>
        actual?.id === reporte.id
          ? { ...actual, estado: 'expirado' }
          : actual,
      )
    }, Math.max(0, restante))

    return () => window.clearTimeout(temporizador)
  }, [reporte])

  async function generar(
    parametros: ParametrosReporte,
  ) {
    const controlador = ciclo.current

    if (
      !controlador ||
      controlador.signal.aborted ||
      ocupado.current ||
      cargando ||
      enCurso
    ) {
      return
    }

    ocupado.current = true

    setSolicitando(true)
    setError(undefined)

    try {
      const nuevo = await solicitarReporte({
        tipo,
        parametros,
      })

      if (controlador.signal.aborted) return

      setReporte(nuevo)
      setErrorConsulta(undefined)

      toast.success(
        'Se solicitó la generación del reporte.',
      )
    } catch (e: unknown) {
      if (controlador.signal.aborted) return

      const mensaje = mensajeError(
        e,
        'No se pudo solicitar el reporte.',
      )

      setError(mensaje)
      toast.error(mensaje)
    } finally {
      ocupado.current = false

      if (!controlador.signal.aborted) {
        setSolicitando(false)
      }
    }
  }

  async function descargar() {
    const controlador = ciclo.current

    if (
      !controlador ||
      controlador.signal.aborted ||
      !reporte ||
      !reporteDisponible(reporte) ||
      ocupado.current
    ) {
      return
    }

    ocupado.current = true

    setDescargando(true)
    setError(undefined)

    try {
      await descargarReporte(
        reporte,
        controlador.signal,
      )

      if (!controlador.signal.aborted) {
        toast.success('Archivo listo para guardar.')
      }
    } catch (e: unknown) {
      if (controlador.signal.aborted) return

      const mensaje = mensajeError(
        e,
        'No se pudo descargar el reporte.',
      )

      setError(mensaje)
      toast.error(mensaje)
    } finally {
      ocupado.current = false

      if (!controlador.signal.aborted) {
        setDescargando(false)
      }
    }
  }

  function actualizar() {
    if (ocupado.current) return

    setError(undefined)
    setRevision(valor => valor + 1)
  }

  return {
    reporte,
    cargando,
    solicitando,
    descargando,
    enCurso,
    disponible:
      reporte !== null &&
      reporteDisponible(reporte),
    error,
    errorConsulta,
    generar,
    descargar,
    actualizar,
  }
}
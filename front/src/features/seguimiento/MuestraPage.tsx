import { useCallback, useEffect, useState } from 'react'
import { useParams } from 'react-router'
import { useVolver } from '@/shared/lib/useVolver'
import { toast } from 'sonner'

import {
  Archive,
  ArrowCounterClockwise,
  ArrowLeft,
  Camera,
  CircleNotch,
} from '@phosphor-icons/react'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearFechaHora } from './cortes'

import {
  formatearEntero,
  formatearFecha,
} from '@/shared/lib/formato'

import {
  cambiarEstadoMuestra,
  cambiarPeriodicidad,
  generarCorte,
  listarCortes,
  obtenerMuestra,
} from './api/seguimiento'

import { SelectorPeriodicidad } from './components/CrearMuestraPanel'
import { TableroMuestra } from './components/TableroMuestra'

import {
  EstadoGeneracionMuestra,
  generacionEnCurso,
} from './components/EstadoGeneracionMuestra'

import type { Corte, Muestra } from './types/seguimiento'

const mensajeDeError = (e: unknown) =>
  e instanceof Error
    ? e.message
    : 'No se pudo completar la operación.'



export function MuestraPage() {
  const regresar = useVolver('/seguimiento')
  const id = Number(useParams().id)

  const { puede } = useAuth()
  const puedeGestionar = puede('gestionar_seguimiento')
  const [accionesReporte, setAccionesReporte] = useState<HTMLDivElement | null>(null)

  const [muestra, setMuestra] = useState<Muestra | null>(null)
  const [cortes, setCortes] = useState<Corte[]>([])
  const [error, setError] = useState<string>()
  const [cargando, setCargando] = useState(true)
  const [ocupado, setOcupado] = useState(false)

  const generandoCorte =
  muestra?.estado_generacion_corte === 'pendiente'
  || muestra?.estado_generacion_corte === 'procesando'

  const consultar = useCallback(async () => {
    const datosMuestra = await obtenerMuestra(id)

    const datosCortes =
      datosMuestra.estado_generacion === 'completada'
        ? await listarCortes(id)
        : []

    return {
      datosMuestra,
      datosCortes,
    }
  }, [id])

  const cargar = useCallback(async () => {
    const { datosMuestra, datosCortes } = await consultar()

    setMuestra(datosMuestra)
    setCortes(datosCortes)
    setError(undefined)
  }, [consultar])

  useEffect(() => {
    let vigente = true
    let temporizador: ReturnType<typeof setTimeout> | undefined

    setCargando(true)
    setMuestra(null)
    setCortes([])
    setError(undefined)

    const actualizar = async () => {
      try {
        const { datosMuestra, datosCortes } =
          await consultar()

        if (!vigente) return

        setMuestra(datosMuestra)
        setCortes(datosCortes)
        setError(undefined)

        if (generacionEnCurso(datosMuestra.estado_generacion)) {
          temporizador = setTimeout(actualizar, 5000)
        }

      } catch (e: unknown) {
        if (!vigente) return

        setError(mensajeDeError(e))

        temporizador = setTimeout(actualizar, 5000)

      } finally {
        if (vigente) {
          setCargando(false)
        }
      }
    }

    void actualizar()

    return () => {
      vigente = false

      if (temporizador !== undefined) {
        clearTimeout(temporizador)
      }
    }
  }, [consultar])

  useEffect(() => {
  if (!generandoCorte) return

  let vigente = true

  let temporizador:
    ReturnType<typeof setTimeout> | undefined

  const actualizarCorte = async () => {
    try {
      const datos = await obtenerMuestra(id)

      if (!vigente) return

      const estado = datos.estado_generacion_corte

      if (
        estado === 'pendiente'
        || estado === 'procesando'
      ) {
        setMuestra(datos)
        setError(undefined)

        temporizador = setTimeout(
          actualizarCorte,
          5000
        )

        return
      }

      const nuevosCortes = await listarCortes(id)

      if (!vigente) return

      setMuestra(datos)
      setCortes(nuevosCortes)
      setError(undefined)

      if (estado === 'completada') {
        toast.success(
          'El nuevo corte está disponible.'
        )
      }

      if (estado === 'fallida') {
        toast.error(
          datos.error_generacion_corte
          ?? 'No se pudo generar el corte.'
        )
      }

    } catch (e: unknown) {
      if (!vigente) return

      setError(mensajeDeError(e))

      temporizador = setTimeout(
        actualizarCorte,
        5000
      )
    }
  }

  temporizador = setTimeout(
    actualizarCorte,
    5000
  )

  return () => {
    vigente = false

    if (temporizador !== undefined) {
      clearTimeout(temporizador)
    }
  }
}, [id, generandoCorte])

  const ejecutar = async (
    accion: () => Promise<unknown>,
    exito: string
  ) => {
    setOcupado(true)

    try {
      await accion()
      await cargar()
      toast.success(exito)

    } catch (e) {
      toast.error(mensajeDeError(e))

    } finally {
      setOcupado(false)
    }
  }

  const volver = (
    <Button
      onClick={regresar}
      className="font-semibold"
    >
      <ArrowLeft aria-hidden />
      Volver
    </Button>
  )

  if (cargando) {
    return (
      <div
        role="status"
        aria-label="Cargando muestra"
        className="space-y-3"
      >
        {volver}
        <Skeleton className="h-5 w-64" />
        <Skeleton className="h-40 w-full" />
      </div>
    )
  }

  if (!muestra) {
    return (
      <div className="space-y-4">
        {volver}

        <p
          role="alert"
          className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"
        >
          {error ?? 'No se encontró la muestra.'}
        </p>
      </div>
    )
  }

  const activa = muestra.estado === 'activa'

  const completada =
    muestra.estado_generacion === 'completada'

  const generando =
    generacionEnCurso(muestra.estado_generacion)

  const fallida =
    muestra.estado_generacion === 'fallida'

  const criterio =
    muestra.criterio.tipo === 'cartera'
      ? 'Toda la cartera pendiente'
      : muestra.criterio.tipo === 'rango'
        ? `Inicio de la mora entre ${
            formatearFecha(muestra.criterio.desde)
          } y ${
            formatearFecha(muestra.criterio.hasta)
          }`
        : 'Selección individual'

  return (
    <article className="w-full max-w-7xl space-y-6">
      {volver}

      {error && (
        <p
          role="alert"
          className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"
        >
          No se pudo actualizar la información: {error}
        </p>
      )}

      <header className="flex flex-wrap items-end justify-between gap-4">
        <div className="space-y-2">

          <h2 className="flex flex-wrap items-center gap-2 font-heading text-2xl font-semibold">
            {muestra.nombre}

            <Badge variant={activa ? 'exito' : 'secondary'}>
              {activa ? 'Activa' : 'Archivada'}
            </Badge>

            <EstadoGeneracionMuestra
              estado={muestra.estado_generacion}
            />
          </h2>

          {muestra.descripcion && (
            <p className="text-sm text-muted-foreground">
              {muestra.descripcion}
            </p>
          )}

          <p className="text-sm text-muted-foreground">
            {criterio}

            {completada && (
              <>
                {' · '}
                {formatearEntero(muestra.padrones_count)}
                {' padrones · '}
                {formatearEntero(muestra.cortes_count)}
                {' '}
                {muestra.cortes_count === 1
                  ? 'corte'
                  : 'cortes'}
              </>
            )}
          </p>

          {completada && muestra.capturada_en && (
            <p className="text-xs text-muted-foreground">
            Muestra generada en el sistema el{' '}
              {formatearFechaHora(muestra.capturada_en)}
            </p>
          )}
        </div>

        {completada && (
          <div className="flex flex-wrap items-center gap-2">
            {puedeGestionar && <>

            <div className="w-72">
              <Label
                htmlFor="periodicidad-muestra"
                className="sr-only"
              >
                Corte automático
              </Label>

              <SelectorPeriodicidad
                id="periodicidad-muestra"
                valor={muestra.periodicidad_meses}
                deshabilitado={ocupado || generandoCorte}
                onCambiar={valor =>
                  ejecutar(
                    () => cambiarPeriodicidad(id, valor),
                    'Periodicidad actualizada.'
                  )
                }
              />
            </div>

            <Button
              variant="outline"
              className="h-10"
              disabled={ocupado || generandoCorte}
              onClick={() =>
                ejecutar(
                  () => cambiarEstadoMuestra(
                    id,
                    activa ? 'archivada' : 'activa'
                  ),
                  activa
                    ? 'Muestra archivada.'
                    : 'Muestra reactivada.'
                )
              }
            >
              {activa
                ? <Archive aria-hidden />
                : <ArrowCounterClockwise aria-hidden />}

              {activa ? 'Archivar' : 'Reactivar'}
            </Button>
            </>}
            <div ref={setAccionesReporte} className="contents" />
            {puedeGestionar && activa && (
            <Button
              className="h-10"
              disabled={ocupado || generandoCorte}
              onClick={() =>
                ejecutar(
                  () => generarCorte(id),
                  'Solicitud de corte recibida.'
                )
              }
            >
              {ocupado || generandoCorte
                ? (
                  <CircleNotch
                    className="animate-spin motion-reduce:animate-none"
                    aria-hidden
                  />
                )
                : <Camera aria-hidden />}

              {generandoCorte
                ? 'Generando corte…'
                : ocupado
                  ? 'Procesando…'
                  : 'Generar corte'}
            </Button>
          )}
          </div>
        )}
      </header>

      {generando && (
        <section
          role="status"
          className="space-y-4 rounded-lg border border-border bg-secondary/30 p-6"
        >
          <div className="flex items-center gap-3">
            <CircleNotch
              className="size-6 animate-spin motion-reduce:animate-none"
              aria-hidden
            />

            <h3 className="text-lg font-semibold">
              {muestra.estado_generacion === 'pendiente'
                ? 'Solicitud de generación recibida'
                : 'Generando muestra de seguimiento'}
            </h3>
          </div>

          <p className="text-sm text-muted-foreground">
            {muestra.estado_generacion === 'pendiente'
              ? 'La muestra está esperando ser procesada.'
              : 'Se están registrando los integrantes de la muestra y su corte inicial.'}
          </p>

          {muestra.generacion_iniciada_en && (
            <p className="text-xs text-muted-foreground">
              Procesamiento iniciado el{' '}
              {formatearFechaHora(
                muestra.generacion_iniciada_en
              )}
            </p>
          )}

          <p className="text-sm text-muted-foreground">
            Podés continuar utilizando el sistema.
            El procesamiento seguirá en segundo plano.
          </p>

          <p className="text-xs text-muted-foreground">
            Esta pantalla se actualiza automáticamente.
          </p>
        </section>
      )}

      {fallida && (
        <section
          role="alert"
          className="space-y-3 rounded-lg border border-destructive/30 bg-destructive/10 p-6"
        >
          <h3 className="text-lg font-semibold text-destructive">
            No se pudo generar la muestra
          </h3>

          <p className="text-sm">
            {muestra.error_generacion ??
              'Ocurrió un error durante el procesamiento.'}
          </p>

          {muestra.generacion_finalizada_en && (
            <p className="text-xs text-muted-foreground">
              Procesamiento finalizado el{' '}
              {formatearFechaHora(
                muestra.generacion_finalizada_en
              )}
            </p>
          )}

          <p className="text-sm text-muted-foreground">
            La muestra no está disponible para realizar
            cortes ni comparaciones.
          </p>
        </section>
      )}

      {completada && generandoCorte && (
  <section
    role="status"
    className="space-y-3 rounded-lg border border-border bg-secondary/30 p-4"
  >
    <div className="flex items-center gap-3">
      <CircleNotch
        className="size-5 animate-spin"
        aria-hidden
      />

      <h3 className="font-semibold">
        {muestra.estado_generacion_corte === 'pendiente'
          ? 'Corte pendiente de procesamiento'
          : 'Generando nuevo corte'}
      </h3>
    </div>

    <p className="text-sm text-muted-foreground">
      Se está preparando una nueva captura de los
      padrones que integran esta muestra.
      Podés seguir consultando los cortes anteriores.
    </p>

    {muestra.corte_solicitado_en && (
      <p className="text-xs text-muted-foreground">
        Solicitado el{' '}
        {formatearFechaHora(
          muestra.corte_solicitado_en
        )}
      </p>
    )}
  </section>
)}

{completada
  && muestra.estado_generacion_corte === 'fallida'
  && (
    <section
      role="alert"
      className="space-y-2 rounded-lg border border-destructive/30 bg-destructive/10 p-4"
    >
      <h3 className="font-semibold text-destructive">
        No se pudo generar el corte
      </h3>

      <p className="text-sm">
        {muestra.error_generacion_corte
          ?? 'Ocurrió un error durante la generación.'}
      </p>

      <p className="text-sm text-muted-foreground">
        Los cortes anteriores no fueron afectados.
      </p>
    </section>
  )}

      {completada && (
        <TableroMuestra
          muestra={id}
          cortes={cortes}
          accionesReporte={accionesReporte}
        />
      )}
    </article>
  )
}

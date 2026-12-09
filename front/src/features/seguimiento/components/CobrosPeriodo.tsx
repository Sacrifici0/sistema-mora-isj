import { useEffect, useEffectEvent, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { CircleNotch, DownloadSimple } from '@phosphor-icons/react'
import { api } from '@/shared/api/http'
import { guardarDescarga } from '@/features/reportes/api/reportes'
import { Button } from '@/components/ui/button'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero } from '@/shared/lib/formato'

import {
  obtenerCobrosPeriodo,
  solicitarCobrosPeriodo,
} from '../api/seguimiento'

import type {
  ConsultaCobros,
  GrupoCobros,
  PeriodosInstitucionales as Periodos,
} from '../types/seguimiento'

import { PeriodosInstitucionales } from './PeriodosInstitucionales'
import { formatearFechaHora } from '../cortes'

const categorias = [
  ['pago_informado', 'Pago informado'],
  ['otra_anulacion', 'Otra anulación'],
  ['indeterminado', 'Indeterminado'],
  ['sin_cobros_informados', 'Sin cobros informados'],
  ['sin_informacion_confiable', 'Sin información confiable'],
] as const

const porcentaje = (n: number | null) =>
  n === null
    ? 'Sin dato'
    : `${n.toLocaleString('es-UY', {
        maximumFractionDigits: 2,
      })} %`

const mensaje = (e: unknown) =>
  e instanceof Error
    ? e.message
    : 'No se pudo consultar el estado.'

const activa = (
  c: ConsultaCobros | null | undefined
) =>
  c?.estado === 'pendiente'
  || c?.estado === 'procesando'

type Props = {
  accionesReporte: HTMLDivElement | null
  muestra: number
  desde: number
  hasta: number
}

function BotonExportar({ ayuda, disabled, procesando, onClick }: {
  ayuda: string
  disabled: boolean
  procesando?: boolean
  onClick?: () => void
}) {
  const boton = (
    <Button type="button" variant="outline" className="h-10" disabled={disabled} onClick={onClick}>
      {procesando ? <CircleNotch aria-hidden className="motion-safe:animate-spin" /> : <DownloadSimple aria-hidden />}
      Exportar
    </Button>
  )

  if (!ayuda) return boton
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        {disabled
          ? <span className="inline-flex rounded-md" tabIndex={0} role="group" aria-label="Exportar">{boton}</span>
          : boton}
      </TooltipTrigger>
      <TooltipContent>{ayuda}</TooltipContent>
    </Tooltip>
  )
}

export function CobrosPeriodo({ muestra, desde, hasta, accionesReporte, visible }: Omit<Props, 'desde' | 'hasta'> & { desde?: number; hasta?: number; visible: boolean }) {
  const { puede } = useAuth()
  if (!desde || !hasta) {
    return accionesReporte && puede('exportar') && createPortal(
      <BotonExportar disabled ayuda="Se necesitan dos cortes en orden cronológico." />, accionesReporte)
  }
  if (!visible && !puede('exportar')) return null
  return (
    <ContenidoCobros
      key={`${muestra}-${desde}-${hasta}`}
      {...{ muestra, desde, hasta, accionesReporte }}
    />
  )
}

function ContenidoCobros({
  accionesReporte,
  muestra,
  desde,
  hasta,
}: Props) {
  const { puede } = useAuth()

  const gestionar = puede('gestionar_seguimiento')

  const [consulta, setConsulta] =
    useState<ConsultaCobros | null>()

  const [periodos, setPeriodos] =
    useState<Periodos>({})

  const [error, setError] = useState<string>()

  const [ocupado, setOcupado] = useState(false)
  const [exportando, setExportando] = useState(false)
  const [errorExportacion, setErrorExportacion] = useState<string>()
  const [descargarAlCompletar, setDescargarAlCompletar] = useState(false)
  const descarga = useRef<AbortController | null>(null)
  useEffect(() => () => { descarga.current?.abort() }, [])

  async function exportar() {
    if (descarga.current) return
    const controlador = new AbortController()
    descarga.current = controlador
    setExportando(true)
    setErrorExportacion(undefined)
    try {
      const archivo = await api.descargar(`/muestras/${muestra}/cobros/resumen.xlsx?desde=${desde}&hasta=${hasta}`, { signal: controlador.signal })
      if (!controlador.signal.aborted) guardarDescarga(archivo, `Resumen-cobros-${muestra}-${desde}-${hasta}.xlsx`)
    } catch (e) {
      if (!controlador.signal.aborted) setErrorExportacion(mensaje(e))
    } finally {
      setExportando(false)
      descarga.current = null
    }
  }

  const [revision, setRevision] = useState(0)

  const alActualizarConsulta = useEffectEvent((resultado: ConsultaCobros | null) => {
    if (descargarAlCompletar && !activa(resultado)) {
      setDescargarAlCompletar(false)
      if (resultado?.estado === 'completada') void exportar()
    }
  })

  useEffect(() => {
    let vigente = true

    let timer:
      | ReturnType<typeof setTimeout>
      | undefined

    async function cargar() {
      try {
        const respuesta = await obtenerCobrosPeriodo(
          muestra,
          desde,
          hasta
        )

        if (!vigente) return

        setConsulta(respuesta.data)
        alActualizarConsulta(respuesta.data)

        setPeriodos(
          respuesta.data?.periodos_institucionales
          ?? respuesta.periodos_institucionales
          ?? {}
        )

        setError(undefined)

        if (activa(respuesta.data)) {
          timer = setTimeout(cargar, 5000)
        }
      } catch (e) {
        if (!vigente) return

        setError(mensaje(e))

        timer = setTimeout(cargar, 5000)
      }
    }

    if (!ocupado) void cargar()

    return () => {
      vigente = false

      if (timer !== undefined) {
        clearTimeout(timer)
      }
    }
  }, [muestra, desde, hasta, revision, ocupado])

  const hayPeriodoDisponible =
    Object.values(periodos).some(
      p => p.estado === 'disponible'
    )

  async function solicitar(paraExportar = false) {
    if (
      ocupado
      || !gestionar
      || activa(consulta)
      || !hayPeriodoDisponible
    ) return

    setOcupado(true)
    setError(undefined)
    setErrorExportacion(undefined)
    setDescargarAlCompletar(paraExportar)

    try {
      const resultado = await solicitarCobrosPeriodo(
        muestra,
        desde,
        hasta
      )

      setConsulta(resultado)

      if (resultado.periodos_institucionales) {
        setPeriodos(resultado.periodos_institucionales)
      }
    } catch (e) {
      setDescargarAlCompletar(false)
      if (paraExportar) setErrorExportacion(mensaje(e))
      setError(mensaje(e))
    } finally {
      setOcupado(false)
    }
  }

  const indicadores = consulta?.indicadores
  const lista = consulta?.estado === 'completada'
  const enCurso = activa(consulta)
  const motivo = consulta === undefined ? 'Comprobando el período…'
    : lista || enCurso || !hayPeriodoDisponible ? ''
    : !gestionar ? 'Una persona con permiso de gestión debe iniciar la consulta de cobros.' : ''
  const estadoExportacion = motivo || (enCurso ? 'La consulta de cobros está en curso.'
    : consulta?.estado === 'fallida' ? 'La consulta de cobros falló.' : '')
  const ayudaExportacion = [...new Set([estadoExportacion, error, errorExportacion].filter(Boolean))].join(' ')

  return (
    <section
      className="space-y-6"
      aria-label="Cobros del período"
    >
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold">
            Cobros del período
          </h2>

          <p className="text-sm text-muted-foreground">
            Información institucional de los padrones
            del corte inicial.
          </p>
        </div>

        {gestionar
          && hayPeriodoDisponible
          && (
            consulta === null
            || consulta?.estado === 'fallida'
          )
          && (
            <Button
              disabled={ocupado}
              onClick={() => void solicitar()}
            >
              {ocupado
                ? 'Solicitando…'
                : consulta?.estado === 'fallida'
                  ? 'Reintentar consulta'
                  : 'Consultar cobros del período'}
            </Button>
          )}
        {accionesReporte && puede('exportar') && createPortal(
          <BotonExportar ayuda={ayudaExportacion} procesando={exportando || ocupado || enCurso} disabled={!!motivo || ocupado || exportando || descargarAlCompletar} onClick={() => {
            if (lista || (!enCurso && !hayPeriodoDisponible)) void exportar()
            else if (enCurso) {
              setDescargarAlCompletar(true)
              setRevision(v => v + 1)
            } else void solicitar(true)
          }} />, accionesReporte
        )}
      </header>

      {error && (
        <div
          role="alert"
          className="space-y-2 text-sm text-destructive"
        >
          <p>{error}</p>

          <Button
            variant="outline"
            disabled={ocupado}
            onClick={() => setRevision(v => v + 1)}
          >
            Actualizar estado
          </Button>
        </div>
      )}

      {consulta === undefined && !error && (
        <Skeleton className="h-24 w-full" />
      )}

      <PeriodosInstitucionales periodos={periodos} />

      {consulta === null && hayPeriodoDisponible && (
          <p className="text-sm text-muted-foreground">
            {gestionar
              ? 'Todavía no se consultaron los cobros de estos cortes.'
              : 'No hay una consulta disponible para estos cortes.'}
          </p>
      )}

      {activa(consulta) && (
        <div
          role="status"
          className="rounded-lg border bg-secondary/30 p-4 text-sm"
        >
          <strong>
            {consulta?.estado === 'pendiente'
              ? 'Consulta pendiente'
              : 'Consultando fuentes institucionales'}
          </strong>

          <p>
            El procesamiento continúa en segundo plano.
            Esta sección se actualiza automáticamente.
          </p>
        </div>
      )}

      {consulta?.estado === 'fallida' && (
        <p
          role="alert"
          className="text-sm text-destructive"
        >
          {consulta.error
            ?? 'No se pudo completar la consulta.'}
        </p>
      )}

      {consulta?.estado === 'completada' && (
        <>
          <p className="text-sm text-muted-foreground">
            Consulta finalizada{' '}
            {consulta.finalizada_en
              ? formatearFechaHora(consulta.finalizada_en)
              : '—'}.
            {' '}Se reutiliza el resultado guardado
            para estos cortes.
          </p>

          {!consulta.cobertura_completa && (
            <p
              role="alert"
              className="border-l-2 border-advertencia bg-advertencia/10 p-3 text-sm"
            >
              La consulta tiene incidencias o cobertura
              incompleta. La ausencia de cobros no
              demuestra ausencia de pagos.
            </p>
          )}

          {indicadores && (
            <>
              <div className="grid grid-cols-2 gap-4 lg:grid-cols-3">
                <Cifra
                  etiqueta="Padrones de la muestra"
                  valor={formatearEntero(
                    indicadores.totales.padrones
                  )}
                />

                <Cifra
                  etiqueta="Padrones evaluables"
                  valor={formatearEntero(
                    indicadores.totales.padrones_evaluables
                  )}
                />

                <Cifra
                  etiqueta="Padrones no evaluables"
                  valor={formatearEntero(
                    indicadores.totales.padrones_no_evaluables
                  )}
                />

                <Cifra
                  etiqueta="Con pago informado"
                  valor={formatearEntero(
                    indicadores.totales.pago_informado
                  )}
                />

                <Cifra
                  etiqueta="Con gestión y pago"
                  valor={formatearEntero(
                    indicadores.gestionados.pago_informado
                  )}
                />

                <Cifra
                  etiqueta="Sin gestión y con pago"
                  valor={formatearEntero(
                    indicadores.no_gestionados.pago_informado
                  )}
                />
              </div>

              <Cobertura grupo={indicadores.totales} />

              <div className="space-y-4">
                <h3 className="font-semibold">
                  Proporción de padrones con pago informado
                </h3>

                <Barra
                  nombre="Con gestión"
                  grupo={indicadores.gestionados}
                />

                <Barra
                  nombre="Sin gestión"
                  grupo={indicadores.no_gestionados}
                />

                <p className="text-xs text-muted-foreground">
                  Los porcentajes se calculan únicamente
                  sobre los padrones evaluables de cada
                  grupo. No representan el porcentaje
                  de toda la muestra.
                </p>
              </div>

              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="border-b">
                      <th scope="col" className="p-2 text-left">
                        Clasificación
                      </th>

                      <th scope="col" className="p-2 text-right">
                        Con gestión
                      </th>

                      <th scope="col" className="p-2 text-right">
                        Sin gestión
                      </th>

                      <th scope="col" className="p-2 text-right">
                        Total
                      </th>
                    </tr>
                  </thead>

                  <tbody>
                    {categorias.map(([clave, texto]) => (
                      <tr key={clave} className="border-b">
                        <th
                          scope="row"
                          className="p-2 text-left font-normal"
                        >
                          {texto}
                        </th>

                        {[
                          indicadores.gestionados,
                          indicadores.no_gestionados,
                          indicadores.totales,
                        ].map((g, i) => (
                          <td
                            key={i}
                            className="p-2 text-right tabular-nums"
                          >
                            {formatearEntero(g[clave])}
                          </td>
                        ))}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>

              <h3 className="font-semibold">
                Orden temporal respecto de la primera
                gestión del período
              </h3>

              <div className="grid gap-4 sm:grid-cols-3">
                <Cifra
                  etiqueta="Padrones con pago posterior"
                  valor={formatearEntero(
                    indicadores.gestionados.pagos_posteriores
                  )}
                />

                <Cifra
                  etiqueta="Padrones con pago anterior"
                  valor={formatearEntero(
                    indicadores.gestionados.pagos_anteriores
                  )}
                />

                <Cifra
                  etiqueta="Orden indeterminado"
                  valor={formatearEntero(
                    indicadores.gestionados.orden_indeterminado
                  )}
                />
              </div>
            </>
          )}

          {!indicadores && (
            <p className="text-sm text-muted-foreground">
              No hay indicadores disponibles para
              esta consulta.
            </p>
          )}

          <div className="space-y-3">
            <h3 className="font-semibold">
              Resultado por fuente institucional
            </h3>

            <div className="grid gap-3 sm:grid-cols-2">
              {Object.entries(periodos).map(
                ([nombre, periodo]) => {
                  const importacion =
                    consulta.importaciones.find(
                      i => i.fuente === nombre
                    )

                  const completa =
                    importacion?.estado === 'ok'
                    && !importacion.provisional

                  return (
                    <div
                      key={nombre}
                      className="space-y-2 rounded-lg border p-4 text-sm"
                    >
                      <p className="font-semibold">
                        {nombre}
                      </p>

                      {importacion ? (
                        <>
                          <p className={
                            completa
                              ? 'text-green-500'
                              : 'text-amber-500'
                          }>
                            {completa
                              ? 'Consulta completa'
                              : 'Con incidencias o incompleta'}
                          </p>

                          {importacion.resumen && (
                            <div className="space-y-1 text-muted-foreground">
                              <p>
                                Registros recibidos:{' '}
                                {formatearEntero(
                                  importacion.resumen.recibidos ?? 0
                                )}
                              </p>

                              <p>
                                Registros de la muestra:{' '}
                                {formatearEntero(
                                  importacion.resumen.pertenecientes_muestra ?? 0
                                )}
                              </p>

                              <p>
                                Registros inválidos:{' '}
                                {formatearEntero(
                                  importacion.resumen.invalidos ?? 0
                                )}
                              </p>

                              <p>
                                Identidades repetidas:{' '}
                                {formatearEntero(
                                  importacion.resumen.identidades_repetidas ?? 0
                                )}
                              </p>
                            </div>
                          )}
                        </>
                      ) : (
                        <p className="text-muted-foreground">
                          {periodo.estado === 'sin_nueva_importacion'
                            ? 'Sin nueva sincronización'
                            : 'Sin consulta disponible'}
                        </p>
                      )}
                    </div>
                  )
                }
              )}
            </div>
          </div>

          <p className="text-xs text-muted-foreground">
            La API informa el último cobro por padrón
            en el intervalo consultado. Los indicadores
            cuentan padrones, no transacciones ni
            importes recaudados. Un pago posterior no
            demuestra que haya sido causado por la gestión.
            La consulta no modifica las deudas.
          </p>
        </>
      )}
    </section>
  )
}

function Cifra({
  etiqueta,
  valor,
}: {
  etiqueta: string
  valor: string
}) {
  return (
    <div className="rounded-lg border p-4">
      <p className="text-sm text-muted-foreground">
        {etiqueta}
      </p>

      <p className="text-2xl font-semibold tabular-nums">
        {valor}
      </p>
    </div>
  )
}

function Cobertura({
  grupo,
}: {
  grupo: GrupoCobros
}) {
  const evaluables = grupo.padrones > 0
    ? grupo.padrones_evaluables / grupo.padrones * 100
    : null

  const noEvaluables = grupo.padrones > 0
    ? grupo.padrones_no_evaluables / grupo.padrones * 100
    : null

  return (
    <div className="space-y-3 rounded-lg border p-4">
      <h3 className="font-semibold">
        Cobertura de la información
      </h3>

      <div className="flex h-4 overflow-hidden rounded bg-secondary">
        <div
          className="h-full"
          style={{
            width: `${evaluables ?? 0}%`,
            background: 'var(--exito)',
          }}
        />

        <div
          className="h-full bg-advertencia"
          style={{
            width: `${noEvaluables ?? 0}%`,
          }}
        />
      </div>

      <div className="flex flex-wrap justify-between gap-3 text-sm">
        <span>
          <span className="font-semibold">
            {porcentaje(evaluables)}
          </span>
          {' '}evaluables
        </span>

        <span>
          <span className="font-semibold">
            {porcentaje(noEvaluables)}
          </span>
          {' '}no evaluables
        </span>
      </div>

      <p className="text-xs text-muted-foreground">
        Los padrones no evaluables incluyen casos
        indeterminados o sin información confiable.
      </p>
    </div>
  )
}

function Barra({
  nombre,
  grupo,
}: {
  nombre: string
  grupo: GrupoCobros
}) {
  const n = grupo.porcentaje_pago_informado

  return (
    <div className="space-y-2">
      <div className="flex justify-between gap-3 text-sm">
        <div>
          <p className="font-medium">{nombre}</p>

          <p className="text-xs text-muted-foreground">
            {formatearEntero(grupo.padrones)} padrones
            {' · '}
            {formatearEntero(grupo.padrones_evaluables)}
            {' '}evaluables
          </p>
        </div>

        <strong>{porcentaje(n)}</strong>
      </div>

      <div
        role="img"
        aria-label={`${nombre}: ${porcentaje(n)} con pago informado`}
        className="h-4 overflow-hidden rounded bg-secondary"
      >
        {n !== null && (
          <div
            className="h-full"
            style={{
              width: `${Math.max(0, Math.min(100, n))}%`,
              background: 'var(--exito)',
            }}
          />
        )}
      </div>

      <p className="text-xs text-muted-foreground">
        {formatearEntero(grupo.pago_informado)}
        {' '}padrones con pago informado
      </p>

      {grupo.padrones_no_evaluables > 0 && (
        <p className="text-xs text-amber-500">
          {formatearEntero(grupo.padrones_no_evaluables)}
          {' '}padrones excluidos del cálculo por
          información insuficiente.
        </p>
      )}
    </div>
  )
}

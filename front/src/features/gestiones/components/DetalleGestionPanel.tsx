
import { useEffect, useState } from 'react'
import { Check, CircleNotch, Coins, Flag, PencilSimple } from '@phosphor-icons/react'
import { Link } from 'react-router'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { Ayuda } from '@/shared/ui/Ayuda'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { Button } from '@/components/ui/button'
import {
  PanelLateral,
  CargandoPanel,
  ErrorPanel,
  Seccion,
  Datos,
  Dato,
  Lista,
} from '@/shared/ui/PanelLateral'
import {
  obtenerGestion,
  validarGestion,
} from '../api/gestiones'
import type { DetalleGestion } from '../types/gestiones'
import { identificarPadron } from '../lib/padron'
import { formatearFecha, formatearFechaHora, SIN_DATO } from '@/shared/lib/formato'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import { etiquetaRespuesta } from '../lib/respuestas'
import { etiquetaResultado } from '../lib/resultados'
import { EstadoGestion } from './TablaGestiones'
import { EditarGestionPanel } from './EditarGestionPanel'
import { ObservarGestionPanel } from './ObservarGestionPanel'
import { useAuth } from '@/shared/auth/useAuth'

type Props = {
  gestionId: number | null
  onCerrar: () => void
  onActualizada?: () => void
}

export function DetalleGestionPanel({
  gestionId,
  onCerrar,
  onActualizada,
}: Props) {
  const { puede } = useAuth()
  const [resultado, setResultado] = useState<{
    id: number
    detalle?: DetalleGestion
    error?: string
  } | null>(null)

  const [editando, setEditando] = useState(false)
  const [observando, setObservando] = useState(false)
  const [validando, setValidando] = useState(false)
  const [errorRevision, setErrorRevision] = useState<string | null>(null)

  const cargando =
    gestionId !== null && resultado?.id !== gestionId

  useEffect(() => {
    if (gestionId === null) return

    let vigente = true

    setEditando(false)
    setObservando(false)
    setErrorRevision(null)

    obtenerGestion(gestionId).then(
      (detalle) => {
        if (vigente) {
          setResultado({
            id: gestionId,
            detalle,
          })
        }
      },
      (e: unknown) => {
        if (vigente) {
          setResultado({
            id: gestionId,
            error:
              e instanceof Error
                ? e.message
                : 'No se pudo cargar el detalle de la gestión.',
          })
        }
      }
    )

    return () => {
      vigente = false
    }
  }, [gestionId])

  const detalle =
    resultado?.id === gestionId
      ? resultado.detalle
      : undefined

  const error =
    resultado?.id === gestionId
      ? resultado.error
      : undefined

  // Actualizar el detalle después de editar una gestión.
  function guardarActualizacion(actualizada: DetalleGestion) {
    setResultado({
      id: actualizada.id,
      detalle: actualizada,
    })

    setEditando(false)
    setErrorRevision(null)
    onActualizada?.()
  }

  // Validar una gestión registrada.
  async function confirmarValidacion() {
    if (
      !puede('validar_acciones') ||
      !detalle ||
      detalle.estado !== 'REGISTRADA' ||
      validando
    ) {
      return
    }

    setValidando(true)
    setErrorRevision(null)

    try {
      const actualizada = await validarGestion(detalle.id)

      setResultado({
        id: actualizada.id,
        detalle: actualizada,
      })

      onActualizada?.()
    } catch (e) {
      setErrorRevision(
        e instanceof Error
          ? e.message
          : 'No se pudo validar la gestión.'
      )
    } finally {
      setValidando(false)
    }
  }

  // Actualizar el detalle después de observar una gestión.
  function confirmarObservacion(actualizada: DetalleGestion) {
    setResultado({
      id: actualizada.id,
      detalle: actualizada,
    })

    setObservando(false)
    setErrorRevision(null)
    onActualizada?.()
  }

  const puedeEditar = puede('registrar_acciones') && !!detalle && ['REGISTRADA', 'OBSERVADA'].includes(detalle.estado)
  const puedeRevisar = puede('validar_acciones') && detalle?.estado === 'REGISTRADA'

  return (
    <>
      <PanelLateral
        abierto={gestionId !== null}
        idTitulo="titulo-detalle-gestion"
        titulo="Detalle de gestión"
        etiquetaCerrar="Cerrar detalle"
        onCerrar={onCerrar}
        subtitulo={
          detalle ? (
            <>
              {detalle.deuda.contribuyente?.nombre ?? SIN_DATO}
              {' · '}
              <span className="font-mono">
                {identificarPadron(detalle.deuda)}
              </span>
            </>
          ) : undefined
        }
      >
        {cargando ? (
          <CargandoPanel etiqueta="Cargando detalle" />
        ) : error ? (
          <ErrorPanel mensaje={error} />
        ) : detalle ? (
          <div className="space-y-7">
            <Seccion titulo="Gestión">
              <Datos>
                <Dato etiqueta="Estado"><EstadoGestion estado={detalle.estado} /></Dato>
                <Dato etiqueta="Fecha y hora" valor={formatearFechaHora(detalle.fecha_hora)} numerico />
                <Dato etiqueta="Acción" valor={detalle.tipo_accion?.nombre} />
                <Dato etiqueta="Canal" valor={detalle.canal?.nombre} />
                <Dato etiqueta="Contacto" valor={detalle.contacto ? `${etiquetaEstado(detalle.contacto.tipo)}: ${detalle.contacto.valor}` : null} />
                <Dato etiqueta="Respuesta" valor={etiquetaRespuesta(detalle.respuesta)} />
                <Dato etiqueta="Resultado" valor={etiquetaResultado(detalle.resultado)} />
                <Dato etiqueta="Realizada por" valor={detalle.usuario?.nombre} />
                {detalle.cobro_relacionado && (
                  <Dato etiqueta="Cobro">
                    <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                      <span className="tabular-nums">{formatearImporte(detalle.cobro_relacionado.importe_informado)} el {formatearFecha(detalle.cobro_relacionado.fecha_cobro)}</span>
                      <Button variant="outline" size="sm" asChild><Link to={`/cobros/${detalle.cobro_relacionado.id}`}><Coins aria-hidden />Ver cobro</Link></Button>
                    </span>
                  </Dato>
                )}
              </Datos>
            </Seccion>

            <Seccion titulo="Descripción">
              <p className="whitespace-pre-line text-sm">
                {detalle.descripcion || 'Sin descripción.'}
              </p>
            </Seccion>

            <Seccion titulo={`Revisiones (${detalle.revisiones.length})`}>
              <Lista
                items={detalle.revisiones}
                vacio="Todavía no tiene revisiones."
                render={(revision) => (
                  <>
                    <div className="min-w-0">
                      <div className="font-medium">{revision.usuario?.nombre ?? SIN_DATO}</div>
                      <div className="text-xs text-muted-foreground tabular-nums">{formatearFechaHora(revision.fecha_hora)}</div>
                      {revision.observacion && <p className="mt-1.5 whitespace-pre-line text-sm">{revision.observacion}</p>}
                    </div>
                    <EstadoGestion estado={revision.resultado} />
                  </>
                )}
              />
            </Seccion>

            {errorRevision && <p role="alert" className="text-sm text-destructive">{errorRevision}</p>}

            {/* Todas las acciones juntas al pie, alineadas a la derecha. */}
            {(puedeEditar || puedeRevisar) && (
              <div className="flex flex-wrap items-center justify-end gap-2 border-t border-border pt-5">
                {puedeRevisar && (
                  <Ayuda etiqueta="Sobre la revisión de la gestión">
                    <p>Revisá que la acción, la respuesta y el resultado estén correctamente registrados. Validar u observar no modifica la deuda ni confirma pagos.</p>
                    <p>Observar: indicá qué falta corregir. La gestión queda observada y se puede editar; al editarla vuelve a registrada.</p>
                    <p>Validar: confirma que la revisaste y aprobaste. Una vez validada, no se puede editar.</p>
                  </Ayuda>
                )}
                {puedeEditar && (
                  <Button type="button" variant="outline" onClick={() => setEditando(true)}>
                    <PencilSimple aria-hidden />
                    Editar
                  </Button>
                )}
                {puedeRevisar && (
                  <>
                    <Button type="button" variant="outline" disabled={validando} onClick={() => setObservando(true)}>
                      <Flag aria-hidden />
                      Observar
                    </Button>
                    <Button type="button" disabled={validando} onClick={confirmarValidacion}>
                      {validando ? <CircleNotch className="animate-spin motion-reduce:animate-none" aria-hidden /> : <Check aria-hidden />}
                      {validando ? 'Validando…' : 'Validar'}
                    </Button>
                  </>
                )}
              </div>
            )}
          </div>
        ) : null}
      </PanelLateral>

      {/* PANEL DE EDICIÓN */}
      <PresenciaPanel>{puede('registrar_acciones') && editando && detalle && (
        <EditarGestionPanel
          gestion={detalle}
          onCerrar={() => setEditando(false)}
          onActualizada={guardarActualizacion}
        />
      )}</PresenciaPanel>

      {/* FORMULARIO PARA OBSERVAR */}
      <PresenciaPanel>{puede('validar_acciones') && observando && detalle && (
        <ObservarGestionPanel
          gestionId={detalle.id}
          onCerrar={() => setObservando(false)}
          onObservada={confirmarObservacion}
        />
      )}</PresenciaPanel>
    </>
  )
}

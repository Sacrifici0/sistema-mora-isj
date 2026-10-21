import { useEffect, useState } from 'react'
import { PanelLateral, CargandoPanel, ErrorPanel, Seccion, Datos, Dato, Lista } from '@/shared/ui/PanelLateral'
import { obtenerGestion } from '../api/gestiones'
import type { DetalleGestion } from '../types/gestiones'
import { formatearFechaHora, SIN_DATO } from '@/shared/lib/formato'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import { EstadoGestion } from './TablaGestiones'

export function DetalleGestionPanel({ gestionId, onCerrar }: { gestionId: number | null; onCerrar: () => void }) {
  const [resultado, setResultado] = useState<{ id: number; detalle?: DetalleGestion; error?: string } | null>(null)
  const cargando = gestionId !== null && resultado?.id !== gestionId

  useEffect(() => {
    if (gestionId === null) return
    let vigente = true
    obtenerGestion(gestionId).then(
      d => {
        if (vigente) setResultado({ id: gestionId, detalle: d })
      },
      (e: unknown) => {
        if (vigente) setResultado({ id: gestionId, error: e instanceof Error ? e.message : 'No se pudo cargar el detalle de la gestión.' })
      }
    )
    return () => {
      vigente = false
    }
  }, [gestionId])

  const detalle = resultado?.id === gestionId ? resultado.detalle : undefined
  const error = resultado?.id === gestionId ? resultado.error : undefined

  return (
    <PanelLateral
      abierto={gestionId !== null}
      idTitulo="titulo-detalle-gestion"
      titulo="Detalle de gestión"
      etiquetaCerrar="Cerrar detalle"
      onCerrar={onCerrar}
      subtitulo={detalle ? (
        <>
          {detalle.deuda.contribuyente?.nombre ?? SIN_DATO} · Padrón <span className="font-mono">{detalle.deuda.cm ?? SIN_DATO}</span>
        </>
      ) : undefined}
    >
      {cargando ? (
        <CargandoPanel etiqueta="Cargando detalle" />
      ) : error ? (
        <ErrorPanel mensaje={error} />
      ) : detalle ? (
        <div className="space-y-7">
          <Seccion titulo="Gestión">
            <Datos>
              <Dato etiqueta="Fecha y hora" valor={formatearFechaHora(detalle.fecha_hora)} />
              <Dato etiqueta="Acción" valor={detalle.tipo_accion?.nombre} />
              <Dato etiqueta="Canal" valor={detalle.canal?.nombre} />
              <Dato
                etiqueta="Contacto"
                valor={detalle.contacto ? `${etiquetaEstado(detalle.contacto.tipo)}: ${detalle.contacto.valor}` : null}
              />
              <Dato etiqueta="Respuesta" valor={detalle.hubo_respuesta ? 'Hubo respuesta' : 'Sin respuesta'} />
              <Dato etiqueta="Resultado" valor={detalle.resultado ? etiquetaEstado(detalle.resultado) : null} />
              <dt className="text-muted-foreground">Estado</dt>
              <dd>
                <EstadoGestion estado={detalle.estado} />
              </dd>
            </Datos>
          </Seccion>
          <Seccion titulo="Responsable">
            <Datos>
              <Dato etiqueta="Realizada por" valor={detalle.usuario?.nombre} />
            </Datos>
          </Seccion>
          <Seccion titulo="Descripción">
            <p className="whitespace-pre-line text-sm">{detalle.descripcion || 'Sin descripción.'}</p>
          </Seccion>
          <Seccion titulo={`Revisiones (${detalle.revisiones.length})`}>
            <p className="mb-3 text-xs text-muted-foreground">Las observaciones se agregan como revisiones: el registro original de la gestión no se modifica.</p>
            <Lista
              items={detalle.revisiones}
              vacio="Todavía no tiene revisiones."
              render={(revision) => (
                <>
                  <div className="min-w-0">
                    <div>{revision.usuario?.nombre ?? SIN_DATO}</div>
                    <div className="text-xs text-muted-foreground tabular-nums">{formatearFechaHora(revision.fecha_hora)}</div>
                    {revision.observacion && <p className="mt-1.5 whitespace-pre-line">{revision.observacion}</p>}
                  </div>
                  <EstadoGestion estado={revision.resultado} />
                </>
              )}
            />
          </Seccion>
        </div>
      ) : null}
    </PanelLateral>
  )
}

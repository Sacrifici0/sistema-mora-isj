import { useEffect, useState } from 'react'
import { PanelLateral, CargandoPanel, ErrorPanel, Seccion, Datos, Dato } from '@/shared/ui/PanelLateral'
import { obtenerSincronizacion } from '../api/sincronizacion'
import type { DetalleSincronizacion, ErrorSincronizacion } from '../types/sincronizacion'
import { formatearEntero, formatearFechaHora } from '@/shared/lib/formato'
import { etiquetaErrorSincronizacion } from '@/shared/lib/etiquetas'
import { EstadoBadge } from './EstadoBadge'

function ListaErrores({ errores, total }: { errores: ErrorSincronizacion[]; total: number }) {
  return (
    <>
      <ul className="divide-y divide-border border-y border-border">
        {errores.map(e => (
        <li key={e.id} className="py-2.5 text-sm">
          <div className="flex flex-wrap items-baseline gap-x-2">
            <span className="font-medium">{etiquetaErrorSincronizacion(e.tipo)}</span>
            {e.clave && <span className="font-mono text-xs text-muted-foreground">Clave {e.clave}</span>}
            {e.pagina !== null && <span className="text-xs text-muted-foreground">Página {e.pagina}</span>}
          </div>
          <p className="mt-0.5 text-muted-foreground">{e.mensaje}</p>
        </li>
        ))}
      </ul>
      {total > errores.length && (
        <p className="mt-2 text-xs text-muted-foreground">
          Se muestran los primeros {formatearEntero(errores.length)} de {formatearEntero(total)} errores.
        </p>
      )}
    </>
  )
}

export function DetalleSincronizacionPanel({ sincronizacionId, onCerrar }: { sincronizacionId: number | null; onCerrar: () => void }) {
  const [resultado, setResultado] = useState<{ id: number; detalle?: DetalleSincronizacion; error?: string } | null>(null)
  const cargando = sincronizacionId !== null && resultado?.id !== sincronizacionId

  useEffect(() => {
    if (sincronizacionId === null) return

    let vigente = true
    obtenerSincronizacion(sincronizacionId).then(
      d => {
        if (vigente) setResultado({ id: sincronizacionId, detalle: d })
      },
      (e: unknown) => {
        if (vigente) setResultado({ id: sincronizacionId, error: e instanceof Error ? e.message : 'No se pudo cargar el detalle de la sincronización.' })
      }
    )

    return () => {
      vigente = false
    }
  }, [sincronizacionId])

  const detalle = resultado?.id === sincronizacionId ? resultado.detalle : undefined
  const error = resultado?.id === sincronizacionId ? resultado.error : undefined

  const s = detalle?.data

  return (
    <PanelLateral
      abierto={sincronizacionId !== null}
      idTitulo="titulo-detalle-sincronizacion"
      titulo="Detalle de la sincronización"
      subtitulo={s ? `${s.endpoint ?? 'Sin endpoint'} · ${formatearFechaHora(s.fecha_inicio)}` : undefined}
      etiquetaCerrar="Cerrar detalle"
      onCerrar={onCerrar}
    >
      {cargando ? (
        <CargandoPanel etiqueta="Cargando detalle" />
      ) : error ? (
        <ErrorPanel mensaje={error} />
      ) : detalle && s ? (
      <div className="space-y-7">
        <Seccion titulo="Ejecución">
          <Datos>
            <Dato etiqueta="Inicio" valor={formatearFechaHora(s.fecha_inicio)} />
            <Dato etiqueta="Fin" valor={formatearFechaHora(s.fecha_fin)} />
            <Dato etiqueta="Tipo" valor={s.tipo === 'prueba' ? 'Prueba de conexión' : 'Completa'} />
            <Dato etiqueta="Disparada por" valor={s.disparo === 'automatico' ? 'Ejecución automática' : s.usuario?.nombre ?? 'Sin usuario'} />
            <Dato etiqueta="Origen" valor={s.origen} />
            <Dato etiqueta="Endpoint" valor={s.endpoint} mono />
            <dt className="text-muted-foreground">Estado</dt>
            <dd><EstadoBadge estado={s.estado} /></dd>
            <Dato etiqueta="Detalle" valor={s.detalle_error} />
          </Datos>
        </Seccion>

        <Seccion titulo="Registros">
          <Datos>
            <Dato etiqueta="Recibidos" valor={formatearEntero(s.cantidad_registros)} numerico />
            <Dato etiqueta="Creados" valor={formatearEntero(s.cantidad_creados)} numerico />
            <Dato etiqueta="Actualizados" valor={formatearEntero(s.cantidad_actualizados)} numerico />
            <Dato etiqueta="Sin cambios" valor={formatearEntero(s.cantidad_sin_cambios)} numerico />
            <Dato etiqueta="Duplicados" valor={formatearEntero(s.cantidad_duplicados)} numerico />
            <Dato etiqueta="Ausentes" valor={formatearEntero(s.cantidad_ausentes)} numerico />
            <Dato etiqueta="Errores" valor={formatearEntero(s.cantidad_errores)} numerico />
          </Datos>
        </Seccion>

        <Seccion titulo="Errores">
          {detalle.errores.data.length === 0 ? (
            <p className="text-sm text-muted-foreground">La sincronización no registró errores.</p>
          ) : (
            <ListaErrores errores={detalle.errores.data} total={detalle.errores.total} />
          )}
        </Seccion>
      </div>
      ) : null}
    </PanelLateral>
  )
}

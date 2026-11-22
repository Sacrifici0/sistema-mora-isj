import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { ArrowRight } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { formatearFecha, formatearFechaHora, SIN_DATO } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import { CargandoPanel, Dato, Datos, ErrorPanel, Lista, PanelLateral, Seccion } from '@/shared/ui/PanelLateral'
import { obtenerCobro, type DetalleCobro } from './api'

export function DetalleCobroPanel({ cobroId, onCerrar }: { cobroId: number | null; onCerrar: () => void }) {
  const [resultado, setResultado] = useState<{ id: number; detalle?: DetalleCobro; error?: string } | null>(null)
  const cargando = cobroId !== null && resultado?.id !== cobroId

  useEffect(() => {
    if (cobroId === null) return
    let vigente = true
    obtenerCobro(cobroId).then(
      detalle => { if (vigente) setResultado({ id: cobroId, detalle }) },
      (e: unknown) => { if (vigente) setResultado({ id: cobroId, error: e instanceof Error ? e.message : 'No se pudo cargar el cobro.' }) },
    )
    return () => { vigente = false }
  }, [cobroId])

  const detalle = resultado?.id === cobroId ? resultado.detalle : undefined
  const error = resultado?.id === cobroId ? resultado.error : undefined

  return (
    <PanelLateral
      abierto={cobroId !== null}
      idTitulo="titulo-detalle-cobro"
      titulo="Detalle del cobro"
      etiquetaCerrar="Cerrar detalle"
      onCerrar={onCerrar}
      subtitulo={detalle ? <><span className="font-mono">CM {detalle.cm}</span> · Cobro {detalle.numero_cobro}</> : undefined}
    >
      {cargando ? <CargandoPanel etiqueta="Cargando cobro" />
        : error ? <ErrorPanel mensaje={error} />
        : detalle ? (
          <div className="space-y-7">
            <Seccion titulo="Cobro">
              <Datos>
                <Dato etiqueta="Motivo">
                  <Badge variant={detalle.es_pago ? 'exito' : 'advertencia'}>{detalle.es_pago ? 'Pago' : 'Otro motivo'}</Badge>
                  {!detalle.es_pago && <span className="mt-1 block text-xs text-muted-foreground">{detalle.motivo_anulacion ?? 'Motivo no informado'}. No cuenta como pago.</span>}
                </Dato>
                <Dato etiqueta="Importe" valor={detalle.importe_informado === null ? null : formatearImporte(detalle.importe_informado)} numerico />
                <Dato etiqueta="Fecha y hora" valor={`${formatearFecha(detalle.fecha_cobro)}${detalle.hora_cobro ? `, ${detalle.hora_cobro.slice(0, 5)}` : ''}`} numerico />
                <Dato etiqueta="N.º de cobro" valor={detalle.numero_cobro} mono />
                <Dato etiqueta="Origen" valor={detalle.fuente.nombre} />
              </Datos>
              {detalle.otros_padrones > 0 && <p className="mt-3 text-sm text-muted-foreground">El mismo número de cobro incluye {detalle.otros_padrones === 1 ? 'otro padrón' : `otros ${detalle.otros_padrones} padrones`}.</p>}
            </Seccion>

            <Seccion titulo="Padrón">
              <Datos>
                <Dato etiqueta="CM" valor={`CM ${detalle.cm}`} mono />
                <Dato etiqueta="Número de padrón" valor={detalle.numero_padron} />
                <Dato etiqueta="Contribuyente">
                  {detalle.contribuyente
                    ? <Link to={`/contribuyentes/${detalle.contribuyente.id}`} className="font-medium underline-offset-2 hover:text-marca-texto hover:underline">{detalle.contribuyente.nombre ?? 'Nombre no informado'}</Link>
                    : detalle.padron_id === null ? 'Padrón pendiente de vinculación' : SIN_DATO}
                </Dato>
              </Datos>
              {detalle.deuda_id !== null && <Button variant="outline" className="mt-4" asChild><Link to={`/cartera/${detalle.deuda_id}`}><ArrowRight aria-hidden />Ver deuda</Link></Button>}
            </Seccion>

            {detalle.incidencias.length > 0 && (
              <Seccion titulo="Incidencias de la consulta">
                <ul className="list-disc space-y-1 pl-5 text-sm">{detalle.incidencias.map((texto, i) => <li key={i}>{texto}</li>)}</ul>
              </Seccion>
            )}

            <Seccion titulo={`Gestiones del padrón (${detalle.gestiones.length})`}>
              <Lista
                items={detalle.gestiones}
                vacio="El padrón no tiene gestiones registradas."
                render={g => (
                  <>
                    <div className="min-w-0">
                      <Link to={`/gestiones/${g.id}`} className="font-medium underline-offset-2 hover:text-marca-texto hover:underline">{g.tipo_accion ?? 'Gestión'}</Link>
                      <div className="text-xs text-muted-foreground tabular-nums">{formatearFechaHora(g.fecha_hora)} · {g.anterior_al_cobro ? 'antes del cobro' : 'después del cobro'}</div>
                    </div>
                    <Badge variant={g.estado === 'VALIDADA' ? 'exito' : g.estado === 'OBSERVADA' ? 'advertencia' : 'outline'}>{etiquetaEstado(g.estado)}</Badge>
                  </>
                )}
              />
            </Seccion>
          </div>
        ) : null}
    </PanelLateral>
  )
}

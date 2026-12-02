import { useEffect, useState } from 'react'
import { PanelLateral, CargandoPanel, ErrorPanel, Seccion, Datos, Dato } from '@/shared/ui/PanelLateral'
import { obtenerRegistroAuditoria } from '../api/auditoria'
import type { DetalleAuditoria } from '../types/auditoria'
import { SIN_DATO, formatearFechaHora } from '@/shared/lib/formato'
import { fechaVisible } from '@/shared/lib/fecha'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado, etiquetaOperacionAuditoria, etiquetaEntidadAuditoria } from '@/shared/lib/etiquetas'
import { ResultadoBadge } from './TablaAuditoria'

/** Las listas de textos (por ejemplo, los segmentos de un tipo de acción) van una por línea. */
function aTexto(valor: unknown): string {
  if (valor === null || valor === undefined) return SIN_DATO
  if (valor === true || valor === 'true') return 'Sí'
  if (valor === false || valor === 'false') return 'No'
  if (typeof valor === 'string') {
    if (/^\d{4}-\d{2}-\d{2}$/.test(valor)) return fechaVisible(valor) || valor
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:\d{2})?$/.test(valor) && Number.isFinite(Date.parse(valor))) {
      return formatearFechaHora(valor)
    }
    return valor
  }
  if (Array.isArray(valor)) {
    return valor.length > 0 ? valor.map(aTexto).join('\n') : 'Ninguno'
  }
  // Un objeto se lee mejor como «campo: valor», uno por línea, que como JSON.
  if (typeof valor === 'object') return Object.entries(valor).map(([clave, v]) => `${etiquetaEstado(clave)}: ${aTexto(v)}`).join('\n') || 'Ninguno'
  return String(valor)
}

type Cambio = {
  campo: string
  antes: string
  despues: string
  cambio: boolean
}

function compararValores(antes: Record<string, unknown> | null, despues: Record<string, unknown> | null): Cambio[] {
  const campos = Array.from(new Set([...Object.keys(antes ?? {}), ...Object.keys(despues ?? {})])).sort((a, b) => a.localeCompare(b, 'es'))
  return campos.map(campo => {
    const antesTexto = aTexto(antes?.[campo])
    const despuesTexto = aTexto(despues?.[campo])
    return {
      campo,
      antes: antesTexto,
      despues: despuesTexto,
      cambio: JSON.stringify(antes?.[campo]) !== JSON.stringify(despues?.[campo])
    }
  })
}

function TablaCambios({ cambios }: { cambios: Cambio[] }) {
  if (cambios.length === 0) {
    return <p className="text-sm text-muted-foreground">La operación no registró valores.</p>
  }

  // En un alta no hay valores previos: alcanza con campo y valor, sin marcar todo como modificado.
  const alta = cambios.every(c => c.antes === SIN_DATO)
  const celda = 'whitespace-pre-line px-3 py-2.5 leading-5 [overflow-wrap:anywhere]'
  return (
    <div className="border-y border-border">
      <table className="w-full table-fixed border-collapse text-sm">
        <thead className="tabla-encabezado">
          <tr>
            <th scope="col" className="w-36 px-3 py-2.5 text-left">Campo</th>
            {alta ? <th scope="col" className="px-3 py-2.5 text-left">Valor</th> : <>
              <th scope="col" className="px-3 py-2.5 text-left">Antes</th>
              <th scope="col" className="px-3 py-2.5 text-left">Después</th>
            </>}
          </tr>
        </thead>
        <tbody>
          {cambios.map(c => (
            <tr key={c.campo} className={cn('border-b border-border align-top last:border-b-0', !alta && c.cambio && 'bg-primary/5')}>
              <th scope="row" className="px-3 py-2.5 text-left font-normal text-muted-foreground">
                {etiquetaEstado(c.campo)}
              </th>
              {alta ? <td className={celda}>{c.despues}</td> : <>
                <td className={cn(celda, c.cambio && 'text-muted-foreground')}>{c.antes}</td>
                <td className={cn(celda, c.cambio && 'font-semibold')}>
                  {c.despues}
                  {c.cambio && <span className="sr-only"> (modificado)</span>}
                </td>
              </>}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

export function DetalleAuditoriaPanel({ registroId, onCerrar }: { registroId: number | null; onCerrar: () => void }) {
  const [resultado, setResultado] = useState<{ id: number; detalle?: DetalleAuditoria; error?: string } | null>(null)
  const cargando = registroId !== null && resultado?.id !== registroId

  useEffect(() => {
    if (registroId === null) return

    let vigente = true
    obtenerRegistroAuditoria(registroId).then(
      d => {
        if (vigente) setResultado({ id: registroId, detalle: d })
      },
      (e: unknown) => {
        if (vigente) setResultado({ id: registroId, error: e instanceof Error ? e.message : 'No se pudo cargar el detalle de la operación.' })
      }
    )

    return () => {
      vigente = false
    }
  }, [registroId])

  const detalle = resultado?.id === registroId ? resultado.detalle : undefined
  const error = resultado?.id === registroId ? resultado.error : undefined

  return (
    <PanelLateral
      abierto={registroId !== null}
      idTitulo="titulo-detalle-auditoria"
      titulo="Detalle de la operación"
      etiquetaCerrar="Cerrar detalle"
      onCerrar={onCerrar}
      subtitulo={detalle ? `${etiquetaOperacionAuditoria(detalle.tipo_operacion)} · ${formatearFechaHora(detalle.fecha_hora)}` : undefined}
    >
      {cargando ? (
        <CargandoPanel etiqueta="Cargando detalle" />
      ) : error ? (
        <ErrorPanel mensaje={error} />
      ) : detalle ? (
        <div className="space-y-7">
          <Seccion titulo="Operación">
            <Datos>
              <Dato etiqueta="Fecha y hora" valor={formatearFechaHora(detalle.fecha_hora)} />
              <Dato etiqueta="Realizada por" valor={detalle.usuario?.nombre ?? 'Sistema'} />
              <Dato etiqueta="Operación" valor={etiquetaOperacionAuditoria(detalle.tipo_operacion)} />
              <Dato etiqueta="Detalle" valor={detalle.accion ? etiquetaEstado(detalle.accion) : null} />
              <Dato
                etiqueta="Registro afectado"
                valor={
                  detalle.entidad_id !== null
                    ? `${etiquetaEntidadAuditoria(detalle.entidad)} #${detalle.entidad_id}`
                    : etiquetaEntidadAuditoria(detalle.entidad)
                }
              />
              <Dato etiqueta="Resultado"><ResultadoBadge nivel={detalle.nivel} /></Dato>
              <Dato etiqueta="Origen" valor={detalle.fuente === 'SISTEMA' ? 'Sistema' : detalle.fuente === 'WEB' ? 'Interfaz web' : detalle.fuente} />
            </Datos>
          </Seccion>
          <Seccion titulo="Valores">
            <TablaCambios cambios={compararValores(detalle.valores_antes, detalle.valores_despues)} />
          </Seccion>
        </div>
      ) : null}
    </PanelLateral>
  )
}

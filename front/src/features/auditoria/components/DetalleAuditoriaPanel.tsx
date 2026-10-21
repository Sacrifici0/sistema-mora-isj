import { useEffect, useState } from 'react'
import { PanelLateral, CargandoPanel, ErrorPanel, Seccion, Datos, Dato } from '@/shared/ui/PanelLateral'
import { obtenerRegistroAuditoria } from '../api/auditoria'
import type { DetalleAuditoria } from '../types/auditoria'
import { SIN_DATO, formatearFechaHora } from '@/shared/lib/formato'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado, etiquetaOperacionAuditoria, etiquetaEntidadAuditoria } from '@/shared/lib/etiquetas'
import { ResultadoBadge } from './TablaAuditoria'

/** Las listas de textos (por ejemplo, los segmentos de un tipo de acción) van una por línea. */
function aTexto(valor: unknown): string {
  if (valor === null || valor === undefined) return SIN_DATO
  if (Array.isArray(valor) && valor.every((item) => typeof item === 'string')) {
    return valor.length > 0 ? valor.join('\n') : 'Ninguno'
  }
  return typeof valor === 'object' ? JSON.stringify(valor) : String(valor)
}

type Cambio = {
  campo: string
  antes: string
  despues: string
  cambio: boolean
}

function compararValores(antes: Record<string, unknown> | null, despues: Record<string, unknown> | null): Cambio[] {
  const campos = Array.from(new Set([...Object.keys(antes ?? {}), ...Object.keys(despues ?? {})])).sort()
  return campos.map(campo => {
    const antesTexto = aTexto(antes?.[campo])
    const despuesTexto = aTexto(despues?.[campo])
    return {
      campo,
      antes: antesTexto,
      despues: despuesTexto,
      cambio: antesTexto !== despuesTexto
    }
  })
}

function TablaCambios({ cambios }: { cambios: Cambio[] }) {
  if (cambios.length === 0) {
    return <p className="text-sm text-muted-foreground">La operación no registró valores.</p>
  }

  return (
    <table className="w-full border-collapse text-sm">
      <thead>
        <tr className="border-b border-border text-left text-xs text-muted-foreground">
          <th scope="col" className="py-2 pr-3 font-medium">Campo</th>
          <th scope="col" className="py-2 pr-3 font-medium">Antes</th>
          <th scope="col" className="py-2 font-medium">Después</th>
        </tr>
      </thead>
      <tbody>
        {cambios.map(c => (
          <tr
            key={c.campo}
            className={cn('border-b border-border align-top last:border-b-0', c.cambio && 'bg-secondary/60')}
          >
            <th scope="row" className="py-2 pr-3 text-left font-normal text-muted-foreground">
              {etiquetaEstado(c.campo)}
            </th>
            <td className="whitespace-pre-line break-words py-2 pr-3 leading-5">{c.antes}</td>
            <td className="whitespace-pre-line break-words py-2 leading-5">
              {c.despues}
              {c.cambio && <span className="sr-only"> (modificado)</span>}
            </td>
          </tr>
        ))}
      </tbody>
    </table>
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
              <Dato etiqueta="Realizada por" valor={detalle.usuario?.nombre ?? 'Sistema o sin usuario'} />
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
              <dt className="text-muted-foreground">Resultado</dt>
              <dd>
                <ResultadoBadge resultado={detalle.resultado} />
              </dd>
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


import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearFechaHora } from '@/shared/lib/formato'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import type { Gestion } from '../types/gestiones'
import { etiquetaRespuesta } from '../lib/respuestas'

const COLUMNAS: { titulo: string; oculto?: boolean }[] = [
  { titulo: 'Fecha y hora' },
  { titulo: 'Contribuyente' },
  { titulo: 'Acción' },
  { titulo: 'Responsable' },
  { titulo: 'Respuesta' },
  { titulo: 'Estado' },
  { titulo: 'Detalle', oculto: true },
]

export function EstadoGestion({ estado }: { estado: string }) {
  return (
    <Badge
      variant={estado === 'VALIDADA' ? 'secondary' : 'outline'}
      className={cn(
        'rounded-sm',
        estado === 'OBSERVADA' && 'border-peligro/40 text-peligro',
      )}
    >
      {etiquetaEstado(estado)}
    </Badge>
  )
}

export function TablaGestiones({
  filas,
  cargando,
  onVerDetalle,
}: {
  filas: Gestion[]
  cargando: boolean
  onVerDetalle: (id: number) => void
}) {
  return (
    <div className="max-h-[calc(100svh-13rem)] overflow-auto border-y border-border bg-card">
      <table className="w-full min-w-[54rem] border-collapse text-sm">
        <thead>
          <tr className="sticky top-0 z-10 border-b border-border bg-card">
            {COLUMNAS.map(({ titulo, oculto }) => (
              <th
                key={titulo}
                scope="col"
                className="whitespace-nowrap px-2.5 py-2.5 text-left text-xs font-medium text-muted-foreground"
              >
                {oculto ? (
                  <span className="sr-only">{titulo}</span>
                ) : (
                  titulo
                )}
              </th>
            ))}
          </tr>
        </thead>

        <tbody>
          {cargando &&
            Array.from({ length: 8 }).map((_, i) => (
              <tr
                key={i}
                className="border-b border-border last:border-b-0"
              >
                {COLUMNAS.map((columna) => (
                  <td
                    key={columna.titulo}
                    className="px-2.5 py-3"
                  >
                    <Skeleton className="h-3.5 w-full" />
                    <Skeleton className="mt-2 h-3 w-2/3" />
                  </td>
                ))}
              </tr>
            ))}

          {!cargando && filas.length === 0 && (
            <tr>
              <td
                colSpan={COLUMNAS.length}
                className="px-3 py-12 text-center"
              >
                <p className="font-medium">
                  No hay gestiones registradas con estos filtros.
                </p>

                <p className="mt-1 text-sm text-muted-foreground">
                  Probá con otro período o quitá alguno de los filtros aplicados.
                </p>
              </td>
            </tr>
          )}

          {!cargando &&
            filas.map((fila) => (
              <tr
                key={fila.id}
                className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60"
              >
                {/* FECHA */}
                <td className="px-2.5 py-2.5 align-top">
                  <div className="whitespace-nowrap tabular-nums">
                    {formatearFechaHora(fila.fecha_hora)}
                  </div>
                </td>

                {/* CONTRIBUYENTE, PADRÓN Y CM */}
                  <td className="px-2.5 py-2.5 align-top">
                    <div className="font-medium">
                      {fila.deuda.contribuyente?.nombre ?? SIN_DATO}
                    </div>

                    <div className="mt-1 text-xs text-muted-foreground">
                      Padrón:{' '}
                      <span className="font-mono">
                        {fila.deuda.numero_padron ?? SIN_DATO}
                      </span>
                    </div>

                    <div className="text-xs text-muted-foreground">
                      CM:{' '}
                      <span className="font-mono">
                        {fila.deuda.cm ?? SIN_DATO}
                      </span>
                    </div>
                  </td>

                {/* ACCIÓN Y CANAL */}
                <td className="px-2.5 py-2.5 align-top">
                  <div>
                    {fila.tipo_accion?.nombre ?? SIN_DATO}
                  </div>

                  <div className="text-xs text-muted-foreground">
                    {fila.canal?.nombre ?? 'Sin canal'}
                  </div>
                </td>

                {/* RESPONSABLE */}
                <td className="px-2.5 py-2.5 align-top">
                  {fila.usuario?.nombre ?? 'Sin responsable'}
                </td>

                {/* RESPUESTA */}
                <td className="px-2.5 py-2.5 align-top">
                  <div>
                    {etiquetaRespuesta(fila.respuesta)}
                  </div>
                </td>

                {/* ESTADO */}
                <td className="px-2.5 py-2.5 align-top">
                  <EstadoGestion estado={fila.estado} />
                </td>

                {/* DETALLE */}
                <td className="px-2.5 py-2 text-right align-top">
                  <Button
                    variant="ghost"
                    size="sm"
                    className="h-7 rounded-sm"
                    onClick={() => onVerDetalle(fila.id)}
                    aria-label={`Ver detalle de la gestión del ${formatearFechaHora(fila.fecha_hora)}`}
                  >
                    Ver detalle
                  </Button>
                </td>
              </tr>
            ))}
        </tbody>
      </table>
    </div>
  )
}


import { Eye } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import type { Gestion } from '../types/gestiones'

const COLUMNAS: { titulo: string; oculto?: boolean }[] = [
  { titulo: 'Fecha' },
  { titulo: 'Contribuyente' },
  { titulo: 'Acción' },
  { titulo: 'Responsable' },
  { titulo: 'Estado' },
  { titulo: 'Detalle', oculto: true },
]

/** OBSERVADA pide una corrección y se puede editar: es advertencia, no falla. Peligro queda para errores. */
const VARIANTE_ESTADO: Record<string, 'exito' | 'advertencia'> = { VALIDADA: 'exito', OBSERVADA: 'advertencia' }

export function EstadoGestion({ estado }: { estado: string }) {
  return <Badge variant={VARIANTE_ESTADO[estado] ?? 'outline'}>{etiquetaEstado(estado)}</Badge>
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
    <div className="overflow-x-auto">
      <table className="w-full min-w-[54rem] border-collapse text-sm">
        <thead className="tabla-encabezado">
          <tr>
            {COLUMNAS.map(({ titulo, oculto }) => (
              <th
                key={titulo}
                scope="col"
                className="whitespace-nowrap px-2.5 py-2.5 text-left"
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
                  No hay gestiones con estos filtros.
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
                <td className="px-2.5 py-2.5 align-middle">
                  <span className="tabular-nums">{formatearFecha(fila.fecha_hora)}</span>
                </td>

                {/* CONTRIBUYENTE Y PADRÓN */}
                <td className="px-2.5 py-2.5 align-middle">
                  <div className="font-medium">
                    {fila.deuda.contribuyente?.nombre ?? SIN_DATO}
                  </div>
                </td>

                {/* ACCIÓN Y CANAL */}
                <td className="px-2.5 py-2.5 align-middle">
                  <div>
                    {fila.tipo_accion?.nombre ?? SIN_DATO}
                  </div>
                </td>

                {/* RESPONSABLE */}
                <td className="px-2.5 py-2.5 align-middle">
                  {fila.usuario?.nombre ?? 'Sin responsable'}
                </td>

                {/* ESTADO */}
                <td className="px-2.5 py-2.5 align-middle">
                  <EstadoGestion estado={fila.estado} />
                </td>

                {/* DETALLE */}
                <td className="px-2.5 py-2.5 text-right align-middle">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => onVerDetalle(fila.id)}
                    aria-label={`Ver detalle de la gestión del ${formatearFechaHora(fila.fecha_hora)}`}
                  >
                    <Eye aria-hidden />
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

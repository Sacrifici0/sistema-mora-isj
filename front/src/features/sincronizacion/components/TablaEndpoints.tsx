import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearEntero, formatearFechaHora } from '@/shared/lib/formato'
import { cn } from '@/shared/lib/utils'
import { EstadoBadge } from './EstadoBadge'
import type { EndpointSincronizado, Sincronizacion } from '../types/sincronizacion'

const COLUMNAS: { titulo: string; alineacion?: 'derecha'; oculto?: boolean }[] = [
  { titulo: 'Endpoint' },
  { titulo: 'Origen' },
  { titulo: 'Estado' },
  { titulo: 'Fecha' },
  { titulo: 'Registros', alineacion: 'derecha' },
  { titulo: 'Creados', alineacion: 'derecha' },
  { titulo: 'Actualizados', alineacion: 'derecha' },
  { titulo: 'Sin cambios', alineacion: 'derecha' },
  { titulo: 'Errores', alineacion: 'derecha' },
  { titulo: 'Detalle', oculto: true }
]

export function TablaEndpoints({ endpoints, enCurso, cargando, onVerDetalle }: { endpoints: EndpointSincronizado[]; enCurso: Sincronizacion[]; cargando: boolean; onVerDetalle: (id: number) => void }) {
  return (
    <div className="overflow-x-auto border-y border-border bg-card">
      <table className="w-full min-w-[56rem] border-collapse text-sm">
        <thead>
          <tr className="sticky top-0 z-10 border-b border-border bg-card">
            {COLUMNAS.map(({ titulo, oculto, alineacion }) => (
              <th
                key={titulo}
                scope="col"
                className={cn('whitespace-nowrap px-2.5 py-2.5 text-left text-xs font-medium text-muted-foreground', alineacion === 'derecha' && 'text-right')}
              >
                {oculto ? <span className="sr-only">{titulo}</span> : titulo}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {cargando && endpoints.length === 0 && Array.from({ length: 6 }).map((_, i) => (
            <tr key={i} className="border-b border-border last:border-b-0">
              {COLUMNAS.map(c => (
                <td key={c.titulo} className="px-2.5 py-3">
                  <Skeleton className="h-3.5 w-full" />
                </td>
              ))}
            </tr>
          ))}
          {endpoints.map(endpoint => {
            const fila = enCurso.find(s => s.endpoint === endpoint.endpoint) ?? endpoint.ultima
            return (
              <tr key={endpoint.endpoint} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
                <td className="px-2.5 py-2.5 align-top">
                  <div>{endpoint.nombre}</div>
                  <div className="font-mono text-xs text-muted-foreground">{endpoint.endpoint}</div>
                </td>
                <td className="px-2.5 py-2.5 align-top">
                  {endpoint.origen}
                </td>
                <td className="px-2.5 py-2.5 align-top">
                  {fila ? <EstadoBadge estado={fila.estado} /> : <span className="text-muted-foreground">Nunca sincronizado</span>}
                </td>
                <td className="px-2.5 py-2.5 align-top whitespace-nowrap tabular-nums">
                  {formatearFechaHora(fila?.fecha_inicio ?? null)}
                </td>
                <td className="px-2.5 py-2.5 align-top text-right tabular-nums">
                  {fila ? formatearEntero(fila.cantidad_registros) : SIN_DATO}
                </td>
                <td className="px-2.5 py-2.5 align-top text-right tabular-nums">
                  {fila ? formatearEntero(fila.cantidad_creados) : SIN_DATO}
                </td>
                <td className="px-2.5 py-2.5 align-top text-right tabular-nums">
                  {fila ? formatearEntero(fila.cantidad_actualizados) : SIN_DATO}
                </td>
                <td className="px-2.5 py-2.5 align-top text-right tabular-nums">
                  {fila ? formatearEntero(fila.cantidad_sin_cambios) : SIN_DATO}
                </td>
                <td className={cn('px-2.5 py-2.5 align-top text-right tabular-nums', (fila?.cantidad_errores ?? 0) > 0 && 'text-destructive')}>
                  {fila ? formatearEntero(fila.cantidad_errores) : SIN_DATO}
                </td>
                <td className="px-2.5 py-2 text-right align-top">
                  {fila && (
                    <Button
                      variant="ghost"
                      size="sm"
                      className="h-7 rounded-sm"
                      onClick={() => onVerDetalle(fila.id)}
                      aria-label={`Ver detalle de ${endpoint.nombre} (${endpoint.origen})`}
                    >
                      Ver detalle
                    </Button>
                  )}
                </td>
              </tr>
            )
          })}
        </tbody>
      </table>
    </div>
  )
}

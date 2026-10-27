import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearEntero, formatearFechaHora } from '@/shared/lib/formato'
import { cn } from '@/shared/lib/utils'
import { EstadoBadge } from './EstadoBadge'
import type { Sincronizacion } from '../types/sincronizacion'

const COLUMNAS: { titulo: string; derecha?: boolean; oculto?: boolean }[] = [
  { titulo: 'Inicio' },
  { titulo: 'Fin' },
  { titulo: 'Tipo' },
  { titulo: 'Origen' },
  { titulo: 'Endpoint' },
  { titulo: 'Estado' },
  { titulo: 'Registros', derecha: true },
  { titulo: 'Errores', derecha: true },
  { titulo: 'Disparada por' },
  { titulo: 'Detalle', oculto: true }
]

export function HistorialSincronizaciones({ filas, cargando, onVerDetalle }: { filas: Sincronizacion[]; cargando: boolean; onVerDetalle: (id: number) => void }) {
  return (
    <div className="max-h-[calc(100svh-13rem)] overflow-auto border-y border-border bg-card">
      <table className="w-full min-w-[56rem] border-collapse text-sm">
        <thead>
          <tr className="sticky top-0 z-10 border-b border-border bg-card">
            {COLUMNAS.map(({ titulo, derecha, oculto }) => (
              <th key={titulo} scope="col" className={cn('whitespace-nowrap px-2.5 py-2.5 text-left text-xs font-medium text-muted-foreground', derecha && 'text-right')}>
                {oculto ? <span className="sr-only">{titulo}</span> : titulo}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {cargando && Array.from({ length: 8 }).map((_, i) => (
            <tr key={i} className="border-b border-border last:border-b-0">
              {COLUMNAS.map(c => (
                <td key={c.titulo} className="px-2.5 py-3">
                  <Skeleton className="h-3.5 w-full" />
                </td>
              ))}
            </tr>
          ))}
          {!cargando && filas.length === 0 && (
            <tr>
              <td colSpan={COLUMNAS.length} className="px-3 py-12 text-center">
                <p className="font-medium">No hay sincronizaciones registradas con estos filtros.</p>
                <p className="mt-1 text-sm text-muted-foreground">Probá con otro período o quitá alguno de los filtros aplicados.</p>
              </td>
            </tr>
          )}
          {!cargando && filas.map(fila => (
            <tr key={fila.id} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
              <td className="px-2.5 py-2.5 align-top">
                <span className="whitespace-nowrap tabular-nums">{formatearFechaHora(fila.fecha_inicio)}</span>
              </td>
              <td className="px-2.5 py-2.5 align-top">
                <span className="whitespace-nowrap tabular-nums">{formatearFechaHora(fila.fecha_fin)}</span>
              </td>
              <td className="px-2.5 py-2.5 align-top">
                {fila.tipo === 'prueba' ? 'Prueba de conexión' : 'Completa'}
              </td>
              <td className="px-2.5 py-2.5 align-top">
                {fila.origen ?? SIN_DATO}
              </td>
              <td className="px-2.5 py-2.5 align-top">
                <span className="font-mono text-xs">{fila.endpoint ?? SIN_DATO}</span>
              </td>
              <td className="px-2.5 py-2.5 align-top">
                <EstadoBadge estado={fila.estado} />
                {fila.detalle_error && (
                  <div className="mt-0.5 text-xs text-muted-foreground">{fila.detalle_error}</div>
                )}
              </td>
              <td className="px-2.5 py-2.5 align-top text-right tabular-nums">
                {formatearEntero(fila.cantidad_registros)}
              </td>
              <td className="px-2.5 py-2.5 align-top text-right tabular-nums">
                {formatearEntero(fila.cantidad_errores)}
              </td>
              <td className="px-2.5 py-2.5 align-top">
                {fila.disparo === 'automatico' ? 'Automática' : (fila.usuario?.nombre ?? 'Sin usuario')}
              </td>
              <td className="px-2.5 py-2 text-right align-top">
                <Button variant="ghost" size="sm" className="h-7 rounded-sm" onClick={() => onVerDetalle(fila.id)} aria-label={`Ver detalle de la sincronización del ${formatearFechaHora(fila.fecha_inicio)}`}>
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

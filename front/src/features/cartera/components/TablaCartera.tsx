import { ArrowUpRight, DotsThree } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearFecha, formatearImporte } from '@/shared/lib/formato'
import type { FilaCartera } from '../types/cartera'

const COLUMNAS = [
  'CM',
  'Contribuyente',
  'Tipo',
  'Tributo',
  'Fuente',
  'Segmento de mora',
  'Deuda vencida',
  'Fac.',
  'Últ. gestión',
  'Contacto',
  'Convenio',
  '',
]

/** Color del badge segun el nivel del rango de mora (1 temprana, 3 tardia). */
const colorSegmento: Record<number, string> = {
  1: 'text-mora-temprana border-mora-temprana/40',
  2: 'text-mora-inicial border-mora-inicial/40',
  3: 'text-mora-tardia border-mora-tardia/50',
}

type Props = {
  filas: FilaCartera[]
  cargando: boolean
  onVerDetalle: (id: number) => void
  onVerContribuyente: (id: number) => void

}

export function TablaCartera({ filas, cargando, onVerDetalle, onVerContribuyente}: Props) {
  return (
    <div className="max-h-[calc(100svh-19rem)] overflow-auto rounded-sm border border-border">
      <table className="w-full min-w-[1100px] border-collapse text-sm">
        <thead>
          <tr className="sticky top-0 z-10 border-b border-border-strong bg-card">
            {COLUMNAS.map((columna, i) => (
              <th
                key={columna || i}
                scope="col"
                className={cn(
                  'px-3 py-2 text-left font-mono text-[10px] font-normal uppercase tracking-wider text-muted-foreground',
                  ['Deuda vencida', 'Fac.'].includes(columna) && 'text-right',
                )}
              >
                {columna}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {cargando &&
            Array.from({ length: 8 }).map((_, i) => (
              <tr key={i} className="border-b border-border/60">
                {COLUMNAS.map((_c, j) => (
                  <td key={j} className="px-3 py-2.5">
                    <Skeleton className="h-3.5 w-full" />
                  </td>
                ))}
              </tr>
            ))}

          {!cargando && filas.length === 0 && (
            <tr>
              <td colSpan={COLUMNAS.length} className="px-3 py-10 text-center text-muted-foreground">
                No hay deudas que coincidan con los filtros aplicados.
              </td>
            </tr>
          )}

          {!cargando &&
            filas.map((fila) => (
              <tr key={fila.id} className="border-b border-border/60 transition-colors hover:bg-secondary/50">
                <td className="whitespace-nowrap px-3 py-2.5 font-mono text-xs">{fila.cm}</td>
                
                  <td className="px-3 py-2.5">
                    <div className="truncate">
                      {fila.contribuyente.nombre}
                    </div>

                    <div className="mt-1 flex items-center gap-3">
                      <span className="font-mono text-[10px] text-muted-foreground">
                        {fila.contribuyente.codigo}
                      </span>

                      <button
                        type="button"
                        onClick={() => onVerContribuyente(fila.contribuyente.id)}
                        className="inline-flex items-center gap-1 whitespace-nowrap text-xs font-medium text-primary hover:underline"
                      >
                        Ver contribuyente
                        <ArrowUpRight size={12} />
                      </button>
                    </div>
                  </td>

                <td className="px-3 py-2.5">
                  <span className="rounded border border-border px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">
                    {fila.pad_tipo ?? SIN_DATO}
                  </span>
                </td>
                <td className="px-3 py-2.5 text-xs">{fila.tributo?.nombre ?? SIN_DATO}</td>
                <td className="px-3 py-2.5 text-xs text-muted-foreground">{fila.fuente?.nombre ?? SIN_DATO}</td>
                <td className="whitespace-nowrap px-3 py-2.5">
                  {fila.segmento ? (
                    <>
                      <span
                        className={cn(
                          'rounded border px-1.5 py-0.5 text-[11px]',
                          colorSegmento[fila.segmento.nivel] ?? 'text-muted-foreground border-border',
                        )}
                      >
                        {fila.segmento.nombre}
                      </span>
                      <span className="ml-2 font-mono text-[10px] text-muted-foreground">
                        {fila.dias_mora} d
                      </span>
                    </>
                  ) : (
                    SIN_DATO
                  )}
                </td>
                <td className="whitespace-nowrap px-3 py-2.5 text-right font-mono text-xs">
                  {formatearImporte(fila.importe_vencido)}
                </td>
                <td className="px-3 py-2.5 text-right font-mono text-xs text-muted-foreground">
                  {fila.facturas}
                </td>
                <td className="whitespace-nowrap px-3 py-2.5 font-mono text-[11px] text-muted-foreground">
                  {formatearFecha(fila.ultima_gestion)}
                </td>
                <td className="px-3 py-2.5 text-xs">
                  {fila.tiene_contacto ? (
                    <span className="text-accent">sí</span>
                  ) : (
                    <span className="text-muted-foreground">sin datos</span>
                  )}
                </td>
                <td className="px-3 py-2.5 text-xs">
                  {fila.tiene_convenio ? (
                    <span className="text-accent">vigente</span>
                  ) : (
                    <span className="text-muted-foreground">{SIN_DATO}</span>
                  )}
                </td>
                <td className="px-3 py-2.5 text-right">
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <span tabIndex={0} aria-label="Gestionar (no disponible)" className="inline-flex rounded-sm focus-visible:outline-2 focus-visible:outline-ring">
                        
                        <div className="flex items-center justify-end gap-1">
                          {/* Botón para consultar el detalle */}
                          <Button
                            variant="ghost"
                            size="sm"
                            className="h-7 whitespace-nowrap text-xs"
                            onClick={() => onVerDetalle(fila.id)}
                          >
                            Ver detalle
                          </Button>

                          {/* Botón de gestión: pendiente de implementación */}
                          <Tooltip>
                            <TooltipTrigger asChild>
                              <span
                                tabIndex={0}
                                aria-label="Gestionar (no disponible)"
                                className="inline-flex rounded-sm focus-visible:outline-2 focus-visible:outline-ring"
                              >
                                <Button
                                  variant="ghost"
                                  size="sm"
                                  className="h-7 whitespace-nowrap text-xs"
                                  disabled
                                >
                                  Gestionar
                                </Button>
                              </span>
                            </TooltipTrigger>
                            <TooltipContent>
                              Gestionar: pendiente de implementación
                            </TooltipContent>
                          </Tooltip>
                        </div>

                      </span>
                    </TooltipTrigger>
                    <TooltipContent>Gestionar: pendiente de implementación</TooltipContent>
                  </Tooltip>
                  <Tooltip>
                    <TooltipTrigger asChild>
                      <span tabIndex={0} aria-label="Más acciones (no disponible)" className="inline-flex rounded-sm focus-visible:outline-2 focus-visible:outline-ring">
                        <Button variant="ghost" size="icon" className="size-7" disabled aria-label="Más acciones">
                          <DotsThree className="size-4" aria-hidden />
                        </Button>
                      </span>
                    </TooltipTrigger>
                    <TooltipContent>Más acciones: pendiente de implementación</TooltipContent>
                  </Tooltip>
                </td>
              </tr>
            ))}
        </tbody>
      </table>
    </div>
  )
}

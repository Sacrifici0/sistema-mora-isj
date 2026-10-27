import type { ReactNode } from 'react'
import { Skeleton } from '@/components/ui/skeleton'
import { CircleNotch } from '@phosphor-icons/react'
import { cn } from '@/shared/lib/utils'
import { formatearFechaHora, formatearEntero, SIN_DATO } from '@/shared/lib/formato'
import { EstadoBadge } from './EstadoBadge'
import type { EstadoGeneral } from '../types/sincronizacion'

function Cifra({ etiqueta, children, destacado }: { etiqueta: string; children: ReactNode; destacado?: boolean }) {
  return (
    <div className="flex flex-col gap-0.5">
      <span className="text-xs text-muted-foreground">{etiqueta}</span>
      <span className={cn('text-sm font-medium tabular-nums', destacado && 'text-destructive')}>{children}</span>
    </div>
  )
}

export function ResumenSincronizacion({ estado, cargando }: { estado: EstadoGeneral | null; cargando: boolean }) {
  if (cargando && !estado) {
    return (
      <div className="flex flex-wrap gap-x-8 gap-y-3">
        {Array.from({ length: 5 }).map((_, i) => (
          <div key={i} className="flex flex-col gap-0.5">
            <Skeleton className="h-3 w-24" />
            <Skeleton className="h-4 w-32" />
          </div>
        ))}
      </div>
    )
  }

  const enCurso = estado?.en_curso
  const ultimaEjecucion = estado?.ultima_ejecucion
  const ultimaExitosa = estado?.ultima_exitosa
  const proximaProgramada = estado?.proxima_programada

  return (
    <div className="flex flex-wrap gap-x-8 gap-y-3">
      <Cifra etiqueta="Estado actual">
        {enCurso ? (
          <span className="inline-flex items-center gap-1.5" aria-live="polite">
            <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />
            En curso: {enCurso.endpoints.filter(e => e.estado !== 'en_curso').length} de {enCurso.endpoints.length} endpoints
          </span>
        ) : ultimaEjecucion ? (
          <EstadoBadge estado={ultimaEjecucion.estado} />
        ) : (
          'Sin ejecuciones'
        )}
      </Cifra>

      <Cifra etiqueta="Última ejecución">
        {formatearFechaHora(ultimaEjecucion?.fecha_inicio ?? null)}
      </Cifra>

      <Cifra etiqueta="Última exitosa">
        {formatearFechaHora(ultimaExitosa?.fecha_inicio ?? null)}
      </Cifra>

      <Cifra etiqueta="Próxima programada">
        {estado?.automatica ? formatearFechaHora(proximaProgramada ?? null) : 'Ejecución automática desactivada'}
      </Cifra>

      <Cifra etiqueta="Errores de la última corrida" destacado={(ultimaEjecucion?.cantidad_errores ?? 0) > 0}>
        {ultimaEjecucion ? formatearEntero(ultimaEjecucion.cantidad_errores) : SIN_DATO}
      </Cifra>
    </div>
  )
}

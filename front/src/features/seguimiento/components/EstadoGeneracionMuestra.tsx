import { CircleNotch } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import type { EstadoGeneracion } from '../types/seguimiento'

export function generacionEnCurso(
  estado: EstadoGeneracion
): boolean {
  return estado === 'pendiente' || estado === 'procesando'
}

export function EstadoGeneracionMuestra({
  estado,
}: {
  estado: EstadoGeneracion
}) {
  switch (estado) {
    case 'pendiente':
      return (
        <Badge variant="secondary">
          Pendiente
        </Badge>
      )

    case 'procesando':
      return (
        <Badge variant="secondary">
          <CircleNotch
            className="mr-1 size-3 animate-spin motion-reduce:animate-none"
            aria-hidden
          />
          Procesando
        </Badge>
      )

    case 'completada':
      return (
        <Badge variant="exito">
          Completada
        </Badge>
      )

    case 'fallida':
      return (
        <Badge
          variant="secondary"
          className="border-destructive/30 bg-destructive/10 text-destructive"
        >
          Fallida
        </Badge>
      )

    default:
      return (
        <Badge variant="secondary">
          Sin información
        </Badge>
      )
  }
}
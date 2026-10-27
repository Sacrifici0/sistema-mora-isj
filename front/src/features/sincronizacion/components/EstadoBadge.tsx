import { Badge } from '@/components/ui/badge'
import { etiquetaEstadoSincronizacion } from '@/shared/lib/etiquetas'
import type { EstadoSincronizacion } from '../types/sincronizacion'

/** Una sincronización correcta no necesita llamar la atención; un error sí. */
const variantes: Record<EstadoSincronizacion, 'outline' | 'secondary' | 'destructive'> = {
  ok: 'outline',
  en_curso: 'secondary',
  parcial: 'secondary',
  interrumpida: 'destructive',
  error: 'destructive',
}

export function EstadoBadge({ estado }: { estado: EstadoSincronizacion }) {
  return (
    <Badge variant={variantes[estado] ?? 'outline'} className="rounded-sm">
      {etiquetaEstadoSincronizacion(estado)}
    </Badge>
  )
}

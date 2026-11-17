import { formatearFecha, SIN_DATO } from '@/shared/lib/formato'

// ponytail: vive acá mientras Austin edita formato.ts; moverlo allá después.
const hora = new Intl.DateTimeFormat('es-UY', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })

/** Instante de la API (ISO en UTC) con la fecha arriba y la hora local debajo. */
export function FechaHora({ valor }: { valor: string | null }) {
  if (!valor) return <>{SIN_DATO}</>
  return (
    <time dateTime={valor} className="flex flex-col whitespace-nowrap tabular-nums">
      <span>{formatearFecha(valor)}</span>
      <span className="text-xs text-muted-foreground">{hora.format(new Date(valor))}</span>
    </time>
  )
}

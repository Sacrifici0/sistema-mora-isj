import { formatearFecha, formatearHora, SIN_DATO } from '@/shared/lib/formato'

/** Instante de la API (ISO en UTC) con la fecha arriba y la hora local debajo. */
export function FechaHora({ valor }: { valor: string | null }) {
  if (!valor) return <>{SIN_DATO}</>
  return (
    <time dateTime={valor} className="flex flex-col whitespace-nowrap tabular-nums">
      <span>{formatearFecha(valor)}</span>
      <span className="text-xs text-muted-foreground">{formatearHora(valor)}</span>
    </time>
  )
}

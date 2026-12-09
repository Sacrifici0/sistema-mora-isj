import { Link, useLocation } from 'react-router'
import { ArrowDown, ArrowUp, ArrowsDownUp, Eye, NotePencil } from '@phosphor-icons/react'
import { useAuth } from '@/shared/auth/useAuth'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearDiasMora, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { etiquetaTipoPadron } from '@/shared/lib/etiquetas'
import type { FilaCartera, FiltrosCartera } from '../types/cartera'
import { EnlaceContribuyente } from './EnlaceContribuyente'

export type OrdenCartera = NonNullable<FiltrosCartera['orden']>
type Direccion = NonNullable<FiltrosCartera['direccion']>

/** Solo lo esencial para decidir a quién gestionar; el resto está en el detalle de la deuda. */
const COLUMNAS: { titulo: string; tituloPagadas?: string; orden?: OrdenCartera; derecha?: boolean; oculto?: boolean }[] = [
  { titulo: 'Padrón' },
  { titulo: 'Contribuyente', orden: 'contribuyente' },
  { titulo: 'Origen' },
  { titulo: 'Segmento y antigüedad', orden: 'mora' },
  { titulo: 'Deuda vencida', tituloPagadas: 'Último importe informado', orden: 'importe', derecha: true },
  { titulo: 'Última gestión', tituloPagadas: 'Confirmación de pago' },
  { titulo: 'Acciones', oculto: true },
]

/** Color del segmento según el nivel del rango de mora (1 temprana, 3 tardía). */
const colorSegmento: Record<number, string> = {
  1: 'text-mora-temprana bg-mora-temprana/10',
  2: 'text-mora-inicial bg-mora-inicial/10',
  3: 'text-mora-tardia bg-mora-tardia/10',
}

type Props = {
  pagadas?: boolean
  filas: FilaCartera[]
  cargando: boolean
  orden: OrdenCartera
  direccion: Direccion
  onOrdenar: (orden: OrdenCartera) => void
  onGestionar: (id: number) => void
}

export function TablaCartera({ filas, cargando, pagadas = false, orden, direccion, onOrdenar, onGestionar }: Props) {
  const { search } = useLocation()
  const { puede } = useAuth()
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[48rem] border-collapse text-sm">
        <thead className="tabla-encabezado">
          <tr>
            {COLUMNAS.map(({ titulo, tituloPagadas, orden: columna, derecha, oculto }) => {
              const texto = pagadas ? tituloPagadas ?? titulo : titulo
              const activa = columna === orden
              const Flecha = !activa ? ArrowsDownUp : direccion === 'asc' ? ArrowUp : ArrowDown
              return (
                <th
                  key={titulo}
                  scope="col"
                  aria-sort={columna ? (activa ? (direccion === 'asc' ? 'ascending' : 'descending') : 'none') : undefined}
                  className={cn('whitespace-nowrap px-3 py-2.5 text-left', derecha && 'text-right')}
                >
                  {oculto ? <span className="sr-only">{titulo}</span> : columna ? (
                    <button
                      type="button"
                      onClick={() => onOrdenar(columna)}
                      className={cn('inline-flex items-center gap-1.5 rounded-sm hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring', activa && 'text-marca-texto')}
                    >
                      {texto}
                      <Flecha className={cn('size-3.5', !activa && 'opacity-50')} aria-hidden />
                    </button>
                  ) : texto}
                </th>
              )
            })}
          </tr>
        </thead>
        <tbody>
          {cargando &&
            Array.from({ length: 8 }).map((_, i) => (
              <tr key={i} className="border-b border-border last:border-b-0">
                {COLUMNAS.map(({ titulo }) => (
                  <td key={titulo} className="px-3 py-3"><Skeleton className="h-3.5 w-full" /></td>
                ))}
              </tr>
            ))}

          {!cargando &&
            filas.map((fila) => (
              <tr key={fila.id} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
                <td className="whitespace-nowrap px-3 py-3">
                  <span className="font-mono text-xs">CM {fila.cm}</span>{' '}
                  <span className="text-xs text-muted-foreground">{fila.institucional ? fila.pad_tipo ?? '' : etiquetaTipoPadron(fila.pad_tipo)}</span>
                  {fila.revision_pendientes_abierta && <span className="block text-xs font-medium text-amber-800">Requiere revisión</span>}
                </td>

                <td className="px-3 py-3">
                  <div className="max-w-[18rem] truncate font-medium"><EnlaceContribuyente id={fila.contribuyente.id} nombre={fila.institucional ? fila.persona_informada : fila.contribuyente.nombre} /></div>
                </td>

                <td className="px-3 py-3">
                  {fila.fuente?.nombre ?? <span className="text-muted-foreground">Sin origen informado</span>}
                </td>

                <td className="whitespace-nowrap px-3 py-3">
                  {fila.segmentos_mora.length > 0 ? <span className="flex items-center gap-2">
                    {fila.segmentos_mora.map(segmento => (
                      <span key={segmento.nivel} className={cn('inline-block rounded-full px-2 text-xs font-semibold leading-5', colorSegmento[segmento.nivel] ?? 'bg-muted text-muted-foreground')}>
                        {segmento.nombre}
                      </span>
                    ))}
                    <span className="text-xs text-muted-foreground tabular-nums">{formatearDiasMora(fila.dias_mora)}</span>
                  </span> : <span className="text-muted-foreground">Sin segmento</span>}
                </td>

                <td className="whitespace-nowrap px-3 py-3 text-right font-medium tabular-nums">
                  {formatearImporte(fila.importe_vencido)}
                </td>

                <td className="whitespace-nowrap px-3 py-3 tabular-nums">
                  {fila.estado === 'pagada'
                    ? <><span className="font-medium">Pagada {fila.pago_confirmado_en ? formatearFechaHora(fila.pago_confirmado_en) : ''}</span>
                      {fila.pago_confirmado_por && <span className="block text-xs text-muted-foreground">{fila.pago_confirmado_por}</span>}</>
                    : fila.ultima_gestion ? formatearFecha(fila.ultima_gestion) : <span className="text-muted-foreground">{fila.cantidad_gestiones === 0 ? 'Sin gestiones' : SIN_DATO}</span>}
                </td>

                <td className="whitespace-nowrap px-3 py-3 text-right">
                  <div className="flex items-center justify-end gap-1.5">
                    <Button variant="outline" size="sm" asChild>
                      <Link to={`/cartera/${fila.id}${search}`}><Eye aria-hidden />Ver detalle</Link>
                    </Button>
                    {fila.estado !== 'pagada' && puede('registrar_acciones') && (
                      <Button size="sm" onClick={() => onGestionar(fila.id)}>
                        <NotePencil aria-hidden />Gestionar
                      </Button>
                    )}
                  </div>
                </td>
              </tr>
            ))}
        </tbody>
      </table>
    </div>
  )
}

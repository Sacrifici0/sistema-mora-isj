import { Eye } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { FechaHora } from '@/shared/ui/FechaHora'
import { formatearFechaHora } from '@/shared/lib/formato'
import { EstadoGestion } from './TablaGestiones'
import type { AccionDeuda } from '@/features/cartera/types/cartera'

export function GestionesFicha({ titulo, gestiones, seleccionar }: { titulo: string; gestiones: AccionDeuda[]; seleccionar: (id: number) => void }) {
  return <section className="space-y-3 px-4 py-5 sm:px-6"><h3 className="flex items-center gap-2 font-heading text-lg font-semibold">{titulo}{gestiones.length > 0 && <span className="rounded-full bg-muted px-2 text-sm tabular-nums">{gestiones.length}</span>}</h3>
    {!gestiones.length && <p className="text-sm text-muted-foreground">Sin gestiones realizadas.</p>}
    <ul className="ml-1 divide-y divide-border border-l border-border">{gestiones.map(g => <li key={g.id} className="grid grid-cols-2 items-start gap-x-4 gap-y-3 py-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,.8fr)_auto] lg:items-center max-lg:pl-4">
      <div className="relative col-span-2 min-w-0 lg:col-span-1 lg:pl-4">
        <span aria-hidden="true" className="absolute -left-4 top-3 size-2 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary lg:left-0" />
        <div className="min-w-0"><p className="break-words font-heading text-base font-semibold">{g.tipo_accion?.nombre ?? g.canal?.nombre ?? 'Gestión'}</p>
          {g.canal?.nombre && g.tipo_accion?.nombre && g.canal.nombre !== g.tipo_accion.nombre && <p className="text-sm text-muted-foreground">Canal: {g.canal.nombre}</p>}
        </div>
      </div>
      <div className="space-y-1 text-sm"><p className="text-xs text-muted-foreground">Fecha y hora</p><FechaHora valor={g.fecha_hora ?? null} /></div>
      <div className="min-w-0 space-y-1 text-sm"><p className="text-xs text-muted-foreground">Responsable</p><p className="break-words font-medium">{g.usuario?.nombre ?? 'No informado'}</p></div>
      <div className="space-y-1"><p className="text-xs text-muted-foreground">Estado</p>{g.estado ? <EstadoGestion estado={g.estado} /> : 'No informado'}</div>
      <Button size="sm" variant="outline" className="self-end justify-self-end lg:self-center" aria-label={`Ver detalle de la gestión ${g.fecha_hora ? `del ${formatearFechaHora(g.fecha_hora)}` : g.id}`} onClick={() => seleccionar(g.id)}><Eye aria-hidden />Ver detalle</Button>
    </li>)}</ul></section>
}

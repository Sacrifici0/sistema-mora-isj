import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { DatePicker } from '@/components/ui/date-picker'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Label } from '@/components/ui/label'
import { CaretDown } from '@phosphor-icons/react'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import type { FiltrosGestiones, OpcionesFiltrosGestiones } from '../types/gestiones'

function FiltroSelect({ id, etiqueta, valor, opciones, onCambiar }: { id: string; etiqueta: string; valor: string | undefined; opciones: { valor: string; texto: string }[]; onCambiar: (valor: string | undefined) => void }) {
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{etiqueta}</Label>
      <Select value={valor ?? 'todos'} onValueChange={v => onCambiar(v === 'todos' ? undefined : v)}>
        <SelectTrigger id={id} className="h-8 w-full rounded-sm">
          <SelectValue placeholder="Seleccionar" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="todos">Todos</SelectItem>
          {opciones.map(opcion => (
            <SelectItem key={opcion.valor} value={opcion.valor}>{opcion.texto}</SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  )
}

export function FiltrosGestionesMenu({ filtros, opciones, onAplicar }: { filtros: FiltrosGestiones; opciones: OpcionesFiltrosGestiones | null; onAplicar: (cambio: Partial<FiltrosGestiones>) => void }) {
  const [abierto, setAbierto] = useState(false)
  const activos = [
    filtros.desde,
    filtros.hasta,
    filtros.user_id,
    filtros.tipo_accion_id,
    filtros.canal_id,
    filtros.estado
  ].filter(Boolean).length

  return (
    <Popover open={abierto} onOpenChange={setAbierto}>
      <PopoverTrigger asChild>
        <Button variant="outline" size="sm" className="h-8 gap-1.5 rounded-sm" aria-label={activos === 0 ? 'Filtros' : activos === 1 ? 'Filtros, 1 activo' : `Filtros, ${activos} activos`}>
          Filtros
          {activos > 0 && (
            <span className="rounded-sm bg-secondary px-1.5 text-xs tabular-nums text-foreground">
              {activos}
            </span>
          )}
          <CaretDown className={cn('size-3.5 transition-transform motion-reduce:transition-none', abierto && 'rotate-180')} aria-hidden />
        </Button>
      </PopoverTrigger>
      <PopoverContent align="start" className="w-96 space-y-4 rounded-sm p-4">
        <div className="grid grid-cols-2 gap-3">
          <div className="grid gap-1.5">
            <Label htmlFor="filtro-desde">Desde</Label>
            <DatePicker
              id="filtro-desde"
              etiqueta="Desde"
              value={filtros.desde ?? ''}
              onChange={v => onAplicar({ desde: v || undefined })}
            />
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="filtro-hasta">Hasta</Label>
            <DatePicker
              id="filtro-hasta"
              etiqueta="Hasta"
              value={filtros.hasta ?? ''}
              onChange={v => onAplicar({ hasta: v || undefined })}
              despuesDe={filtros.desde}
            />
          </div>
        </div>

        <FiltroSelect
          id="filtro-responsable"
          etiqueta="Responsable"
          valor={filtros.user_id ? String(filtros.user_id) : undefined}
          opciones={(opciones?.usuarios ?? []).map(u => ({ valor: String(u.id), texto: u.nombre }))}
          onCambiar={v => onAplicar({ user_id: v ? Number(v) : undefined })}
        />

        <FiltroSelect
          id="filtro-tipo"
          etiqueta="Tipo de acción"
          valor={filtros.tipo_accion_id ? String(filtros.tipo_accion_id) : undefined}
          opciones={(opciones?.tipos_accion ?? []).map(t => ({ valor: String(t.id), texto: t.nombre }))}
          onCambiar={v => onAplicar({ tipo_accion_id: v ? Number(v) : undefined })}
        />

        <FiltroSelect
          id="filtro-canal"
          etiqueta="Canal"
          valor={filtros.canal_id ? String(filtros.canal_id) : undefined}
          opciones={(opciones?.canales ?? []).map(c => ({ valor: String(c.id), texto: c.nombre }))}
          onCambiar={v => onAplicar({ canal_id: v ? Number(v) : undefined })}
        />

        <FiltroSelect
          id="filtro-estado"
          etiqueta="Estado"
          valor={filtros.estado}
          opciones={(opciones?.estados ?? []).map(e => ({ valor: e, texto: etiquetaEstado(e) }))}
          onCambiar={v => onAplicar({ estado: v })}
        />

        <div className="flex justify-end border-t border-border pt-3">
          <Button
            variant="ghost"
            size="sm"
            className="h-8 rounded-sm"
            disabled={activos === 0}
            onClick={() => onAplicar({
              desde: undefined,
              hasta: undefined,
              user_id: undefined,
              tipo_accion_id: undefined,
              canal_id: undefined,
              estado: undefined
            })}
          >
            Limpiar filtros
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}

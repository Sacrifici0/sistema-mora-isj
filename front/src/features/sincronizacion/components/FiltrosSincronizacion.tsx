import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { DatePicker } from '@/components/ui/date-picker'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Label } from '@/components/ui/label'
import { CaretDown } from '@phosphor-icons/react'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstadoSincronizacion } from '@/shared/lib/etiquetas'
import type { EstadoSincronizacion, FiltrosSincronizacion, TipoSincronizacion } from '../types/sincronizacion'

const ESTADOS: EstadoSincronizacion[] = ['en_curso', 'ok', 'parcial', 'error', 'interrumpida']

function FiltroSelect({ id, etiqueta, valor, opciones, onCambiar }: { id: string; etiqueta: string; valor: string | undefined; opciones: { valor: string; texto: string }[]; onCambiar: (valor: string | undefined) => void }) {
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={id}>{etiqueta}</Label>
      <Select value={valor ?? 'todos'} onValueChange={v => onCambiar(v === 'todos' ? undefined : v)}>
        <SelectTrigger id={id} className="h-8 w-full rounded-sm">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="todos">Todos</SelectItem>
          {opciones.map(o => (
            <SelectItem key={o.valor} value={o.valor}>{o.texto}</SelectItem>
          ))}
        </SelectContent>
      </Select>
    </div>
  )
}

export function FiltrosSincronizacionMenu({ filtros, onAplicar }: { filtros: FiltrosSincronizacion; onAplicar: (cambio: Partial<FiltrosSincronizacion>) => void }) {
  const [abierto, setAbierto] = useState(false)
  const activos = [
    filtros.desde,
    filtros.hasta,
    filtros.estado,
    filtros.tipo,
    filtros.origen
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
            <Label htmlFor="sincronizacion-desde">Desde</Label>
            <DatePicker
              id="sincronizacion-desde"
              etiqueta=""
              value={filtros.desde ?? ''}
              onChange={v => onAplicar({ desde: v || undefined })}
            />
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="sincronizacion-hasta">Hasta</Label>
            <DatePicker
              id="sincronizacion-hasta"
              etiqueta=""
              value={filtros.hasta ?? ''}
              onChange={v => onAplicar({ hasta: v || undefined })}
              despuesDe={filtros.desde}
            />
          </div>
        </div>

        <FiltroSelect
          id="sincronizacion-estado"
          etiqueta="Estado"
          valor={filtros.estado}
          opciones={ESTADOS.map(e => ({ valor: e, texto: etiquetaEstadoSincronizacion(e) }))}
          onCambiar={v => onAplicar({ estado: v as EstadoSincronizacion | undefined })}
        />

        <FiltroSelect
          id="sincronizacion-tipo"
          etiqueta="Tipo"
          valor={filtros.tipo}
          opciones={[
            { valor: 'completa', texto: 'Completa' },
            { valor: 'prueba', texto: 'Prueba de conexión' }
          ]}
          onCambiar={v => onAplicar({ tipo: v as TipoSincronizacion | undefined })}
        />

        <FiltroSelect
          id="sincronizacion-origen"
          etiqueta="Origen"
          valor={filtros.origen}
          opciones={[
            { valor: 'GeoPagos', texto: 'GeoPagos' },
            { valor: 'SUCIVE', texto: 'SUCIVE' }
          ]}
          onCambiar={v => onAplicar({ origen: v })}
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
              estado: undefined,
              tipo: undefined,
              origen: undefined
            })}
          >
            Limpiar filtros
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}

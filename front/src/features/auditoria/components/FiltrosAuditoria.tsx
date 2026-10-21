import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { DatePicker } from '@/components/ui/date-picker'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Label } from '@/components/ui/label'
import { CaretDown } from '@phosphor-icons/react'
import { cn } from '@/shared/lib/utils'
import { etiquetaOperacionAuditoria, etiquetaEntidadAuditoria } from '@/shared/lib/etiquetas'
import type { FiltrosAuditoria, OpcionesFiltrosAuditoria, ResultadoAuditoria } from '../types/auditoria'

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

export function FiltrosAuditoriaMenu({ filtros, opciones, onAplicar }: { filtros: FiltrosAuditoria; opciones: OpcionesFiltrosAuditoria | null; onAplicar: (cambio: Partial<FiltrosAuditoria>) => void }) {
  const [abierto, setAbierto] = useState(false)
  const activos = [
    filtros.desde,
    filtros.hasta,
    filtros.user_id,
    filtros.entidad,
    filtros.tipo_operacion,
    filtros.resultado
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
            <Label htmlFor="auditoria-desde">Desde</Label>
            <DatePicker
              id="auditoria-desde"
              etiqueta=""
              value={filtros.desde ?? ''}
              onChange={v => onAplicar({ desde: v || undefined })}
            />
          </div>
          <div className="grid gap-1.5">
            <Label htmlFor="auditoria-hasta">Hasta</Label>
            <DatePicker
              id="auditoria-hasta"
              etiqueta=""
              value={filtros.hasta ?? ''}
              onChange={v => onAplicar({ hasta: v || undefined })}
              despuesDe={filtros.desde}
            />
          </div>
        </div>

        <FiltroSelect
          id="auditoria-usuario"
          etiqueta="Usuario"
          valor={filtros.user_id?.toString()}
          opciones={opciones?.usuarios.map(u => ({ valor: String(u.id), texto: u.nombre })) ?? []}
          onCambiar={v => onAplicar({ user_id: v ? Number(v) : undefined })}
        />

        <FiltroSelect
          id="auditoria-operacion"
          etiqueta="Operación"
          valor={filtros.tipo_operacion}
          opciones={(opciones?.tipos_operacion ?? []).map(t => ({ valor: t, texto: etiquetaOperacionAuditoria(t) }))}
          onCambiar={v => onAplicar({ tipo_operacion: v })}
        />

        <FiltroSelect
          id="auditoria-entidad"
          etiqueta="Registro afectado"
          valor={filtros.entidad}
          opciones={(opciones?.entidades ?? []).map(e => ({ valor: e, texto: etiquetaEntidadAuditoria(e) }))}
          onCambiar={v => onAplicar({ entidad: v })}
        />

        <FiltroSelect
          id="auditoria-resultado"
          etiqueta="Resultado"
          valor={filtros.resultado}
          opciones={[
            { valor: 'EXITOSA', texto: 'Exitosa' },
            { valor: 'FALLIDA', texto: 'Fallida' }
          ]}
          onCambiar={v => onAplicar({ resultado: v as ResultadoAuditoria | undefined })}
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
              entidad: undefined,
              tipo_operacion: undefined,
              resultado: undefined
            })}
          >
            Limpiar filtros
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}

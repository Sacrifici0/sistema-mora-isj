import { useState, type FormEvent } from 'react'
import { CaretDown } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'
import { formatearEntero } from '@/shared/lib/formato'
import type { FiltrosCartera } from '../types/cartera'

type Opcion = 'todos' | 'si' | 'no'
const aOpcion = (valor: boolean | undefined): Opcion => valor === undefined ? 'todos' : valor ? 'si' : 'no'
const aFiltro = (valor: string): boolean | undefined => valor === 'todos' ? undefined : valor === 'si'

export type SegmentoFiltro = { rango_mora_id: number; nombre: string; padrones: number }

type FiltrosCarteraProps = {
  filtros: FiltrosCartera
  segmentos: SegmentoFiltro[]
  onAplicar: (cambio: Partial<FiltrosCartera>) => void
}

function OpcionSegmento({ etiqueta, cantidad, activo, onClick }: { etiqueta: string; cantidad?: number; activo: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      aria-pressed={activo}
      className={cn(
        'flex h-7 min-w-0 items-center justify-center gap-1 rounded-[3px] px-1.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-ring',
        activo ? 'bg-secondary font-medium text-foreground' : 'text-muted-foreground hover:text-foreground'
      )}
      onClick={onClick}
    >
      {etiqueta}
      {cantidad !== undefined && (
        <span className="text-xs tabular-nums text-muted-foreground">{formatearEntero(cantidad)}</span>
      )}
    </button>
  )
}

export function FiltrosCarteraMenu(props: FiltrosCarteraProps) {
  const { filtros, segmentos, onAplicar } = props
  const [abierto, setAbierto] = useState(false)
  const [importeTexto, setImporteTexto] = useState(filtros.importe_min?.toString() ?? '')

  const activos = [
    filtros.rango_mora_id !== undefined,
    filtros.con_contacto !== undefined,
    filtros.con_convenio !== undefined,
    filtros.importe_min !== undefined
  ].filter(Boolean).length

  const handleSubmit = (e: FormEvent) => {
    e.preventDefault()
    if (importeTexto === '') {
      onAplicar({ importe_min: undefined })
    } else {
      onAplicar({ importe_min: Number(importeTexto) })
    }
  }

  const limpiarFiltros = () => {
    onAplicar({
      rango_mora_id: undefined,
      con_contacto: undefined,
      con_convenio: undefined,
      importe_min: undefined
    })
    setImporteTexto('')
  }

  return (
    <Popover open={abierto} onOpenChange={setAbierto}>
      <PopoverTrigger asChild>
        <Button
          variant="outline"
          size="sm"
          className="h-8 gap-1.5 rounded-sm"
          aria-label={activos === 0 ? 'Filtros' : activos === 1 ? 'Filtros, 1 activo' : `Filtros, ${activos} activos`}
        >
          Filtros
          {activos > 0 && (
            <span className="rounded-sm bg-secondary px-1.5 text-xs tabular-nums text-foreground">
              {activos}
            </span>
          )}
          <CaretDown
            className={cn('size-3.5 transition-transform motion-reduce:transition-none', abierto && 'rotate-180')}
            aria-hidden
          />
        </Button>
      </PopoverTrigger>
      <PopoverContent align="start" className="w-96 space-y-4 rounded-sm p-4">
        <div className="grid gap-1.5">
          <span id="filtro-segmento" className="text-sm font-medium">Segmento de mora</span>
          <div role="group" aria-labelledby="filtro-segmento" className="grid grid-cols-4 rounded-sm border border-border-strong p-0.5">
            <OpcionSegmento
              etiqueta="Todos"
              activo={filtros.rango_mora_id === undefined}
              onClick={() => onAplicar({ rango_mora_id: undefined })}
            />
            {segmentos.map(segmento => (
              <OpcionSegmento
                key={segmento.rango_mora_id}
                etiqueta={segmento.nombre}
                cantidad={segmento.padrones}
                activo={filtros.rango_mora_id === segmento.rango_mora_id}
                onClick={() => onAplicar({ rango_mora_id: segmento.rango_mora_id })}
              />
            ))}
          </div>
        </div>

        <div className="grid gap-1.5">
          <Label htmlFor="filtro-contacto">Datos de contacto</Label>
          <Select
            value={aOpcion(filtros.con_contacto)}
            onValueChange={valor => onAplicar({ con_contacto: aFiltro(valor) })}
          >
            <SelectTrigger id="filtro-contacto" className="h-8 w-full rounded-sm">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos</SelectItem>
              <SelectItem value="si">Con datos</SelectItem>
              <SelectItem value="no">Sin datos</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <div className="grid gap-1.5">
          <Label htmlFor="filtro-convenio">Convenio</Label>
          <Select
            value={aOpcion(filtros.con_convenio)}
            onValueChange={valor => onAplicar({ con_convenio: aFiltro(valor) })}
          >
            <SelectTrigger id="filtro-convenio" className="h-8 w-full rounded-sm">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos</SelectItem>
              <SelectItem value="si">Vigente</SelectItem>
              <SelectItem value="no">Sin convenio</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <form onSubmit={handleSubmit} className="grid gap-1.5">
          <Label htmlFor="filtro-importe">Deuda vencida mínima</Label>
          <div className="flex gap-2">
            <div className="relative flex-1">
              <span className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-sm text-muted-foreground" aria-hidden>$</span>
              <Input
                id="filtro-importe"
                type="number"
                min="0"
                step="1"
                inputMode="numeric"
                className="h-8 rounded-sm pl-6"
                value={importeTexto}
                onChange={e => setImporteTexto(e.target.value.trim())}
              />
            </div>
            <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">
              Aplicar
            </Button>
          </div>
        </form>

        <div className="flex justify-end border-t border-border pt-3">
          <Button
            variant="ghost"
            size="sm"
            className="h-8 rounded-sm"
            disabled={activos === 0}
            onClick={limpiarFiltros}
          >
            Limpiar filtros
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}

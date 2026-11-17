import { useState, type FormEvent } from 'react'
import { CaretDown, Check, Funnel, FunnelX } from '@phosphor-icons/react'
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

export type SegmentoFiltro = { nivel: number; nombre: string; padrones: number }

type FiltrosCarteraProps = {
  filtros: FiltrosCartera
  segmentos: SegmentoFiltro[]
  clasificaciones: { codigo: string; nombre: string }[]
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
  const { filtros, segmentos, clasificaciones, onAplicar } = props
  const [abierto, setAbierto] = useState(false)
  const [importeTexto, setImporteTexto] = useState(filtros.importe_min?.toString() ?? '')

  const activos = [
    filtros.revision_pendientes !== undefined,
    filtros.clasificacion_deudor !== undefined,
    filtros.segmento_nivel !== undefined,
    filtros.con_contacto !== undefined,
    filtros.con_convenio !== undefined,
    filtros.sin_vincular !== undefined,
    filtros.sin_clasificar !== undefined,
    filtros.convenio_informado !== undefined,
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
      revision_pendientes: undefined,
      clasificacion_deudor: undefined,
      rango_mora_id: undefined,
      segmento_nivel: undefined,
      con_contacto: undefined,
      con_convenio: undefined,
      sin_vincular: undefined,
      sin_clasificar: undefined,
      convenio_informado: undefined,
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
          <Funnel aria-hidden />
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
      <PopoverContent align="start" className="max-h-[75svh] w-96 max-w-[calc(100vw-2rem)] space-y-4 overflow-y-auto rounded-sm p-4">
        <div className="grid gap-1.5">
          <Label htmlFor="filtro-revision-pendientes">Revisión de pendientes</Label>
          <Select value={filtros.revision_pendientes ?? 'todas'} onValueChange={valor => onAplicar({ revision_pendientes: valor === 'todas' ? undefined : valor as 'abierta' | 'reaparecida' })}>
            <SelectTrigger id="filtro-revision-pendientes" className="h-8 w-full rounded-sm"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="todas">Todas</SelectItem><SelectItem value="abierta">Requiere revisión</SelectItem><SelectItem value="reaparecida">Con reapariciones registradas</SelectItem></SelectContent>
          </Select>
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor="filtro-clasificacion">Clasificación del deudor</Label>
          <Select value={filtros.clasificacion_deudor ?? 'todas'} onValueChange={valor => onAplicar({ clasificacion_deudor: valor === 'todas' ? undefined : valor })}>
            <SelectTrigger id="filtro-clasificacion" className="h-8 w-full rounded-sm"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="todas">Todas</SelectItem>{clasificaciones.map(clase => <SelectItem key={clase.codigo} value={clase.codigo}>{clase.nombre}</SelectItem>)}</SelectContent>
          </Select>
        </div>
        <div className="grid gap-1.5">
          <Label htmlFor="filtro-vinculacion">Vinculación de persona</Label>
          <Select value={aOpcion(filtros.sin_vincular)} onValueChange={valor => onAplicar({ sin_vincular: aFiltro(valor) })}>
            <SelectTrigger id="filtro-vinculacion" className="h-8 w-full rounded-sm"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="todos">Todas</SelectItem><SelectItem value="si">Pendiente</SelectItem><SelectItem value="no">Vinculada</SelectItem></SelectContent>
          </Select>
        </div>
        <div className="grid gap-1.5">
          <span id="filtro-segmento" className="text-sm font-medium">Segmento de mora</span>
          <div role="group" aria-labelledby="filtro-segmento" className="grid grid-cols-4 rounded-sm border border-border-strong p-0.5">
            <OpcionSegmento
              etiqueta="Todos"
               activo={filtros.segmento_nivel === undefined && !filtros.sin_clasificar}
               onClick={() => onAplicar({ segmento_nivel: undefined, rango_mora_id: undefined, sin_clasificar: undefined })}
            />
            {segmentos.map(segmento => (
              <OpcionSegmento
                key={segmento.nivel}
                etiqueta={segmento.nombre}
                cantidad={segmento.padrones}
                activo={filtros.segmento_nivel === segmento.nivel}
                 onClick={() => onAplicar({ segmento_nivel: segmento.nivel, rango_mora_id: undefined, sin_clasificar: undefined })}
              />
            ))}
          </div>
          <OpcionSegmento etiqueta="Sin segmento" activo={Boolean(filtros.sin_clasificar)} onClick={() => onAplicar({ segmento_nivel: undefined, rango_mora_id: undefined, sin_clasificar: true })} />
        </div>

        <div className="grid gap-1.5">
          <Label htmlFor="filtro-contacto">Contactos operativos locales</Label>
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
          <Label htmlFor="filtro-convenio">Convenio local vigente</Label>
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

        <div className="grid gap-1.5">
          <Label htmlFor="filtro-convenio-informado">Convenio informado por la fuente</Label>
          <Select value={filtros.convenio_informado ?? 'todos'} onValueChange={valor => onAplicar({ convenio_informado: valor === 'todos' ? undefined : valor as 'SI' | 'NO' })}>
            <SelectTrigger id="filtro-convenio-informado" className="h-8 w-full rounded-sm"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="todos">Todos</SelectItem><SelectItem value="SI">Sí</SelectItem><SelectItem value="NO">No</SelectItem></SelectContent>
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
              <Check aria-hidden />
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
            <FunnelX aria-hidden />
            Limpiar filtros
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}

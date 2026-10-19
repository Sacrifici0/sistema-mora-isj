import { useState, type FormEvent } from 'react'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'
import { formatearEntero, formatearImporte } from '@/shared/lib/formato'
import { useCartera } from './api/useCartera'
import { TablaCartera } from './components/TablaCartera'
import { DetalleDeudaPanel } from './components/DetalleDeudaPanel'
import type { FiltrosCartera } from './types/cartera'

type Opcion = 'todos' | 'si' | 'no'

const aOpcion = (valor: boolean | undefined): Opcion =>
  valor === undefined ? 'todos' : valor ? 'si' : 'no'

const aFiltro = (valor: string): boolean | undefined =>
  valor === 'todos' ? undefined : valor === 'si'

export function CarteraPage() {
  const [filtros, setFiltros] = useState<FiltrosCartera>({
    orden: 'mora',
    direccion: 'desc',
    per_page: 25,
  })
  const [busqueda, setBusqueda] = useState('')
  const [importeMinimo, setImporteMinimo] = useState('')
  const [deudaSeleccionada, setDeudaSeleccionada] = useState<number | null>(null)

  const { filas, meta, resumen, cargando, error } = useCartera(filtros)

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosCartera>) =>
    setFiltros((previo) => ({ ...previo, ...cambio, page: cambio.page ?? 1 }))

  function buscar(evento: FormEvent) {
    evento.preventDefault()
    aplicar({ q: busqueda.trim() || undefined })
  }

  function aplicarImporte(evento: FormEvent) {
    evento.preventDefault()
    const importe = importeMinimo.trim()
    aplicar({ importe_min: importe === '' ? undefined : Number(importe) })
  }

  return (
    <div className="space-y-4">
      <ResumenCartera resumen={resumen} />

      <div className="space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          <form className="flex items-center gap-2" onSubmit={buscar} role="search">
            <div className="relative">
              <MagnifyingGlass
                className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden
              />
              <Input
                value={busqueda}
                onChange={(e) => setBusqueda(e.target.value)}
                placeholder="CM, código o nombre"
                aria-label="Buscar en la cartera"
                className="h-8 w-64 rounded-sm pl-8"
              />
            </div>
            <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">
              Buscar
            </Button>
          </form>

          <div role="group" aria-label="Segmento de mora" className="inline-flex rounded-sm border border-border-strong p-0.5">
            <Segmento
              etiqueta="Todos"
              activo={filtros.rango_mora_id === undefined}
              onClick={() => aplicar({ rango_mora_id: undefined })}
            />
            {resumen?.segmentos.map((segmento) => (
              <Segmento
                key={segmento.rango_mora_id}
                etiqueta={segmento.nombre}
                cantidad={segmento.padrones}
                activo={filtros.rango_mora_id === segmento.rango_mora_id}
                onClick={() => aplicar({ rango_mora_id: segmento.rango_mora_id })}
              />
            ))}
          </div>

          <Select
            value={filtros.orden === 'importe' ? 'importe' : 'mora'}
            onValueChange={(orden) => aplicar({ orden: orden as 'mora' | 'importe', direccion: 'desc' })}
          >
            <SelectTrigger aria-label="Ordenar" className="ml-auto w-auto gap-2">
              <span className="text-muted-foreground">Ordenar por</span>
              <SelectValue />
            </SelectTrigger>
            <SelectContent align="end">
              <SelectItem value="mora">Más días de mora</SelectItem>
              <SelectItem value="importe">Mayor deuda vencida</SelectItem>
            </SelectContent>
          </Select>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Select
            value={aOpcion(filtros.con_contacto)}
            onValueChange={(valor) => aplicar({ con_contacto: aFiltro(valor) })}
          >
            <SelectTrigger aria-label="Datos de contacto" className="w-auto gap-2">
              <span className="text-muted-foreground">Contacto</span>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos</SelectItem>
              <SelectItem value="si">Con datos</SelectItem>
              <SelectItem value="no">Sin datos</SelectItem>
            </SelectContent>
          </Select>

          <Select
            value={aOpcion(filtros.con_convenio)}
            onValueChange={(valor) => aplicar({ con_convenio: aFiltro(valor) })}
          >
            <SelectTrigger aria-label="Convenio" className="w-auto gap-2">
              <span className="text-muted-foreground">Convenio</span>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="todos">Todos</SelectItem>
              <SelectItem value="si">Vigente</SelectItem>
              <SelectItem value="no">Sin convenio</SelectItem>
            </SelectContent>
          </Select>

          <form className="flex items-center gap-2" onSubmit={aplicarImporte}>
            <div className="relative">
              <span aria-hidden className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">
                $
              </span>
              <Input
                type="number"
                min="0"
                step="1"
                inputMode="numeric"
                value={importeMinimo}
                onChange={(e) => setImporteMinimo(e.target.value)}
                placeholder="Deuda vencida mínima"
                aria-label="Deuda vencida mínima, en pesos"
                className="h-8 w-48 rounded-sm pl-6"
              />
            </div>
            <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">
              Aplicar
            </Button>
            {filtros.importe_min !== undefined && (
              <Button
                type="button"
                size="sm"
                variant="ghost"
                className="h-8 rounded-sm"
                onClick={() => {
                  setImporteMinimo('')
                  aplicar({ importe_min: undefined })
                }}
              >
                Quitar mínimo
              </Button>
            )}
          </form>
        </div>
      </div>

      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}

      <TablaCartera filas={filas} cargando={cargando} onVerDetalle={setDeudaSeleccionada} />

      {meta && meta.total > 0 && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span className="tabular-nums">
            {formatearEntero(meta.from ?? 0)} a {formatearEntero(meta.to ?? 0)} de {formatearEntero(meta.total)} deudas
          </span>

          <nav aria-label="Paginación" className="flex items-center gap-1">
            <Button
              size="sm"
              variant="ghost"
              className="h-8 rounded-sm"
              disabled={meta.current_page <= 1}
              onClick={() => aplicar({ page: meta.current_page - 1 })}
            >
              Anterior
            </Button>
            <span className="px-2 tabular-nums">
              Página {meta.current_page} de {meta.last_page}
            </span>
            <Button
              size="sm"
              variant="ghost"
              className="h-8 rounded-sm"
              disabled={meta.current_page >= meta.last_page}
              onClick={() => aplicar({ page: meta.current_page + 1 })}
            >
              Siguiente
            </Button>
          </nav>
        </div>
      )}

      <DetalleDeudaPanel deudaId={deudaSeleccionada} onCerrar={() => setDeudaSeleccionada(null)} />
    </div>
  )
}

function Segmento({
  etiqueta,
  cantidad,
  activo,
  onClick,
}: {
  etiqueta: string
  cantidad?: number
  activo: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={activo}
      className={cn(
        'flex h-7 items-center gap-1.5 rounded-[3px] px-2.5 text-sm transition-colors focus-visible:outline-2 focus-visible:outline-ring',
        activo ? 'bg-secondary font-medium text-foreground' : 'text-muted-foreground hover:text-foreground',
      )}
    >
      {etiqueta}
      {cantidad !== undefined && <span className="text-xs tabular-nums text-muted-foreground">{formatearEntero(cantidad)}</span>}
    </button>
  )
}

function ResumenCartera({ resumen }: { resumen: ReturnType<typeof useCartera>['resumen'] }) {
  const segmentos = resumen?.segmentos ?? []
  const total = resumen?.deuda_vencida ?? 0

  return (
    <section aria-label="Resumen de la cartera" className="flex flex-wrap items-center gap-x-10 gap-y-5 rounded-sm border border-border bg-card px-5 py-4">
      <div>
        <h2 className="text-sm text-muted-foreground">Deuda vencida</h2>
        <p className="mt-1 text-3xl font-semibold tracking-tight tabular-nums">{formatearImporte(total)}</p>
        <p className="mt-1 text-sm text-muted-foreground">
          {formatearEntero(resumen?.padrones ?? 0)} padrones y {formatearEntero(resumen?.facturas ?? 0)} facturas
        </p>
      </div>

      <dl className="grid min-w-[18rem] flex-1 grid-cols-[6rem_minmax(0,1fr)_auto_3rem] items-center gap-x-3 gap-y-2 text-sm">
        {segmentos.map((segmento) => {
          const porcentaje = total > 0 ? (segmento.deuda_vencida / total) * 100 : 0
          return (
            <div key={segmento.rango_mora_id} className="contents">
              <dt className="text-muted-foreground">{segmento.nombre}</dt>
              <dd>
                <span
                  aria-hidden
                  className={cn('block h-1.5 rounded-full', colorBarra[segmento.nivel] ?? 'bg-muted-foreground')}
                  style={{ width: `${Math.max(porcentaje, 1)}%` }}
                />
              </dd>
              <dd className="text-right tabular-nums">{formatearImporte(segmento.deuda_vencida)}</dd>
              <dd className="text-right text-muted-foreground tabular-nums">{porcentaje.toFixed(0)}%</dd>
            </div>
          )
        })}
      </dl>
    </section>
  )
}

const colorBarra: Record<number, string> = {
  1: 'bg-mora-temprana',
  2: 'bg-mora-inicial',
  3: 'bg-mora-tardia',
}

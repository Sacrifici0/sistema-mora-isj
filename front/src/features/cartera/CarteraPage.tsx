
import { useState } from 'react'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { cn } from '@/shared/lib/utils'
import { formatearEntero, formatearImporte } from '@/shared/lib/formato'
import { useCartera } from './api/useCartera'
import { TablaCartera } from './components/TablaCartera'
import { DetalleDeudaPanel } from './components/DetalleDeudaPanel'
import type { FiltrosCartera } from './types/cartera'
import { useNavigate } from 'react-router'

export function CarteraPage() {
  const [filtros, setFiltros] = useState<FiltrosCartera>({
    orden: 'mora',
    direccion: 'desc',
    per_page: 25,
  })

  const [busqueda, setBusqueda] = useState('')
  const [importeMinimo, setImporteMinimo] = useState('')
  const [deudaSeleccionada, setDeudaSeleccionada] = useState<number | null>(null)
  const navigate = useNavigate()

  const { filas, meta, resumen, cargando, error } = useCartera(filtros)

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosCartera>) =>
    setFiltros((previo) => ({
      ...previo,
      ...cambio,
      page: cambio.page ?? 1,
    }))

  return (
    <div className="space-y-4">
      {/* RESUMEN DE CARTERA */}
      <ResumenCartera resumen={resumen} />

      {/* BÚSQUEDA Y FILTROS */}
      <div className="flex flex-wrap items-center gap-2">
        <form
          className="flex items-center gap-2"
          onSubmit={(e) => {
            e.preventDefault()
            aplicar({ q: busqueda || undefined })
          }}
        >
          <div className="relative">
            <MagnifyingGlass
              className="absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
              aria-hidden
            />
            <Input
              value={busqueda}
              onChange={(e) => setBusqueda(e.target.value)}
              placeholder="CM, código o nombre"
              aria-label="Buscar en la cartera"
              className="h-8 w-64 rounded-sm pl-8 text-xs"
            />
          </div>

          <Button
            type="submit"
            size="sm"
            variant="secondary"
            className="h-8 rounded-sm"
          >
            Buscar
          </Button>
        </form>

        {/* FILTRO POR SEGMENTO */}
        <Chip
          etiqueta="SEGMENTO"
          valor={
            resumen?.segmentos.find(
              (s) => s.rango_mora_id === filtros.rango_mora_id
            )?.nombre ?? 'Todos'
          }
          activo={Boolean(filtros.rango_mora_id)}
          onClick={() => aplicar({ rango_mora_id: undefined })}
        />

        {resumen?.segmentos.map((segmento) => (
          <Chip
            key={segmento.rango_mora_id}
            etiqueta={segmento.nombre}
            valor={formatearEntero(segmento.padrones)}
            activo={filtros.rango_mora_id === segmento.rango_mora_id}
            onClick={() =>
              aplicar({ rango_mora_id: segmento.rango_mora_id })
            }
          />
        ))}

                  
          {/* FILTRO POR IMPORTE MÍNIMO */}
          <form
            className="flex items-center gap-2"
            onSubmit={(e) => {
              e.preventDefault()

              const importe = importeMinimo.trim()

              aplicar({
                importe_min: importe === '' ? undefined : Number(importe),
              })
            }}
          >
            <Input
              type="number"
              min="0"
              step="0.01"
              value={importeMinimo}
              onChange={(e) => setImporteMinimo(e.target.value)}
              placeholder="Importe mínimo ($)"
              aria-label="Importe vencido mínimo"
              className="h-8 w-40 rounded-sm text-xs"
            />

            <Button
              type="submit"
              size="sm"
              variant="secondary"
              className="h-8 rounded-sm"
            >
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
                Limpiar
              </Button>
            )}
          </form>


        {/* FILTRO POR CONTACTO */}
        <Chip
          etiqueta="CONTACTO"
          valor={
            filtros.con_contacto === undefined
              ? 'Con o sin datos'
              : filtros.con_contacto
                ? 'Con datos'
                : 'Sin datos'
          }
          activo={filtros.con_contacto !== undefined}
          onClick={() =>
            aplicar({
              con_contacto:
                filtros.con_contacto === undefined
                  ? true
                  : filtros.con_contacto
                    ? false
                    : undefined,
            })
          }
        />

        {/* FILTRO POR CONVENIO */}
        <Chip
          etiqueta="CONVENIO"
          valor={
            filtros.con_convenio === undefined
              ? 'Todos'
              : filtros.con_convenio
                ? 'Vigente'
                : 'Sin convenio'
          }
          activo={filtros.con_convenio !== undefined}
          onClick={() =>
            aplicar({
              con_convenio:
                filtros.con_convenio === undefined
                  ? true
                  : filtros.con_convenio
                    ? false
                    : undefined,
            })
          }
        />

        {/* ORDENAMIENTO */}
        <button
          type="button"
          className="ml-auto font-mono text-[11px] text-muted-foreground hover:text-foreground"
          onClick={() =>
            aplicar({
              orden: filtros.orden === 'mora' ? 'importe' : 'mora',
              direccion: 'desc',
            })
          }
        >
          Orden:{' '}
          {filtros.orden === 'importe'
            ? 'importe'
            : 'días de mora'}{' '}
          desc.
        </button>
      </div>

      {/* ERRORES */}
      {error && (
        <p
          role="alert"
          className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"
        >
          {error}
        </p>
      )}

      {/* TABLA DE CARTERA */}
      <TablaCartera
        filas={filas}
        cargando={cargando}
        onVerDetalle={setDeudaSeleccionada}
        onVerContribuyente={(id) => {
          navigate(`/contribuyentes/${id}`)
        }}
      />

      {/* PAGINACIÓN */}
      {meta && (
        <div className="flex items-center justify-between text-xs text-muted-foreground">
          <span className="font-mono">
            {meta.from ?? 0} a {meta.to ?? 0} de{' '}
            {formatearEntero(meta.total)}
          </span>

          <div className="flex items-center gap-1">
            <Button
              size="sm"
              variant="ghost"
              className="h-7"
              disabled={meta.current_page <= 1}
              onClick={() =>
                aplicar({ page: meta.current_page - 1 })
              }
            >
              Anterior
            </Button>

            <span className="px-2 font-mono">
              {meta.current_page} / {meta.last_page}
            </span>

            <Button
              size="sm"
              variant="ghost"
              className="h-7"
              disabled={meta.current_page >= meta.last_page}
              onClick={() =>
                aplicar({ page: meta.current_page + 1 })
              }
            >
              Siguiente
            </Button>
          </div>
        </div>
      )}

      {/* PANEL LATERAL DE DETALLE DE DEUDA */}
      <DetalleDeudaPanel
        deudaId={deudaSeleccionada}
        onCerrar={() => setDeudaSeleccionada(null)}
      />
    </div>
  )
}

/* =========================================================
   RESUMEN DE CARTERA
========================================================= */

function ResumenCartera({
  resumen,
}: {
  resumen: ReturnType<typeof useCartera>['resumen']
}) {
  const segmentos = resumen?.segmentos ?? []
  const total = resumen?.deuda_vencida ?? 0

  return (
    <section className="rounded-sm border border-border bg-card">
      <div className="flex flex-wrap items-end justify-between gap-6 p-4">
        <div>
          <p className="font-mono text-[11px] uppercase tracking-wide text-muted-foreground">
            Deuda vencida
          </p>

          <p className="mt-1 font-mono text-3xl font-medium tracking-tight">
            {formatearImporte(total)}
          </p>

          <p className="mt-1 text-xs text-muted-foreground">
            {formatearEntero(resumen?.padrones ?? 0)} padrones,{' '}
            {formatearEntero(resumen?.facturas ?? 0)} facturas
          </p>
        </div>

        {/* DISTRIBUCIÓN POR SEGMENTO */}
        <dl className="flex min-w-[18rem] flex-1 flex-col gap-1.5">
          {segmentos.map((segmento) => {
            const porcentaje =
              total > 0
                ? (segmento.deuda_vencida / total) * 100
                : 0

            return (
              <div
                key={segmento.rango_mora_id}
                className="flex items-center gap-3 text-xs"
              >
                <dt className="w-20 shrink-0 text-muted-foreground">
                  {segmento.nombre}
                </dt>

                <dd className="flex min-w-0 flex-1 items-center gap-3">
                  <span
                    aria-hidden
                    className={cn(
                      'h-1.5',
                      colorBarra[segmento.nivel] ??
                        'bg-muted-foreground'
                    )}
                    style={{
                      width: `${Math.max(porcentaje, 1)}%`,
                    }}
                  />

                  <span className="ml-auto whitespace-nowrap font-mono text-[11px] text-muted-foreground">
                    {formatearImporte(segmento.deuda_vencida)}
                  </span>

                  <span className="w-10 shrink-0 text-right font-mono text-[11px]">
                    {porcentaje.toFixed(0)}%
                  </span>
                </dd>
              </div>
            )
          })}
        </dl>
      </div>
    </section>
  )
}

const colorBarra: Record<number, string> = {
  1: 'bg-mora-temprana',
  2: 'bg-mora-inicial',
  3: 'bg-mora-tardia',
}

/* =========================================================
   COMPONENTE DE FILTRO
========================================================= */

function Chip({
  etiqueta,
  valor,
  activo,
  onClick,
}: {
  etiqueta: string
  valor: string
  activo: boolean
  onClick: () => void
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={activo}
      className={cn(
        'flex items-center gap-1.5 rounded-sm border px-2 py-1 text-xs transition-colors',
        activo
          ? 'border-accent/50 bg-secondary text-foreground'
          : 'border-border text-muted-foreground hover:text-foreground'
      )}
    >
      <span className="font-mono text-[10px] uppercase tracking-wider opacity-70">
        {etiqueta}
      </span>
      {valor}
    </button>
  )
}

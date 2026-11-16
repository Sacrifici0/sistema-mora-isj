import { useState, type FormEvent } from 'react'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'
import { formatearEntero } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { useCartera } from './api/useCartera'
import { TablaCartera } from './components/TablaCartera'
import { DetalleDeudaPanel } from './components/DetalleDeudaPanel'
import { FiltrosCarteraMenu, type SegmentoFiltro } from './components/FiltrosCartera'
import type { FiltrosCartera } from './types/cartera'
import { NuevaGestionPanel } from './components/NuevaGestionPanel'
import { useAuth } from '@/shared/auth/useAuth'

export function CarteraPage() {
  const { puede } = useAuth()
  const [filtros, setFiltros] = useState<FiltrosCartera>({
    orden: 'mora',
    direccion: 'desc',
    per_page: 25,
  })
  const [busqueda, setBusqueda] = useState('')
  const [deudaSeleccionada, setDeudaSeleccionada] = useState<number | null>(null)
  const [deudaAGestionar, setDeudaAGestionar] = useState<number | null>(null)

  const [revision, setRevision] = useState(0)
  const { filas, meta, resumen, cargando, error } = useCartera(filtros, revision)
  const primeraPaginaVisible = meta ? Math.max(1, Math.min(meta.current_page - 2, meta.last_page - 4)) : 1
  const paginas = meta ? Array.from({ length: Math.min(5, meta.last_page) }, (_, i) => primeraPaginaVisible + i) : []

  // Con un segmento elegido el resumen trae solo ese: se conservan las opciones de la vista completa.
  const [segmentos, setSegmentos] = useState<SegmentoFiltro[]>([])
  if (resumen && filtros.segmento_nivel === undefined && filtros.rango_mora_id === undefined && resumen.segmentos !== segmentos) {
    setSegmentos(resumen.segmentos)
  }

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosCartera>) =>
    setFiltros((previo) => ({ ...previo, ...cambio, page: cambio.page ?? 1 }))

  function buscar(evento: FormEvent) {
    evento.preventDefault()
    aplicar({ q: busqueda.trim() || undefined })
  }

  return (
    <Tabs value={filtros.seccion ?? 'activas'} onValueChange={valor => { aplicar({ seccion: valor as 'activas' | 'pagadas', revision_pendientes: undefined }); setDeudaSeleccionada(null); setDeudaAGestionar(null) }} className="flex min-h-0 flex-1 flex-col">
      <TabsList aria-label="Secciones de cartera" className="self-start">
        <TabsTrigger value="activas">Activas</TabsTrigger>
        <TabsTrigger value="pagadas">Pagadas</TabsTrigger>
      </TabsList>
      <TabsContent value={filtros.seccion ?? 'activas'} className="mt-3 flex min-h-0 flex-1 flex-col">
      <div className="cartera-contenido">
      <ResumenCartera resumen={resumen} cargando={cargando} pagadas={filtros.seccion === 'pagadas'} />

      <div className="flex flex-wrap items-center gap-2">
        <form className="flex min-w-0 max-w-full items-center gap-2" onSubmit={buscar} role="search">
          <div className="relative min-w-0">
            <MagnifyingGlass
              className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
              aria-hidden
            />
            <Input
              value={busqueda}
              onChange={(e) => setBusqueda(e.target.value)}
              placeholder="CM, documento, padrón o nombre"
              aria-label="Buscar en la cartera"
               className="h-8 w-64 max-w-full rounded-sm pl-8"
            />
          </div>
          <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">
            Buscar
          </Button>
        </form>

        <Select
          value={filtros.fuente_id?.toString() ?? 'todos'}
          onValueChange={(valor) => aplicar({ fuente_id: valor === 'todos' ? undefined : Number(valor) })}
        >
          <SelectTrigger aria-label="Filtrar por origen" className="h-8 w-auto min-w-40 gap-2 rounded-sm">
            <span className="text-muted-foreground">Origen</span>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="todos">Todos</SelectItem>
            {(resumen?.fuentes ?? []).map((fuente) => <SelectItem key={fuente.id} value={String(fuente.id)}>{fuente.nombre}</SelectItem>)}
          </SelectContent>
        </Select>

        <FiltrosCarteraMenu filtros={filtros} segmentos={segmentos} clasificaciones={resumen?.clasificaciones_deudor ?? []} onAplicar={aplicar} />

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

      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}

      <TablaCartera filas={filas} cargando={cargando} pagadas={filtros.seccion === 'pagadas'} onVerDetalle={setDeudaSeleccionada} onGestionar={setDeudaAGestionar} />
      </div>

      {meta && meta.total > 0 && (
        <div className="flex shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-2 border-t border-border bg-background pt-3 text-sm text-muted-foreground">
          <span className="tabular-nums">
            {formatearEntero(meta.from ?? 0)} a {formatearEntero(meta.to ?? 0)} de {formatearEntero(meta.total)} deudas
          </span>

          <nav aria-label="Paginación" aria-busy={cargando} className="flex flex-wrap items-center gap-1">
            <Button size="sm" variant="ghost" className="hidden h-8 rounded-sm sm:inline-flex" disabled={cargando || meta.current_page <= 1} onClick={() => aplicar({ page: 1 })}>
              Primera
            </Button>
            <Button
              size="sm"
              variant="ghost"
              className="h-8 rounded-sm"
              disabled={cargando || meta.current_page <= 1}
              onClick={() => aplicar({ page: meta.current_page - 1 })}
            >
              Anterior
            </Button>
            <span className="px-2 text-xs tabular-nums sm:sr-only sm:px-0" role="status">Página {meta.current_page} de {meta.last_page}</span>
            {paginas.map((pagina) => (
              <Button
                key={pagina}
                size="sm"
                variant={pagina === meta.current_page ? 'secondary' : 'ghost'}
                className="hidden h-8 min-w-8 rounded-sm tabular-nums sm:inline-flex"
                aria-label={`Ir a la página ${pagina}`}
                aria-current={pagina === meta.current_page ? 'page' : undefined}
                disabled={cargando}
                onClick={() => { if (pagina !== meta.current_page) aplicar({ page: pagina }) }}
              >
                {pagina}
              </Button>
            ))}
            <Button
              size="sm"
              variant="ghost"
              className="h-8 rounded-sm"
              disabled={cargando || meta.current_page >= meta.last_page}
              onClick={() => aplicar({ page: meta.current_page + 1 })}
            >
              Siguiente
            </Button>
            <Button size="sm" variant="ghost" className="hidden h-8 rounded-sm sm:inline-flex" disabled={cargando || meta.current_page >= meta.last_page} onClick={() => aplicar({ page: meta.last_page })}>
              Última
            </Button>
          </nav>
        </div>
      )}

      </TabsContent>
      <DetalleDeudaPanel deudaId={deudaSeleccionada} onCerrar={() => setDeudaSeleccionada(null)} onActualizada={() => setRevision(v => v + 1)} />
        {puede('registrar_acciones') && <NuevaGestionPanel
  deudaId={deudaAGestionar}
  onCerrar={() => setDeudaAGestionar(null)}
  onRegistrada={() => {
    setDeudaAGestionar(null)
    setRevision(valor => valor + 1)
  }}
/>}
    </Tabs>
  )
}

function ResumenCartera({ resumen, cargando, pagadas }: { resumen: ReturnType<typeof useCartera>['resumen']; cargando: boolean; pagadas: boolean }) {
  const segmentos = resumen?.segmentos ?? []
  const total = resumen?.deuda_vencida ?? null

  return (
    <section aria-label="Resumen de la cartera" aria-busy={cargando} className="flex flex-wrap items-center gap-x-10 gap-y-5 rounded-sm border border-border bg-card px-5 py-4">
      {cargando ? <>
        <span role="status" className="sr-only">Cargando resumen de la cartera…</span>
        <div aria-hidden="true">
         <h2 className="text-sm text-muted-foreground">{pagadas ? 'Últimos importes institucionales de deudas pagadas' : 'Suma de importes vencidos disponibles'}</h2>
          <Skeleton className="mt-1 h-9 w-56" />
          <Skeleton className="mt-1 h-5 w-64" />
          <Skeleton className="mt-1 h-4 w-72 max-w-full" />
        </div>
        <div aria-hidden="true" className="grid min-w-0 flex-1 grid-cols-[auto_minmax(0,1fr)_auto_auto] items-center gap-x-3 gap-y-2 sm:min-w-[18rem] sm:grid-cols-[6rem_minmax(0,1fr)_auto_3rem]">
          {[0, 1, 2].map((fila) => <div key={fila} className="contents">
            <Skeleton className="h-5 w-20" />
            <Skeleton className="h-1.5 w-full" />
            <Skeleton className="h-5 w-24" />
            <Skeleton className="h-5 w-10" />
          </div>)}
        </div>
      </> : <>
      <div>
        <h2 className="text-sm text-muted-foreground">{pagadas ? 'Últimos importes institucionales de deudas pagadas' : 'Suma de importes vencidos disponibles'}</h2>
        {pagadas && <p className="mt-2 text-xs text-muted-foreground">Importes históricos conservados: no representan saldo activo ni la suma de cobros recibidos.</p>}
        <p className="mt-1 text-3xl font-semibold tracking-tight tabular-nums">{formatearImporte(total)}</p>
        <p className="mt-1 text-sm text-muted-foreground">
          {formatearEntero(resumen?.padrones ?? 0)} padrones y {formatearEntero(resumen?.facturas ?? 0)} facturas locales
        </p>
        <p className="mt-1 text-xs text-muted-foreground">{resumen?.sin_clasificar ?? 0} deudas sin segmento de mora · {resumen?.sin_importe ?? 0} sin importe informado.</p>
        {resumen?.segmentos_no_sumables && <p className="mt-1 text-xs text-muted-foreground">Una deuda puede estar en varios segmentos según su clase. Los subtotales por segmento no se suman; el total cuenta cada deuda una sola vez.</p>}
        {Boolean(resumen?.institucionales) && <p className="mt-2 max-w-lg text-xs text-muted-foreground">Incluye una muestra institucional parcial. La suma no representa un total consolidado: puede incluir deuda compartida por convenios. Moneda no informada.</p>}
      </div>

      <dl className="grid min-w-0 w-full flex-auto grid-cols-[auto_minmax(0,1fr)_auto_auto] items-center gap-x-2 gap-y-2 text-sm sm:min-w-[18rem] sm:flex-1 sm:grid-cols-[6rem_minmax(0,1fr)_auto_3rem] sm:gap-x-3">
        {segmentos.map((segmento) => {
          // Solo la barra usa una proporción aproximada; los importes conservan su decimal.
          const porcentaje = Number(total) > 0 ? Math.max(0, Math.min(100, (Number(segmento.deuda_vencida) / Number(total)) * 100)) : 0
          return (
            <div key={segmento.nivel} className="contents">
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
      </>}
    </section>
  )
}

const colorBarra: Record<number, string> = {
  1: 'bg-mora-temprana',
  2: 'bg-mora-inicial',
  3: 'bg-mora-tardia',
}

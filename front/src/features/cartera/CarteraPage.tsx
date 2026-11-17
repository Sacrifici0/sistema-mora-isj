import { useState, type FormEvent, type ReactNode } from 'react'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'
import { formatearEntero } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { Ayuda } from '@/shared/ui/Ayuda'
import { useCartera } from './api/useCartera'
import { TablaCartera } from './components/TablaCartera'
import { DetalleDeudaPanel } from './components/DetalleDeudaPanel'
import { FiltrosCarteraMenu, type SegmentoFiltro } from './components/FiltrosCartera'
import type { FiltrosCartera } from './types/cartera'
import { NuevaGestionPanel } from './components/NuevaGestionPanel'
import { useAuth } from '@/shared/auth/useAuth'
import { Paginacion } from '@/shared/ui/Paginacion'

/** Filtros guardados en la URL: los booleanos van como "1"/"0" y lo vacío es "sin filtro". */
const DEFECTOS = {
  q: '',
  fuente_id: '',
  clasificacion_deudor: '',
  segmento_nivel: '',
  sin_clasificar: '',
  sin_vincular: '',
  con_contacto: '',
  con_convenio: '',
  convenio_informado: '',
  importe_min: '',
  seccion: 'activas',
  revision_pendientes: '',
  orden: 'mora',
  page: 1,
}
type EstadoCartera = typeof DEFECTOS

const numero = (valor: string) => (valor === '' ? undefined : Number(valor))
const booleano = (valor: string) => (valor === '' ? undefined : valor === '1')

function aFiltros(url: EstadoCartera): FiltrosCartera {
  return {
    q: url.q || undefined,
    fuente_id: numero(url.fuente_id),
    clasificacion_deudor: url.clasificacion_deudor || undefined,
    segmento_nivel: numero(url.segmento_nivel),
    sin_clasificar: booleano(url.sin_clasificar),
    sin_vincular: booleano(url.sin_vincular),
    con_contacto: booleano(url.con_contacto),
    con_convenio: booleano(url.con_convenio),
    convenio_informado: (url.convenio_informado || undefined) as FiltrosCartera['convenio_informado'],
    importe_min: numero(url.importe_min),
    seccion: url.seccion === 'pagadas' ? 'pagadas' : 'activas',
    revision_pendientes: (url.revision_pendientes || undefined) as FiltrosCartera['revision_pendientes'],
    orden: url.orden === 'importe' ? 'importe' : 'mora',
    direccion: 'desc',
    page: url.page,
    per_page: 25,
  }
}

function aUrl(cambio: Partial<FiltrosCartera>): Partial<EstadoCartera> {
  const url: Record<string, string | number> = {}
  for (const [clave, valor] of Object.entries(cambio)) {
    if (!(clave in DEFECTOS)) continue
    if (clave === 'page') url.page = (valor as number | undefined) ?? 1
    else url[clave] = valor === undefined ? '' : typeof valor === 'boolean' ? (valor ? '1' : '0') : String(valor)
  }
  return url as Partial<EstadoCartera>
}

export function CarteraPage() {
  const { puede } = useAuth()
  const [url, actualizar] = useEstadoUrl(DEFECTOS)
  const filtros = aFiltros(url)
  const [busqueda, setBusqueda] = useState(url.q)
  const [qAplicada, setQAplicada] = useState(url.q)
  if (url.q !== qAplicada) {
    // Atrás y Adelante cambian la URL: el campo sigue a la búsqueda aplicada.
    setQAplicada(url.q)
    setBusqueda(url.q)
  }
  const [deudaSeleccionada, setDeudaSeleccionada] = useState<number | null>(null)
  const [deudaAGestionar, setDeudaAGestionar] = useState<number | null>(null)

  const [revision, setRevision] = useState(0)
  const { filas, meta, resumen, cargando, cargandoResumen, error } = useCartera(filtros, revision)

  // Con un segmento elegido el resumen trae solo ese: se conservan las opciones de la vista completa.
  const [segmentos, setSegmentos] = useState<SegmentoFiltro[]>([])
  if (resumen && filtros.segmento_nivel === undefined && resumen.segmentos !== segmentos) {
    setSegmentos(resumen.segmentos)
  }

  /** Cambiar un filtro vuelve a la primera página (lo resuelve useEstadoUrl). */
  const aplicar = (cambio: Partial<FiltrosCartera>) => actualizar(aUrl(cambio))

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
      <ResumenCartera resumen={resumen} cargando={cargandoResumen} pagadas={filtros.seccion === 'pagadas'} />

      <div className="flex flex-wrap items-center gap-2">
        <form className="flex min-w-0 max-w-full items-center gap-2" onSubmit={buscar} role="search">
          <Input
            value={busqueda}
            onChange={(e) => setBusqueda(e.target.value)}
            placeholder="CM, documento, padrón o nombre"
            aria-label="Buscar en la cartera"
            className="h-8 w-64 max-w-full rounded-sm"
          />
          <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">
            <MagnifyingGlass aria-hidden />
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

        <Select value={filtros.orden} onValueChange={(orden) => aplicar({ orden: orden as 'mora' | 'importe' })}>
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
        <Paginacion
          meta={meta}
          sustantivo="deudas"
          cargando={cargando}
          onCambiar={(page) => aplicar({ page })}
          className="shrink-0 border-t border-border bg-background pt-3"
        />
      )}

      </TabsContent>
      <DetalleDeudaPanel deudaId={deudaSeleccionada} onCerrar={() => setDeudaSeleccionada(null)} onActualizada={() => setRevision(v => v + 1)} />
      {puede('registrar_acciones') && (
        <NuevaGestionPanel
          deudaId={deudaAGestionar}
          onCerrar={() => setDeudaAGestionar(null)}
          onRegistrada={() => {
            setDeudaAGestionar(null)
            setRevision((valor) => valor + 1)
          }}
        />
      )}
    </Tabs>
  )
}

function ResumenCartera({ resumen, cargando, pagadas }: { resumen: ReturnType<typeof useCartera>['resumen']; cargando: boolean; pagadas: boolean }) {
  if (!resumen) {
    return (
      <section aria-label="Resumen de la cartera" aria-busy={cargando} className="min-h-52 space-y-4 rounded-sm border border-border bg-card px-5 py-4 sm:min-h-36">
        <span role="status" className="sr-only">{cargando ? 'Cargando resumen de la cartera…' : 'Resumen de la cartera no disponible.'}</span>
        <div aria-hidden="true" className="grid grid-cols-2 gap-x-8 gap-y-3 sm:grid-cols-4">
          {[0, 1, 2, 3].map((i) => <div key={i}><Skeleton className="h-4 w-24" /><Skeleton className="mt-1.5 h-7 w-32" /></div>)}
        </div>
        <div aria-hidden="true" className="space-y-2">
          <Skeleton className="h-2 w-full" />
          <Skeleton className="h-5 w-2/3" />
        </div>
      </section>
    )
  }

  const total = Number(resumen.deuda_vencida ?? 0)
  // Solo la barra y el porcentaje usan una proporción aproximada; los importes conservan su decimal.
  const porcentaje = (importe: string | null) => (total > 0 ? Math.max(0, Math.min(100, (Number(importe) / total) * 100)) : 0)

  return (
    <section aria-label="Resumen de la cartera" aria-busy={cargando} className="min-h-52 space-y-4 rounded-sm border border-border bg-card px-5 py-4 sm:min-h-36">
      {cargando && <span role="status" className="sr-only">Actualizando resumen de la cartera…</span>}
      <dl className="grid grid-cols-2 gap-x-8 gap-y-3 sm:grid-cols-4">
        <Kpi
          etiqueta={pagadas ? 'Último importe informado' : 'Deuda vencida'}
          valor={formatearImporte(resumen.deuda_vencida)}
          ayuda={(pagadas || resumen.institucionales > 0 || resumen.sin_importe > 0) && <>
            {pagadas && <p>Importes históricos conservados: no representan saldo activo ni la suma de cobros recibidos.</p>}
            {resumen.institucionales > 0 && <p>Muestra institucional parcial, sin moneda informada. Puede incluir deuda compartida por convenios.</p>}
            {resumen.sin_importe > 0 && <p>{formatearEntero(resumen.sin_importe)} {resumen.sin_importe === 1 ? 'deuda sin importe informado' : 'deudas sin importe informado'}.</p>}
          </>}
        />
        <Kpi etiqueta="Padrones" valor={formatearEntero(resumen.padrones)} />
        <Kpi etiqueta="Facturas" valor={formatearEntero(resumen.facturas)} />
        <Kpi etiqueta="Sin segmento" valor={formatearEntero(resumen.sin_clasificar)} />
      </dl>

      {resumen.segmentos.length > 0 && (
        <div className="space-y-2">
          <div aria-hidden className="flex h-2 overflow-hidden rounded-sm bg-muted">
            {resumen.segmentos.map((segmento) => (
              <span
                key={segmento.nivel}
                className={cn('h-full', colorSegmento[segmento.nivel] ?? 'bg-muted-foreground')}
                style={{ width: `${porcentaje(segmento.deuda_vencida)}%` }}
              />
            ))}
          </div>
          <div className="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm">
            <ul aria-label="Deuda vencida por segmento" className="contents">
              {resumen.segmentos.map((segmento) => (
                <li key={segmento.nivel} className="flex items-center gap-2">
                  <span aria-hidden className={cn('size-2.5 rounded-[2px]', colorSegmento[segmento.nivel] ?? 'bg-muted-foreground')} />
                  <span className="text-muted-foreground">{segmento.nombre}</span>
                  <span className="tabular-nums">{formatearImporte(segmento.deuda_vencida)}</span>
                  <span className="text-muted-foreground tabular-nums">{porcentaje(segmento.deuda_vencida).toFixed(0)}%</span>
                </li>
              ))}
            </ul>
            {resumen.segmentos_no_sumables && (
              <Ayuda etiqueta="Sobre los segmentos">
                <p>Una deuda puede estar en varios segmentos según su clasificación: los subtotales no se suman. El total cuenta cada deuda una vez.</p>
              </Ayuda>
            )}
          </div>
        </div>
      )}
    </section>
  )
}

function Kpi({ etiqueta, valor, ayuda }: { etiqueta: string; valor: string; ayuda?: ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="flex items-center gap-1.5 text-sm text-muted-foreground">
        {etiqueta}
        {ayuda && <Ayuda etiqueta={`Sobre ${etiqueta.toLowerCase()}`}>{ayuda}</Ayuda>}
      </dt>
      <dd className="mt-0.5 truncate font-heading text-2xl font-semibold tracking-tight tabular-nums">{valor}</dd>
    </div>
  )
}

const colorSegmento: Record<number, string> = {
  1: 'bg-mora-temprana',
  2: 'bg-mora-inicial',
  3: 'bg-mora-tardia',
}

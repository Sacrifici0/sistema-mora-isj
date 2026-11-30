import { useState } from 'react'
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { formatearEntero } from '@/shared/lib/formato'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { useCartera } from './api/useCartera'
import { TablaCartera, type OrdenCartera } from './components/TablaCartera'
import { FiltrosCarteraMenu, type SegmentoFiltro } from './components/FiltrosCartera'
import type { FiltrosCartera } from './types/cartera'
import { NuevaGestionPanel } from './components/NuevaGestionPanel'
import { useAuth } from '@/shared/auth/useAuth'
import { Paginacion } from '@/shared/ui/Paginacion'
import { BarraFiltros, CajaResultados, CampoBusqueda, EstadoResultados, FiltroSelect, SinResultados } from '@/shared/ui/BarraFiltros'
import {
  BotonExportarReporte,
} from '@/features/reportes/components/BotonExportarReporte'

/** Filtros guardados en la URL: los booleanos van como "1"/"0" y lo vacío es "sin filtro". */
const DEFECTOS = {
  q: '',
  fuente_id: '',
  clasificacion_deudor: '',
  segmento_nivel: '',
  sin_clasificar: '',
  sin_vincular: '',
  con_contacto: '',
  con_gestion: '',
  con_convenio: '',
  convenio_informado: '',
  importe_min: '',
  seccion: 'activas',
  revision_pendientes: '',
  orden: 'mora',
  direccion: '',
  page: 1,
}
type EstadoCartera = typeof DEFECTOS

const numero = (valor: string) => (valor === '' ? undefined : Number(valor))
const booleano = (valor: string) => (valor === '' ? undefined : valor === '1')
const ORDENES: OrdenCartera[] = ['mora', 'importe', 'contribuyente']
/** El contribuyente se lee de la A a la Z; mora e importe, de mayor a menor. */
const direccionInicial = (orden: OrdenCartera) => (orden === 'contribuyente' ? 'asc' : 'desc')

function aFiltros(url: EstadoCartera): FiltrosCartera {
  const orden = ORDENES.find(valor => valor === url.orden) ?? 'mora'
  return {
    q: url.q || undefined,
    fuente_id: numero(url.fuente_id),
    clasificacion_deudor: url.clasificacion_deudor || undefined,
    segmento_nivel: numero(url.segmento_nivel),
    sin_clasificar: booleano(url.sin_clasificar),
    sin_vincular: booleano(url.sin_vincular),
    con_contacto: booleano(url.con_contacto),
    con_gestion: booleano(url.con_gestion),
    con_convenio: booleano(url.con_convenio),
    convenio_informado: (url.convenio_informado || undefined) as FiltrosCartera['convenio_informado'],
    importe_min: numero(url.importe_min),
    seccion: url.seccion === 'pagadas' ? 'pagadas' : 'activas',
    revision_pendientes: (url.revision_pendientes || undefined) as FiltrosCartera['revision_pendientes'],
    orden,
    direccion: url.direccion === 'asc' || url.direccion === 'desc' ? url.direccion : direccionInicial(orden),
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

/** «Estado» agrupa en un solo control tres filtros del backend; elegir uno limpia los otros. */
const ESTADOS: { valor: string; etiqueta: string; filtro: Partial<FiltrosCartera> }[] = [
  { valor: 'revision', etiqueta: 'Requiere revisión', filtro: { revision_pendientes: 'abierta' } },
  { valor: 'reaparecida', etiqueta: 'Con reapariciones', filtro: { revision_pendientes: 'reaparecida' } },
  { valor: 'sin_vincular', etiqueta: 'Persona sin vincular', filtro: { sin_vincular: true } },
  { valor: 'vinculada', etiqueta: 'Persona vinculada', filtro: { sin_vincular: false } },
  { valor: 'con_convenio', etiqueta: 'Con convenio vigente', filtro: { con_convenio: true } },
  { valor: 'sin_convenio', etiqueta: 'Sin convenio vigente', filtro: { con_convenio: false } },
]
const SIN_ESTADO: Partial<FiltrosCartera> = { revision_pendientes: undefined, sin_vincular: undefined, con_convenio: undefined }
const estadoActual = (filtros: FiltrosCartera) =>
  ESTADOS.find(({ filtro }) => Object.entries(filtro).every(([clave, valor]) => filtros[clave as keyof FiltrosCartera] === valor))

/** Filtros poco usados del menú «Más filtros»: segmento, origen y estado están a la vista. */
const contarMasFiltros = (filtros: FiltrosCartera) => [
  filtros.clasificacion_deudor, filtros.con_contacto, filtros.con_gestion, filtros.convenio_informado, filtros.importe_min,
].filter(valor => valor !== undefined).length

const ETIQUETAS_ORDEN: Record<OrdenCartera, string> = { mora: 'Días de mora', importe: 'Deuda vencida', contribuyente: 'Contribuyente' }

export function CarteraPage() {
  const { puede } = useAuth()
  const [url, actualizar] = useEstadoUrl(DEFECTOS)
  const filtros = aFiltros(url)
  const parametrosReporte = Object.fromEntries(
  Object.entries(filtros).filter(
    ([clave, valor]) =>
      ![
        'page',
        'per_page',
        'orden',
        'direccion',
      ].includes(clave) &&
      valor !== undefined &&
      valor !== null &&
      valor !== '',
  ),
)
  const [busqueda, setBusqueda] = useState(url.q)
  const [qAplicada, setQAplicada] = useState(url.q)
  if (url.q !== qAplicada) {
    // Atrás y Adelante cambian la URL: el campo sigue a la búsqueda aplicada.
    setQAplicada(url.q)
    setBusqueda(url.q)
  }
  const [deudaAGestionar, setDeudaAGestionar] = useState<number | null>(null)

  const [revision, setRevision] = useState(0)
  const { filas, meta, resumen, cargando, error } = useCartera(filtros, revision)

  // Con un segmento elegido el resumen trae solo ese: se conservan las opciones de la vista completa.
  const [segmentos, setSegmentos] = useState<SegmentoFiltro[]>([])
  if (resumen && filtros.segmento_nivel === undefined && resumen.segmentos !== segmentos) {
    setSegmentos(resumen.segmentos)
  }

  /** Cambiar un filtro vuelve a la primera página (lo resuelve useEstadoUrl). */
  const aplicar = (cambio: Partial<FiltrosCartera>) => actualizar(aUrl(cambio))
  const pagadas = filtros.seccion === 'pagadas'
  const orden = filtros.orden ?? 'mora'
  const direccion = filtros.direccion ?? 'desc'

  function ordenar(columna: OrdenCartera) {
    aplicar({ orden: columna, direccion: columna === orden ? (direccion === 'asc' ? 'desc' : 'asc') : direccionInicial(columna) })
  }

  const segmento = filtros.sin_clasificar ? 'sin' : filtros.segmento_nivel?.toString() ?? ''
  const nombreSegmento = segmentos.find(s => s.nivel === filtros.segmento_nivel)?.nombre
  const estado = estadoActual(filtros)
  const fuente = resumen?.fuentes.find(f => f.id === filtros.fuente_id)
  const masFiltros = contarMasFiltros(filtros)
  const aplicados = [
    filtros.q && `«${filtros.q}»`,
    segmento === 'sin' ? 'sin segmento' : nombreSegmento && `segmento ${nombreSegmento}`,
    fuente && `origen ${fuente.nombre}`,
    estado && estado.etiqueta.toLowerCase(),
    masFiltros > 0 && (masFiltros === 1 ? '1 filtro más' : `${masFiltros} filtros más`),
  ].filter(Boolean) as string[]

  function limpiar() {
    setBusqueda('')
    aplicar({
      q: undefined, fuente_id: undefined, segmento_nivel: undefined, sin_clasificar: undefined, ...SIN_ESTADO,
      clasificacion_deudor: undefined, con_contacto: undefined, con_gestion: undefined, convenio_informado: undefined, importe_min: undefined,
    })
  }

  return (
    <div className="space-y-4">
      <BarraFiltros>
        <CampoBusqueda consultaAplicada={url.q} valor={busqueda} onCambiar={setBusqueda} onBuscar={q => actualizar({ q })} ayuda="CM, documento, padrón o nombre" />
        <FiltroSelect
          etiqueta="Segmento"
          valor={segmento}
          opciones={[...segmentos.map(s => ({ valor: String(s.nivel), texto: s.nombre })), { valor: 'sin', texto: 'Sin segmento' }]}
          onCambiar={(valor) => aplicar({ segmento_nivel: valor === '' || valor === 'sin' ? undefined : Number(valor), sin_clasificar: valor === 'sin' ? true : undefined, rango_mora_id: undefined })}
        />
        <FiltroSelect
          etiqueta="Origen"
          valor={filtros.fuente_id?.toString() ?? ''}
          opciones={(resumen?.fuentes ?? []).map(f => ({ valor: String(f.id), texto: f.nombre }))}
          onCambiar={(valor) => aplicar({ fuente_id: valor === '' ? undefined : Number(valor) })}
        />
        <FiltroSelect
          etiqueta="Estado"
          valor={estado?.valor ?? ''}
          opciones={ESTADOS.filter(e => !pagadas || !e.filtro.revision_pendientes).map(e => ({ valor: e.valor, texto: e.etiqueta }))}
          onCambiar={(valor) => aplicar({ ...SIN_ESTADO, ...ESTADOS.find(e => e.valor === valor)?.filtro })}
        />
        <FiltroSelect
          etiqueta="Ordenar por"
          valor={orden}
          todos={null}
          alinear="end"
          opciones={ORDENES.map(o => ({ valor: o, texto: ETIQUETAS_ORDEN[o] }))}
          onCambiar={(valor) => aplicar({ orden: valor as OrdenCartera, direccion: direccionInicial(valor as OrdenCartera) })}
        />
        <FiltrosCarteraMenu filtros={filtros} activos={masFiltros} clasificaciones={resumen?.clasificaciones_deudor ?? []} onAplicar={aplicar} />
      </BarraFiltros>
      <div className="flex justify-end">
      <BotonExportarReporte
        tipo="cartera"
        parametros={parametrosReporte}
        deshabilitado={
          cargando ||
          busqueda.trim() !== url.q
        }
      />
    </div>

      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}

      <CajaResultados
        etiqueta="Deudas"
        izquierda={
          <Tabs value={pagadas ? 'pagadas' : 'activas'} onValueChange={valor => { aplicar({ seccion: valor as 'activas' | 'pagadas', revision_pendientes: undefined }); setDeudaAGestionar(null) }}>
            <TabsList aria-label="Secciones de cartera" className="h-auto gap-1 rounded-none border-0 bg-transparent p-0">
              {(['activas', 'pagadas'] as const).map(valor => (
                <TabsTrigger key={valor} value={valor} className="h-11 gap-2 rounded-none border-0 border-b-[3px] border-transparent bg-transparent px-3.5 text-sm font-semibold text-muted-foreground shadow-none data-[state=active]:border-primary data-[state=active]:bg-transparent data-[state=active]:text-foreground data-[state=active]:shadow-none">
                  {valor === 'activas' ? 'Activas' : 'Pagadas'}
                  {meta && (valor === 'pagadas') === pagadas && <span className="ml-1.5 rounded-full bg-primary px-2 text-xs tabular-nums text-primary-foreground">{formatearEntero(meta.total)}</span>}
                </TabsTrigger>
              ))}
            </TabsList>
          </Tabs>
        }
        estado={<EstadoResultados cargando={cargando} total={meta?.total} singular="deuda" plural="deudas" aplicados={aplicados} onLimpiar={limpiar} />}
      >
        {!cargando && filas.length === 0
          ? <SinResultados mensaje="No hay deudas que coincidan con los filtros." ayuda="Probá con otra búsqueda o quitá alguno de los filtros aplicados." onLimpiar={aplicados.length > 0 ? limpiar : undefined} />
          : <TablaCartera filas={filas} cargando={cargando} pagadas={pagadas} orden={orden} direccion={direccion} onOrdenar={ordenar} onGestionar={setDeudaAGestionar} />}
      </CajaResultados>

      {meta && meta.total > 0 && (
        <Paginacion meta={meta} sustantivo="deudas" cargando={cargando} onCambiar={(page) => aplicar({ page })} />
      )}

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
    </div>
  )
}

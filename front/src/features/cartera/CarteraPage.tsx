import { useState } from 'react'
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { formatearEntero } from '@/shared/lib/formato'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { useCartera } from './api/useCartera'
import { TablaCartera, type OrdenCartera } from './components/TablaCartera'
import { FiltrosDeCartera, type SegmentoFiltro } from './components/FiltrosCartera'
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
  con_contacto: '',
  con_gestion: '',
  convenio_informado: '',
  importe_min: '',
  seccion: 'activas',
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
    con_contacto: booleano(url.con_contacto),
    con_gestion: booleano(url.con_gestion),
    convenio_informado: (url.convenio_informado || undefined) as FiltrosCartera['convenio_informado'],
    importe_min: numero(url.importe_min),
    seccion: url.seccion === 'pagadas' || url.seccion === 'en_revision' ? url.seccion : 'activas',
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
  const { filas, meta, resumen, totalesPorSeccion, cargando, error } = useCartera(filtros, revision)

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
  const fuente = resumen?.fuentes.find(f => f.id === filtros.fuente_id)
  const aplicados = [
    filtros.q && `«${filtros.q}»`,
    segmento === 'sin' ? 'sin segmento' : nombreSegmento && `segmento ${nombreSegmento}`,
    fuente && `origen ${fuente.nombre}`,
    filtros.clasificacion_deudor && `clasificación ${resumen?.clasificaciones_deudor.find(c => c.codigo === filtros.clasificacion_deudor)?.nombre ?? filtros.clasificacion_deudor}`,
    filtros.con_gestion !== undefined && (filtros.con_gestion ? 'gestiones registradas' : 'ninguna gestión registrada'),
    filtros.con_contacto !== undefined && (filtros.con_contacto ? 'contactos locales' : 'ningún contacto local'),
    filtros.convenio_informado && `convenio informado: ${filtros.convenio_informado === 'SI' ? 'sí' : 'no'}`,
    filtros.importe_min !== undefined && `deuda vencida mínima de $ ${formatearEntero(filtros.importe_min)}`,
  ].filter(Boolean) as string[]

  function limpiar() {
    setBusqueda('')
    aplicar({
      q: undefined, fuente_id: undefined, segmento_nivel: undefined, sin_clasificar: undefined,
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
        <FiltrosDeCartera filtros={filtros} clasificaciones={resumen?.clasificaciones_deudor ?? []} onAplicar={aplicar} />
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
          <Tabs value={filtros.seccion} onValueChange={valor => { aplicar({ seccion: valor as FiltrosCartera['seccion'] }); setDeudaAGestionar(null) }}>
            <TabsList aria-label="Secciones de cartera" className="h-auto gap-1 rounded-none border-0 bg-transparent p-0">
              {([['activas', 'Activas'], ['en_revision', 'En revisión'], ['pagadas', 'Pagadas']] as const).map(([valor, etiqueta]) => (
                <TabsTrigger key={valor} value={valor} className="h-11 gap-2 rounded-none border-0 border-b-[3px] border-transparent bg-transparent px-3.5 text-sm font-semibold text-muted-foreground shadow-none data-[state=active]:border-primary data-[state=active]:bg-transparent data-[state=active]:text-foreground data-[state=active]:shadow-none">
                  {etiqueta}
                  <span className={`rounded-full px-2 text-xs tabular-nums ${valor === filtros.seccion ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'}`}>
                    {totalesPorSeccion ? formatearEntero(totalesPorSeccion[valor]) : '—'}
                  </span>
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

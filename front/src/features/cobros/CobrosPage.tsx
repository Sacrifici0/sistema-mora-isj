import { useEffect, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { ArrowDown, ArrowUp, ArrowsDownUp, Eye } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DatePicker } from '@/components/ui/date-picker'
import { Skeleton } from '@/components/ui/skeleton'
import { formatearFecha, SIN_DATO } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { cn } from '@/shared/lib/utils'
import { BarraFiltros, CajaResultados, CampoBusqueda, CampoFiltro, EstadoResultados, FiltroSelect, MasFiltros, SinResultados } from '@/shared/ui/BarraFiltros'
import { Paginacion } from '@/shared/ui/Paginacion'
import { listarCobros, type FiltrosCobros, type ListadoCobros } from './api'
import { DetalleCobroPanel } from './DetalleCobroPanel'

const DEFECTOS: FiltrosCobros = { q: '', fuente_id: '', estado: '', desde: '', hasta: '', orden: 'fecha', direccion: 'desc', page: 1 }
const SIN_FILTROS: Partial<FiltrosCobros> = { q: '', fuente_id: '', estado: '', desde: '', hasta: '' }

const COLUMNAS: { titulo: string; orden?: 'fecha' | 'importe'; derecha?: boolean; oculto?: boolean }[] = [
  { titulo: 'Fecha', orden: 'fecha' },
  { titulo: 'CM' },
  { titulo: 'Contribuyente' },
  { titulo: 'N.º de cobro' },
  { titulo: 'Origen' },
  { titulo: 'Importe', orden: 'importe', derecha: true },
  { titulo: 'Motivo' },
  { titulo: 'Acciones', oculto: true },
]

export function CobrosPage() {
  const [filtros, actualizar] = useEstadoUrl(DEFECTOS)
  const [busqueda, setBusqueda] = useState(filtros.q)
  const [qPrevia, setQPrevia] = useState(filtros.q)
  const [resultado, setResultado] = useState<{ clave: string; listado?: ListadoCobros; error?: string }>()
  const { id } = useParams()
  const { search } = useLocation()
  const navegar = useNavigate()

  // Atrás o un enlace cambian `q` en la URL: el campo la sigue.
  if (qPrevia !== filtros.q) {
    setQPrevia(filtros.q)
    setBusqueda(filtros.q)
  }

  const clave = JSON.stringify(filtros)
  useEffect(() => {
    const controlador = new AbortController()
    listarCobros(filtros, controlador.signal)
      .then(listado => { if (!controlador.signal.aborted) setResultado({ clave, listado }) })
      .catch((e: unknown) => { if (!controlador.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudieron cargar los cobros.' }) })
    return () => controlador.abort()
  }, [clave, filtros])

  const vigente = resultado?.clave === clave ? resultado : undefined
  const listado = vigente?.listado ?? (resultado?.listado)
  const cargando = !vigente
  const fuentes = listado?.fuentes ?? []

  const fuente = fuentes.find(f => String(f.id) === filtros.fuente_id)
  const masFiltros = [filtros.desde, filtros.hasta].filter(Boolean).length
  const aplicados = [
    filtros.q && `«${filtros.q}»`,
    fuente && `origen ${fuente.nombre}`,
    filtros.estado && (filtros.estado === 'pago' ? 'motivo pago' : 'otro motivo'),
    masFiltros > 0 && (masFiltros === 1 ? '1 filtro más' : `${masFiltros} filtros más`),
  ].filter(Boolean) as string[]
  const limpiar = () => { setBusqueda(''); actualizar(SIN_FILTROS) }

  function ordenar(columna: 'fecha' | 'importe') {
    actualizar({ orden: columna, direccion: filtros.orden === columna && filtros.direccion === 'desc' ? 'asc' : 'desc' })
  }

  return (
    <div className="space-y-4">
      <BarraFiltros>
        <CampoBusqueda valor={busqueda} onCambiar={setBusqueda} onBuscar={q => actualizar({ q })} ayuda="CM, número de cobro o contribuyente" maxLength={100} />
        <FiltroSelect etiqueta="Origen" valor={filtros.fuente_id} opciones={fuentes.map(f => ({ valor: String(f.id), texto: f.nombre }))} onCambiar={v => actualizar({ fuente_id: v })} />
        <FiltroSelect etiqueta="Motivo" valor={filtros.estado} opciones={[{ valor: 'pago', texto: 'Pago' }, { valor: 'otro', texto: 'Otros motivos' }]} onCambiar={v => actualizar({ estado: v })} />
        <MasFiltros activos={masFiltros} onLimpiar={() => actualizar({ desde: '', hasta: '' })}>
          <CampoFiltro id="cobros-desde" etiqueta="Cobrado desde">
            <DatePicker id="cobros-desde" etiqueta="Cobrado desde" value={filtros.desde} onChange={v => actualizar({ desde: v })} />
          </CampoFiltro>
          <CampoFiltro id="cobros-hasta" etiqueta="Cobrado hasta">
            <DatePicker id="cobros-hasta" etiqueta="Cobrado hasta" value={filtros.hasta} onChange={v => actualizar({ hasta: v })} despuesDe={filtros.desde || undefined} />
          </CampoFiltro>
        </MasFiltros>
      </BarraFiltros>

      {vigente?.error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{vigente.error}</p>}

      <CajaResultados
        etiqueta="Cobros"
        izquierda={listado && <p className="py-2 text-sm">Total cobrado: <strong className="tabular-nums">{formatearImporte(listado.importe_total)}</strong><span className="text-muted-foreground"> · solo facturas canceladas por pago</span></p>}
        estado={<EstadoResultados cargando={cargando} total={vigente?.listado?.meta.total} singular="cobro" plural="cobros" aplicados={aplicados} onLimpiar={limpiar} />}
      >
        {!cargando && listado && listado.data.length === 0
          ? <SinResultados mensaje="No hay cobros que coincidan con los filtros." ayuda="Los cobros llegan con la sincronización de cobros." onLimpiar={aplicados.length > 0 ? limpiar : undefined} />
          : <div className="overflow-x-auto">
            <table className="w-full min-w-[52rem] border-collapse text-sm">
              <thead className="tabla-encabezado">
                <tr>
                  {COLUMNAS.map(({ titulo, orden, derecha, oculto }) => {
                    const activa = orden === filtros.orden
                    const Flecha = !activa ? ArrowsDownUp : filtros.direccion === 'asc' ? ArrowUp : ArrowDown
                    return (
                      <th key={titulo} scope="col" aria-sort={orden ? (activa ? (filtros.direccion === 'asc' ? 'ascending' : 'descending') : 'none') : undefined} className={cn('whitespace-nowrap px-3 py-2.5 text-left', derecha && 'text-right')}>
                        {oculto ? <span className="sr-only">{titulo}</span> : orden ? (
                          <button type="button" onClick={() => ordenar(orden)} className={cn('inline-flex items-center gap-1.5 rounded-sm hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring', activa && 'text-marca-texto')}>
                            {titulo}<Flecha className={cn('size-3.5', !activa && 'opacity-50')} aria-hidden />
                          </button>
                        ) : titulo}
                      </th>
                    )
                  })}
                </tr>
              </thead>
              <tbody>
                {cargando && !listado && Array.from({ length: 8 }).map((_, i) => (
                  <tr key={i} className="border-b border-border last:border-b-0">
                    {COLUMNAS.map(c => <td key={c.titulo} className="px-3 py-3"><Skeleton className="h-3.5 w-full" /></td>)}
                  </tr>
                ))}
                {listado?.data.map(cobro => (
                  <tr key={cobro.id} className={cn('border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60', cargando && 'opacity-60')}>
                    <td className="whitespace-nowrap px-3 py-3 tabular-nums">{formatearFecha(cobro.fecha_cobro)}{cobro.hora_cobro && <span className="block text-xs text-muted-foreground">{cobro.hora_cobro.slice(0, 5)}</span>}</td>
                    <td className="whitespace-nowrap px-3 py-3 font-mono text-xs">CM {cobro.cm}</td>
                    <td className="px-3 py-3 font-medium">{cobro.contribuyente?.nombre ?? <span className="font-normal text-muted-foreground">Persona sin vincular</span>}</td>
                    <td className="whitespace-nowrap px-3 py-3 font-mono text-xs">{cobro.numero_cobro}</td>
                    <td className="whitespace-nowrap px-3 py-3">{cobro.fuente.nombre}</td>
                    <td className={cn('whitespace-nowrap px-3 py-3 text-right font-medium tabular-nums', !cobro.es_pago && 'text-muted-foreground')}>{cobro.importe_informado === null ? SIN_DATO : formatearImporte(cobro.importe_informado)}</td>
                    <td className="px-3 py-3"><Badge variant={cobro.es_pago ? 'exito' : 'advertencia'}>{cobro.es_pago ? 'Pago' : 'Otro motivo'}</Badge></td>
                    <td className="whitespace-nowrap px-3 py-3 text-right">
                      <Button variant="outline" size="sm" onClick={() => navegar(`/cobros/${cobro.id}${search}`)} aria-label={`Ver detalle del cobro ${cobro.numero_cobro}`}>
                        <Eye aria-hidden />Ver detalle
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>}
      </CajaResultados>

      {listado && listado.meta.total > 0 && <Paginacion meta={listado.meta} sustantivo="cobros" cargando={cargando} onCambiar={page => actualizar({ page })} />}
      <DetalleCobroPanel cobroId={id ? Number(id) : null} onCerrar={() => navegar(`/cobros${search}`)} />
    </div>
  )
}

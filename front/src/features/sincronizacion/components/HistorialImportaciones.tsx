import { useEffect, useRef, useState } from 'react'
import { ArrowClockwise, ArrowLeft, CircleNotch, Eye } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { api } from '@/shared/api/http'
import { formatearEntero, formatearFechaHora } from '@/shared/lib/formato'
import { FechaHora } from '@/shared/ui/FechaHora'
import { PanelLateral } from '@/shared/ui/PanelLateral'
import { Paginacion } from '@/shared/ui/Paginacion'
import { enCurso, parametrosEjecucion, type Ejecucion } from '../ejecuciones'
import { EstadoImportacion, ResumenOrigen } from './ResumenOrigen'
import { DatosRecibidos } from './DatosRecibidos'
import { CajaResultados, EstadoResultados } from '@/shared/ui/BarraFiltros'

export function HistorialImportaciones({ historial, onVolver, onSeleccionar }: { historial: Ejecucion[]; onVolver: () => void; onSeleccionar: (fila: Ejecucion) => void }) {
  return <section className="space-y-4" aria-labelledby="titulo-historial-pendientes">
    <Button variant="ghost" onClick={onVolver}><ArrowLeft aria-hidden />Volver a pendientes</Button>
    <h2 id="titulo-historial-pendientes" className="text-xl font-semibold">Historial de pendientes</h2>
    <CajaResultados etiqueta="Ejecuciones" estado={<EstadoResultados cargando={false} total={historial.length} singular="ejecución" plural="ejecuciones" />}>
    <div className="overflow-x-auto">
      <table className="w-full text-left text-sm">
        <thead className="tabla-encabezado"><tr>{['Ejecución', 'Inicio', 'Fin', 'Estado', 'Incidencias', 'Detalle'].map(t => <th key={t} scope="col" className="px-4 py-3">{t}</th>)}</tr></thead>
        <tbody>{historial.map(fila => <tr key={fila.id} className="border-t border-border">
          <td className="px-4 py-3 font-medium">#{fila.id}<span className="block text-xs font-normal text-muted-foreground">{fila.responsable}{fila.periodo && ` · ${fila.periodo}`}{fila.reintento_de_id && ` · Reintento de #${fila.reintento_de_id}`}</span>{parametrosEjecucion(fila) && <span className="block text-xs font-normal text-muted-foreground">{parametrosEjecucion(fila)}</span>}</td>
          <td className="px-4 py-3"><FechaHora valor={fila.fecha_inicio} /></td>
          <td className="px-4 py-3"><FechaHora valor={fila.fecha_fin} /></td>
          <td className="px-4 py-3"><EstadoImportacion estado={fila.estado} /></td>
          <td className="px-4 py-3 tabular-nums">{formatearEntero(Object.values(fila.origenes).reduce((s, o) => s + (o.resumen?.con_incidencias ?? 0), 0))}</td>
          <td className="px-4 py-3"><Button size="sm" variant="outline" aria-label={`Ver detalle de la ejecución ${fila.id}`} onClick={() => onSeleccionar(fila)}><Eye aria-hidden />Ver detalle</Button></td>
        </tr>)}</tbody>
      </table>
      {historial.length === 0 && <p className="p-6 text-sm text-muted-foreground">Todavía no hay ejecuciones registradas.</p>}
    </div>
    </CajaResultados>
  </section>
}

export function DetalleImportacion({ ejecucion, onCerrar, puedeReintentar, onReintentada }: { ejecucion: Ejecucion | null; onCerrar: () => void; puedeReintentar?: boolean; onReintentada?: (fila: Ejecucion) => void }) {
  return <PanelLateral abierto={ejecucion !== null} onCerrar={onCerrar} idTitulo="detalle-importacion-titulo"
    titulo={`Ejecución #${ejecucion?.id ?? ''}`} subtitulo={ejecucion ? formatearFechaHora(ejecucion.fecha_inicio) : undefined} etiquetaCerrar="Cerrar detalle de importación">
    {ejecucion && <div className="space-y-6">
      <div className="space-y-3"><EstadoImportacion estado={ejecucion.estado} /><p className="text-sm">{ejecucion.mensaje}</p></div>
      <details className="rounded-md border border-border">
      <summary className="cursor-pointer rounded-md px-4 py-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-ring">Ver resumen de la ejecución</summary>
      <div className="space-y-4 border-t border-border p-4">
      <div className="space-y-1 text-sm text-muted-foreground">
        <p>{ejecucion.responsable}{ejecucion.periodo && ` · Período ${ejecucion.periodo}`}</p>
        {ejecucion.programada_para && <p>Programada para: {formatearFechaHora(ejecucion.programada_para)}</p>}
        <p>Inicio del procesamiento: {ejecucion.procesamiento_inicio ? formatearFechaHora(ejecucion.procesamiento_inicio) : 'Sin inicio registrado'}</p>
        {ejecucion.reintento_de_id && <p>Reintento de la ejecución #{ejecucion.reintento_de_id}.</p>}
      </div>
      {puedeReintentar && onReintentada && ['error', 'cancelada'].includes(ejecucion.estado) && Object.values(ejecucion.origenes).some(o => !['ok', 'con_incidencias'].includes(o.estado)) &&
        <ReintentarPendientes key={ejecucion.id} id={ejecucion.id} onReintentada={onReintentada} />}
      {parametrosEjecucion(ejecucion) && <p className="text-sm text-muted-foreground">{parametrosEjecucion(ejecucion)}</p>}
      <div className="divide-y divide-border rounded-md border border-border">
        {Object.entries(ejecucion.origenes).map(([nombre, origen]) => <ResumenOrigen key={nombre} nombre={nombre} origen={origen} detenida={!enCurso(ejecucion) || ejecucion.estado === 'deteniendo'} />)}
      </div>
      </div>
      </details>
      {enCurso(ejecucion) ? <p className="text-sm text-muted-foreground">Las incidencias se ven al terminar la ejecución.</p>
        : <IncidenciasPaginadas key={ejecucion.id} id={ejecucion.id} />}
    </div>}
  </PanelLateral>
}

function ReintentarPendientes({ id, onReintentada }: { id: number; onReintentada: (fila: Ejecucion) => void }) {
  const [enviando, setEnviando] = useState(false)
  const [error, setError] = useState('')
  async function reintentar() {
    setEnviando(true)
    setError('')
    try {
      const respuesta = await api.post<{ ejecucion: Ejecucion }>(`/sincronizacion/importaciones/${id}/reintentar`)
      onReintentada(respuesta.ejecucion)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo encolar el reintento.')
      setEnviando(false)
    }
  }
  return <div className="space-y-2">
    <p className="text-xs text-muted-foreground">Se consultarán desde el principio únicamente los orígenes fallidos o pendientes. Los resultados anteriores se conservan.</p>
    <Button variant="outline" disabled={enviando} onClick={() => void reintentar()}>{enviando ? <CircleNotch className="animate-spin motion-reduce:animate-none" aria-hidden /> : <ArrowClockwise aria-hidden />}{enviando ? 'Encolando…' : 'Reintentar orígenes pendientes'}</Button>
    {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
  </div>
}

type Incidencia = { id: number; cm: string | null; origen: string; resultado: string; incidencias: string[]; version_id: number; datos_json: string }
type Pagina = { data: Incidencia[]; meta: { current_page: number; last_page: number; total: number; from: number | null; to: number | null } }

function IncidenciasPaginadas({ id }: { id: number }) {
  const [pagina, setPagina] = useState(1)
  const titulo = useRef<HTMLHeadingElement>(null)
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ clave: string; datos?: Pagina; error?: string }>()
  const clave = `${id}:${pagina}:${intento}`
  const actual = resultado?.clave === clave ? resultado : undefined
  const cargando = !actual
  useEffect(() => {
    const abort = new AbortController()
    void api.get<Pagina>(`/sincronizacion/importaciones/${id}/incidencias?page=${pagina}&per_page=50`, { signal: abort.signal }).then(
      datos => { if (!abort.signal.aborted) setResultado({ clave, datos }) },
      (e: unknown) => { if (!abort.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudieron cargar las incidencias.' }) },
    )
    return () => abort.abort()
  }, [id, pagina, clave])
  const datos = actual?.datos
  function cambiarPagina(numero: number) {
    setPagina(numero)
    titulo.current?.focus({ preventScroll: true })
    titulo.current?.scrollIntoView({ block: 'start' })
  }
  return <section className="space-y-4" aria-labelledby="titulo-incidencias">
    <h3 ref={titulo} tabIndex={-1} id="titulo-incidencias" className="font-semibold focus-visible:outline-2 focus-visible:outline-ring">Incidencias</h3>
    {cargando && <p role="status" className="text-sm">Cargando página {pagina}…</p>}
    {actual?.error && <div role="alert" className="space-y-2 text-sm text-destructive"><p>{actual.error}</p><Button variant="outline" size="sm" onClick={() => setIntento(v => v + 1)}><ArrowClockwise aria-hidden />Reintentar</Button></div>}
    {datos && <>
      {datos.meta.total === 0 ? <p role="status" className="text-sm text-muted-foreground">Esta ejecución no tiene incidencias.</p>
        : <p className="text-sm text-muted-foreground">{datos.meta.total === 1 ? '1 registro con incidencias' : `${formatearEntero(datos.meta.total)} registros con incidencias`}</p>}
      <ul className="divide-y divide-border">{datos.data.map(fila => <li key={fila.id} className="space-y-2 py-4">
        <div className="flex flex-wrap items-center justify-between gap-2"><span className="text-sm font-semibold">CM {fila.cm ?? 'no informado'}</span><span className="text-xs text-muted-foreground">{fila.origen}</span></div>
        <p className="text-xs font-medium text-advertencia-texto">{fila.resultado === 'pendiente' ? 'Pendiente de guardar' : 'Guardado con observaciones'}</p>
        <ul className="list-disc space-y-1 pl-4 text-sm text-muted-foreground">{fila.incidencias.map((texto, i) => <li key={i}>{texto}</li>)}</ul>
        <DatosRecibidos datosJson={fila.datos_json} version={fila.version_id} />
      </li>)}</ul>
      {datos.meta.last_page > 1 && <Paginacion meta={datos.meta} sustantivo="registros con incidencias" onCambiar={cambiarPagina} className="border-t border-border pt-4" />}
    </>}
  </section>
}

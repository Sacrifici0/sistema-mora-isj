import { useEffect, useState } from 'react'
import { ArrowClockwise, CaretLeft, CaretRight, Receipt } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Ayuda } from '@/shared/ui/Ayuda'
import { api } from '@/shared/api/http'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import { formatearFechaHora } from '@/shared/lib/formato'
import { fechaVisible } from '@/shared/lib/fecha'

type Cobro = { id: number; numero_cobro: string; fecha_cobro: string; hora_cobro: string | null; importe_informado: string | null; motivo_anulacion: string | null; ultima_consulta_en: string; incidencias: string[]; otros_padrones: number; vinculacion_pendiente: boolean }
type Respuesta = {
  data: Cobro[]; current_page: number; last_page: number; total: number
  fuente: { id: number; nombre: string } | null
  ultima_consulta_origen: { fecha_desde: string; fecha_hasta: string; fecha_inicio: string; fecha_fin: string | null; estado: string; provisional: boolean } | null
  ultima_observacion_padron: { consultado_en: string; resultado: string; incidencias: string[] } | null
}

/** Se monta con key=padronId para reiniciar página y estado al cambiar de padrón. */
export type CobroConsultado = Pick<Cobro, 'numero_cobro' | 'fecha_cobro' | 'hora_cobro' | 'importe_informado' | 'motivo_anulacion'>
export function CobrosInformados({ padronId, consultados, ocultarVacio = false }: { padronId: number; consultados?: CobroConsultado[]; ocultarVacio?: boolean }) {
  const [pagina, setPagina] = useState(1)
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ clave: string; datos?: Respuesta; error?: string }>()
  const clave = `${padronId}-${pagina}-${intento}`
  const datos = resultado?.clave === clave ? resultado.datos : undefined
  const error = resultado?.clave === clave ? resultado.error : undefined
  const cargando = resultado?.clave !== clave
  useEffect(() => {
    const abort = new AbortController()
    void api.get<Respuesta>(`/padrones/${padronId}/cobros?page=${pagina}`, { signal: abort.signal })
      .then(datos => { if (!abort.signal.aborted) setResultado({ clave, datos }) })
      .catch(e => { if (!abort.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudieron cargar los cobros informados.' }) })
    return () => abort.abort()
  }, [padronId, pagina, clave])
  const consulta = datos?.ultima_consulta_origen
  const observacion = datos?.ultima_observacion_padron
  if (ocultarVacio && !error && !consultados?.length && !datos?.total) return null
  return <section className="space-y-3 text-sm" aria-label="Cobros informados del padrón">
    <h3 className="flex items-center gap-2 font-heading text-lg font-semibold">
      <Receipt aria-hidden className="size-4 text-primary" />Cobros informados
      <Ayuda etiqueta="Sobre los cobros informados"><p>La fuente devuelve el último cobro de cada padrón por período consultado: la lista puede no tener todos los pagos. Un cobro puede abarcar varios padrones y no se descuenta del saldo.</p></Ayuda>
    </h3>
    {!!consultados?.length && <div className="border-l-2 border-primary pl-3"><h4 className="font-medium">Consulta por documento</h4>
      {consultados.map(c => <p key={`${c.numero_cobro}/${c.fecha_cobro}`} className="py-1">{fechaVisible(c.fecha_cobro)} · Cobro n.º {c.numero_cobro} · {formatearSinMoneda(c.importe_informado)}{c.motivo_anulacion && ` · ${c.motivo_anulacion}`}</p>)}
    </div>}
    {consultados && !!datos?.total && <h4 className="font-medium">Historial sincronizado</h4>}
    {cargando && <p role="status">Cargando cobros informados…</p>}
    {error && <div role="alert" className="text-destructive">{error} <Button variant="outline" size="sm" onClick={() => setIntento(i => i + 1)}><ArrowClockwise aria-hidden />Reintentar</Button></div>}
    {datos && (!ocultarVacio || datos.total > 0) && <>
      <p className="text-xs text-muted-foreground">Origen: {datos.fuente?.nombre ?? 'Sin origen institucional'}</p>
      {consulta && <div className="space-y-1 text-xs text-muted-foreground">
        <p>Última consulta de cobros del origen: {formatearFechaHora(consulta.fecha_inicio)}.</p>
        <p>Período: {fechaVisible(consulta.fecha_desde)} a {fechaVisible(consulta.fecha_hasta)} (final excluido).{consulta.provisional && ' Período provisional.'}</p>
        {consulta.estado === 'error' && <p>La última consulta del origen falló. Se conservan los cobros recibidos anteriormente.</p>}
        {consulta.estado === 'en_curso' && <p>La última consulta del origen todavía está en curso.</p>}
      </div>}
      {observacion && observacion.incidencias.length > 0 && <details className="border-l-2 border-border pl-3" open={observacion.resultado === 'rechazadas' ? true : undefined}>
        <summary className="cursor-pointer text-xs font-medium">Incidencias de la última observación de este padrón</summary>
        <p className="mt-2 text-xs text-muted-foreground">{formatearFechaHora(observacion.consultado_en)}{observacion.resultado === 'rechazadas' ? ' · Registro rechazado; no incorporado a la lista.' : ''}</p>
        <ul className="mt-1 list-disc space-y-1 pl-4 text-xs">{observacion.incidencias.map((s, i) => <li key={i}>{s}</li>)}</ul>
      </details>}
      {datos.total === 0 && <p className="rounded-sm bg-muted px-3 py-3 text-sm">{!datos.fuente ? 'Este padrón no tiene un origen institucional asociado.' : !consulta ? 'Todavía no se consultaron cobros de este origen.' : 'No hay cobros incorporados en los períodos consultados.'}</p>}
      {datos.data.length > 0 && datos.data.every(c => consultados?.some(v => v.numero_cobro === c.numero_cobro && v.fecha_cobro === c.fecha_cobro)) && <p className="text-muted-foreground">Los cobros de esta página ya figuran en la consulta por documento.</p>}
      <ul className="divide-y divide-border">{datos.data.map((cobro, indice) => consultados?.some(c => c.numero_cobro === cobro.numero_cobro && c.fecha_cobro === cobro.fecha_cobro) ? null : <li key={cobro.id} className="space-y-2 py-3 first:pt-0">
        {pagina === 1 && indice === 0 && <p className="text-xs font-medium text-muted-foreground">Último cobro informado disponible</p>}
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div><p className="font-medium">{fechaVisible(cobro.fecha_cobro)}{cobro.hora_cobro ? ` · ${cobro.hora_cobro}` : ''}</p><p className="break-all text-xs text-muted-foreground">Cobro n.º {cobro.numero_cobro}</p></div>
          <p className="font-heading text-lg font-semibold tabular-nums">{formatearSinMoneda(cobro.importe_informado)}</p>
        </div>
        <p className="text-xs text-muted-foreground">Consultado: {formatearFechaHora(cobro.ultima_consulta_en)} · {datos.fuente?.nombre}</p>
        <p className="text-xs text-muted-foreground">Motivo informado: {cobro.motivo_anulacion ?? 'No informado'}</p>
        {cobro.otros_padrones > 0 && <p className="text-xs text-muted-foreground">Misma referencia informada en otros {cobro.otros_padrones} padrones. El importe no está distribuido por padrón.</p>}
        {cobro.vinculacion_pendiente && <p className="text-xs text-muted-foreground">Identificado por origen y CM. La vinculación guardada se actualizará al reimportar.</p>}
        {cobro.incidencias.length > 0 && <details><summary className="cursor-pointer text-xs underline underline-offset-2">Incidencias de este cobro</summary><ul className="mt-1 list-disc pl-4 text-xs">{cobro.incidencias.map((s, i) => <li key={i}>{s}</li>)}</ul></details>}
      </li>)}</ul>
      {datos.last_page > 1 && <nav aria-label="Páginas de cobros informados" className="flex flex-wrap items-center gap-2">
        <Button size="sm" variant="outline" disabled={pagina <= 1} onClick={() => setPagina(p => p - 1)}><CaretLeft aria-hidden />Anterior</Button>
        <span className="text-xs">Página {datos.current_page} de {datos.last_page}</span>
        <Button size="sm" variant="outline" disabled={pagina >= datos.last_page} onClick={() => setPagina(p => p + 1)}>Siguiente<CaretRight aria-hidden /></Button>
      </nav>}
    </>}
  </section>
}

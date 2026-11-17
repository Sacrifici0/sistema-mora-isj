import { useRef, useState } from 'react'
import { ArrowClockwise, ArrowsClockwise, CalendarBlank, CircleNotch, PlugsConnected } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { DatePicker } from '@/components/ui/date-picker'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Input } from '@/components/ui/input'
import { api } from '@/shared/api/http'
import { formatearEntero, formatearFechaHora } from '@/shared/lib/formato'
import { fechaVisible } from '@/shared/lib/fecha'
import { Ayuda } from '@/shared/ui/Ayuda'
import { Paginacion } from '@/shared/ui/Paginacion'
import { EstadoImportacion } from './components/ResumenOrigen'
import { cobrosEnCurso, periodoIncorporado, type EjecucionCobros } from './cobros'
import { useCobros } from './useCobros'

export function CobrosPanel({ puedeSincronizar }: { puedeSincronizar: boolean }) {
  const datos = useCobros()
  const [origen, setOrigen] = useState('ambos')
  const [desde, setDesde] = useState<string>()
  const [hasta, setHasta] = useState<string>()
  const [dias, setDias] = useState('3')
  const [enviando, setEnviando] = useState(false)
  const [error, setError] = useState<string>()
  const bloqueo = useRef(false)
  const activa = datos.historial.find(cobrosEnCurso)
  const actual = activa ?? datos.historial[0]
  const inicio = desde ?? datos.sugerencia?.desde ?? ''
  const fin = hasta ?? datos.sugerencia?.hasta ?? ''
  const deshabilitado = enviando || Boolean(activa) || datos.cargando
  async function iniciar(modo: 'cartera' | 'manual' | 'actualizar' | 'reintentar', ejecucion?: number) {
    if (bloqueo.current) return
    bloqueo.current = true
    setEnviando(true)
    setError(undefined)
    try {
      const cuerpo = modo === 'manual' ? { modo, origen, desde: inicio, hasta: fin }
        : modo === 'cartera' ? { modo, origen, carga_prueba_id: datos.carga_prueba_id }
          : modo === 'actualizar' ? { modo, origen, dias_reconsulta: Number(dias) } : { modo, ejecucion_id: ejecucion }
      const r = await api.post<{ ejecucion: EjecucionCobros }>('/sincronizacion/cobros', cuerpo)
      datos.recibir(r.ejecucion)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudo iniciar la importación de cobros.')
      datos.actualizar()
    } finally { bloqueo.current = false; setEnviando(false) }
  }
  return <section className="space-y-4 rounded-sm border border-border bg-card p-5" aria-labelledby="titulo-cobros">
    <h2 id="titulo-cobros" className="font-semibold">Cobros informados</h2>
    {puedeSincronizar && <div className="space-y-3">
      <div className="grid gap-3 sm:grid-cols-3">
        <div className="space-y-1"><Label htmlFor="cobros-origen">Origen</Label><Select value={origen} onValueChange={setOrigen} disabled={deshabilitado}>
          <SelectTrigger id="cobros-origen" className="w-full"><SelectValue /></SelectTrigger><SelectContent>
            <SelectItem value="ambos">Ambos</SelectItem><SelectItem value="Geo Tributo">Geo Tributo</SelectItem><SelectItem value="SUCIVE">SUCIVE</SelectItem>
          </SelectContent></Select></div>
        <div className="space-y-1"><Label htmlFor="cobros-desde">Desde (incluido)</Label><DatePicker id="cobros-desde" etiqueta="Cobros desde" value={inicio} onChange={setDesde} disabled={deshabilitado} hasta={datos.sugerencia?.hasta} /></div>
        <div className="space-y-1"><div className="flex items-center gap-1"><Label htmlFor="cobros-hasta">Hasta (excluido)</Label>
          <Ayuda etiqueta="Sobre la fecha final">La fecha final no se incluye. Los períodos que incluyen hoy son provisionales y se vuelven a consultar.</Ayuda></div>
          <DatePicker id="cobros-hasta" etiqueta="Cobros hasta, fecha excluida" value={fin} onChange={setHasta} disabled={deshabilitado} despuesDe={inicio} hasta={datos.sugerencia?.hasta_maximo} /></div>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Button disabled={deshabilitado || !datos.carga_prueba_id} onClick={() => void iniciar('cartera')}>
          {enviando ? <CircleNotch className="animate-spin motion-reduce:animate-none" aria-hidden /> : <ArrowsClockwise aria-hidden />}{enviando ? 'Encolando…' : 'Consultar cobros de la carga de prueba'}
        </Button>
        <Ayuda etiqueta="Sobre la carga de prueba">{datos.carga_prueba_id ? `Carga de prueba #${datos.carga_prueba_id}: se consultan sus pendientes importados, hasta su límite por origen, desde el primer vencimiento hasta hoy incluido.` : 'Requiere una sincronización de pendientes con límite por origen que haya terminado.'} Se recupera el último cobro informado del período; no implica que toda la deuda esté saldada.</Ayuda>
        <Button variant="outline" disabled={deshabilitado || !inicio || fin <= inicio} onClick={() => void iniciar('manual')}><ArrowsClockwise aria-hidden />Importar todos los cobros del período</Button>
        <Button variant="outline" disabled={deshabilitado} onClick={() => { setDesde(datos.sugerencia?.desde); setHasta(datos.sugerencia?.hasta) }}><CalendarBlank aria-hidden />Últimos 7 días</Button>
        <Button variant="outline" disabled={deshabilitado} onClick={() => { setDesde(datos.sugerencia?.desde_30); setHasta(datos.sugerencia?.hasta) }}><CalendarBlank aria-hidden />Últimos 30 días</Button>
      </div>
      <div className="flex flex-wrap items-end gap-3 border-t border-border pt-3">
        <div className="space-y-1"><div className="flex items-center gap-1"><Label htmlFor="cobros-reconsulta">Días anteriores a reconsultar</Label>
          <Ayuda etiqueta="Sobre Actualizar cobros">Recupera los días pendientes, reconsulta el margen elegido e incluye hoy. Sin consultas previas, comienza 30 días atrás.</Ayuda></div><Input id="cobros-reconsulta" className="w-24" type="number" min={0} max={30} step={1} value={dias} onChange={e => setDias(e.target.value)} disabled={deshabilitado} /></div>
        <Button variant="outline" disabled={deshabilitado || !/^\d+$/.test(dias) || Number(dias) > 30} onClick={() => void iniciar('actualizar')}><ArrowsClockwise aria-hidden />Actualizar cobros</Button>
      </div>
    </div>}
    <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground"><span role="status" className="flex items-center gap-2"><PlugsConnected className="size-4" aria-hidden />{datos.conectado ? 'Conectado en tiempo real' : 'Sin conexión en tiempo real'}</span>
      {!datos.conectado && <Button variant="outline" size="sm" onClick={datos.reconectar}><PlugsConnected aria-hidden />Reconectar</Button>}
      <Button variant="ghost" size="sm" onClick={datos.actualizar}><ArrowsClockwise aria-hidden />Actualizar estado</Button></div>
    {(error || datos.error) && <p role="alert" className="text-sm text-destructive">{error ?? datos.error}</p>}
    {datos.cargando && <p role="status">Cargando cobros…</p>}
    <div className="grid gap-3 sm:grid-cols-2">{datos.cobertura.map(c => <div key={c.origen} className="border-l-2 border-border pl-3 text-sm">
      <h3 className="font-medium">{c.origen}</h3><p className="text-muted-foreground">{c.desde ? `Consultas desde ${fechaVisible(c.desde)}.` : 'Todavía no hay períodos consultados.'}</p>
      <p>{c.hasta_exclusivo ? `Cobertura continua hasta ${fechaVisible(c.hasta_exclusivo)} (excluido).` : 'Sin cobertura continua confirmada.'}</p>
      <p className="text-xs text-muted-foreground">{formatearEntero(c.dias_pendientes)} días completos pendientes de incorporar.</p>
    </div>)}</div>
    {actual && <div className="space-y-2 border-t border-border pt-3"><p role="status" className="text-sm">{actual.mensaje}</p>
      <label className="block text-xs text-muted-foreground" htmlFor="progreso-cobros">{actual.tareas.filter(t => !['pendiente', 'en_curso'].includes(t.estado)).length} de {actual.tareas.length} períodos procesados</label>
      <progress id="progreso-cobros" className="h-2 w-full accent-primary" max={actual.tareas.length} value={actual.tareas.filter(t => !['pendiente', 'en_curso'].includes(t.estado)).length} />
    </div>}
    {!datos.cargando && !actual && <p className="text-sm text-muted-foreground">Todavía no hay ejecuciones de cobros.</p>}
    {datos.historial.map(e => <details key={e.id} className="border-t border-border pt-3" open={cobrosEnCurso(e) ? true : undefined}>
      <summary className="cursor-pointer text-sm font-medium">Ejecución #{e.id} · {formatearFechaHora(e.fecha_inicio)} · <EstadoImportacion estado={e.estado} /></summary>
      <div className="mt-3 max-h-96 overflow-auto"><table className="w-full text-left text-sm"><caption className="sr-only">Períodos de la ejecución {e.id}</caption>
        <thead className="tabla-encabezado"><tr>{['Origen', 'Período / padrón', 'Estado', 'Recibidos', 'Creados', 'Actualizados', 'Rechazados', 'Detalle'].map(t => <th key={t} scope="col" className="whitespace-nowrap px-2 py-2">{t}</th>)}</tr></thead>
        <tbody>{e.tareas.map((t, i) => <tr key={`${t.origen}-${t.desde}-${i}`} className="border-t border-border">
          <td className="px-2 py-2">{t.origen}</td><td className="whitespace-nowrap px-2 py-2">{fechaVisible(t.desde)}{t.filtros && <><br />Hasta {fechaVisible(t.hasta)} (excluido)<br />CM {t.filtros.cm}{t.filtros.numero_padron && ` · Padrón ${t.filtros.numero_padron}`}</>}</td><td className="px-2 py-2"><EstadoImportacion estado={t.estado} />{t.provisional && <span className="block text-xs text-muted-foreground">Provisional</span>}</td>
          {[t.resumen?.recibidas, t.resumen?.creadas, t.resumen?.actualizadas, t.resumen?.rechazadas].map((n, j) => <td key={j} className="px-2 py-2 tabular-nums">{n == null ? 'n/d' : formatearEntero(n)}</td>)}
          <td className="px-2 py-2">{t.error ?? (periodoIncorporado(t) ? 'Período incorporado' : t.resumen?.con_incidencias ? `${t.resumen.con_incidencias} registros con incidencias` : '')}</td>
        </tr>)}</tbody></table></div>
      {!cobrosEnCurso(e) && <div className="mt-3 space-y-3">
        {puedeSincronizar && e.tareas.some(t => !periodoIncorporado(t)) && <Button size="sm" variant="outline" disabled={deshabilitado} onClick={() => void iniciar('reintentar', e.id)}><ArrowClockwise aria-hidden />Reintentar períodos pendientes de #{e.id}</Button>}
        <IncidenciasCobros id={e.id} />
      </div>}
    </details>)}
  </section>
}

type Incidencias = { data: { id: number; origen: string; cm: string | null; fecha_desde: string; incidencias: string[] }[]; current_page: number; last_page: number; total: number; from: number | null; to: number | null }
function IncidenciasCobros({ id }: { id: number }) {
  const [datos, setDatos] = useState<Incidencias>()
  const [error, setError] = useState<string>()
  const [cargando, setCargando] = useState(false)
  const bloqueo = useRef(false)
  async function cargar(pagina = 1) {
    if (bloqueo.current) return
    bloqueo.current = true; setCargando(true); setError(undefined)
    try { setDatos(await api.get<Incidencias>(`/sincronizacion/cobros/${id}/incidencias?page=${pagina}`)) }
    catch (e) { setError(e instanceof Error ? e.message : 'No se pudieron cargar las incidencias.') }
    finally { bloqueo.current = false; setCargando(false) }
  }
  return <details onToggle={e => { if (e.currentTarget.open && !datos) void cargar() }}>
    <summary className="cursor-pointer text-sm underline underline-offset-2">Ver incidencias de cobros #{id}</summary>
    {cargando && <p role="status">Cargando incidencias…</p>}
    {error && <p role="alert">{error} <Button variant="ghost" size="sm" onClick={() => void cargar()}><ArrowClockwise aria-hidden />Reintentar</Button></p>}
    {datos?.data.length === 0 && <p className="mt-2 text-sm text-muted-foreground">Sin incidencias.</p>}
    {datos && <><ul className="mt-2 max-h-64 space-y-3 overflow-auto text-sm">{datos.data.map(f => <li key={f.id}><p className="font-medium">{f.origen} · {fechaVisible(f.fecha_desde)} · CM {f.cm ?? 'no informado'}</p><ul className="list-disc pl-5">{f.incidencias.map((s, i) => <li key={i}>{s}</li>)}</ul></li>)}</ul>
      {datos.last_page > 1 && <Paginacion className="mt-2" meta={datos} sustantivo="registros con incidencias" cargando={cargando} onCambiar={pagina => void cargar(pagina)} />}</>}
  </details>
}

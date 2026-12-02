import { useRef, useState } from 'react'
import { ArrowClockwise, ArrowsClockwise, CircleNotch, ClockCounterClockwise, Eye, PlugsConnected, Stop, X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { DatePicker } from '@/components/ui/date-picker'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api } from '@/shared/api/http'
import { fechaParaApi } from '@/shared/lib/fecha'
import { formatearEntero, formatearFechaHora } from '@/shared/lib/formato'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { useVolver } from '@/shared/lib/useVolver'
import { Ayuda } from '@/shared/ui/Ayuda'
import { enCurso, parametrosEjecucion, type Ejecucion } from './ejecuciones'
import { useImportaciones } from './useImportaciones'
import { EstadoImportacion, ResumenOrigen } from './components/ResumenOrigen'
import { DetalleImportacion, HistorialImportaciones } from './components/HistorialImportaciones'

const ORIGENES = ['Geo Tributo', 'SUCIVE'] as const
const DEFECTOS_URL = { vista: '' }

export function ImportacionesPanel({ puedeSincronizar }: { puedeSincronizar: boolean }) {
  const { historial, conectado, cargando, error, recibir, actualizar, reconectar, limiteMaximo } = useImportaciones()
  const [{ vista }, setUrl] = useEstadoUrl(DEFECTOS_URL)
  const volver = useVolver(() => setUrl({ vista: '' }))
  const [origen, setOrigen] = useState('ambos')
  const [limite, setLimite] = useState('')
  const [fechaDesde, setFechaDesde] = useState('')
  const [hoy] = useState(() => fechaParaApi(new Date()))
  const [enviando, setEnviando] = useState(false)
  const [deteniendo, setDeteniendo] = useState(false)
  const [errorAccion, setErrorAccion] = useState<string>()
  const [seleccionada, setSeleccionada] = useState<Ejecucion | null>(null)
  const envio = useRef(false)
  const activa = historial.find(enCurso)
  const actual = activa ?? historial[0]
  const limiteValido = limite === '' || (/^\d+$/.test(limite) && Number(limite) >= 1 && Number(limite) <= (limiteMaximo ?? Infinity))
  const ocupado = cargando || enviando || deteniendo || Boolean(activa)

  async function ejecutar(detener = false) {
    if (envio.current || (detener && !activa)) return
    envio.current = true
    if (detener) setDeteniendo(true)
    else setEnviando(true)
    setErrorAccion(undefined)
    try {
      const cuerpo = {
        origenes: origen === 'ambos' ? ORIGENES : [origen],
        ...(limite && { limite_por_origen: Number(limite) }),
        ...(fechaDesde && { fecha_desde: fechaDesde }),
      }
      const respuesta = await api.post<{ ejecucion: Ejecucion }>(detener ? `/sincronizacion/importaciones/${activa!.id}/detener` : '/sincronizacion/importaciones',
        detener ? undefined : cuerpo)
      recibir([respuesta.ejecucion])
    } catch (e) {
      setErrorAccion(e instanceof Error ? e.message : detener ? 'No se pudo detener la importación.' : 'No se pudo iniciar la importación.')
      actualizar()
    } finally {
      envio.current = false
      setEnviando(false)
      setDeteniendo(false)
    }
  }

  const parametros = actual && parametrosEjecucion(actual)
  const origenesVacios = Object.fromEntries((origen === 'ambos' ? ORIGENES : [origen]).map(nombre => [nombre, { estado: 'pendiente' }]))

  return <>
    {vista === 'historial' ? <HistorialImportaciones historial={historial} onVolver={volver} onSeleccionar={setSeleccionada} />
      : <section className="space-y-5" aria-labelledby="titulo-importaciones">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 id="titulo-importaciones" className="text-xl font-semibold">Pendientes de pago</h2>
          <Button variant="outline" onClick={() => setUrl({ vista: 'historial' }, { push: true })}><ClockCounterClockwise aria-hidden />Historial</Button>
        </div>
        <div className="overflow-hidden rounded-md border border-marca/25 bg-card">
          <header className="space-y-4 border-b border-marca/20 bg-marca/10 p-5 sm:p-6">
            <div className="flex items-center gap-2 text-marca-texto"><ArrowClockwise className="size-5" aria-hidden /><h3 className="font-semibold">{activa ? 'Actualizando la cartera' : 'Sincronización de pendientes'}</h3></div>
            {puedeSincronizar && <div className="flex flex-wrap items-end gap-3">
              <div className="space-y-1"><Label htmlFor="pendientes-origen">Origen</Label>
                <Select value={origen} onValueChange={setOrigen} disabled={ocupado}>
                  <SelectTrigger id="pendientes-origen" className="w-44"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="ambos">Ambos</SelectItem>
                    {ORIGENES.map(nombre => <SelectItem key={nombre} value={nombre}>{nombre}</SelectItem>)}
                  </SelectContent>
                </Select></div>
              <div className="space-y-1"><Label htmlFor="pendientes-limite">Límite por origen</Label>
                <Input id="pendientes-limite" className="w-36" type="number" inputMode="numeric" min={1} max={limiteMaximo} step={1} placeholder="Sin límite"
                  value={limite} onChange={e => setLimite(e.target.value)} disabled={ocupado} aria-invalid={!limiteValido} /></div>
              <div className="space-y-1">
                <div className="flex items-center gap-1"><Label htmlFor="pendientes-fecha">Primer vencimiento desde</Label>
                  <Ayuda etiqueta="Sobre el filtro por fecha">La API no filtra por fecha: se recorre todo el origen y se importan solo las deudas con primer vencimiento desde esa fecha.</Ayuda></div>
                <div className="flex gap-1">
                  <div className="w-44"><DatePicker id="pendientes-fecha" etiqueta="Primer vencimiento desde" value={fechaDesde} onChange={setFechaDesde} disabled={ocupado} hasta={hoy} /></div>
                  {fechaDesde && <Tooltip>
                    <TooltipTrigger asChild><Button variant="ghost" size="icon" aria-label="Quitar fecha" disabled={ocupado} onClick={() => setFechaDesde('')}><X aria-hidden /></Button></TooltipTrigger>
                    <TooltipContent>Quitar fecha</TooltipContent>
                  </Tooltip>}
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button disabled={ocupado || !limiteValido} onClick={() => void ejecutar()}>
                  {enviando || activa ? <CircleNotch className="animate-spin motion-reduce:animate-none" aria-hidden /> : <ArrowsClockwise aria-hidden />}
                  {enviando ? 'Encolando…' : activa ? 'Sincronización en curso' : 'Sincronizar'}
                </Button>
                {activa && <Button variant="outline" disabled={deteniendo || activa.estado === 'deteniendo'} onClick={() => void ejecutar(true)}>
                  <Stop aria-hidden />{deteniendo || activa.estado === 'deteniendo' ? 'Deteniendo…' : 'Detener'}
                </Button>}
              </div>
            </div>}
            {!limiteValido && <p role="alert" className="text-sm text-destructive">El límite debe ser un entero entre 1 y {formatearEntero(limiteMaximo ?? 1)}.</p>}
          </header>
          {cargando ? <p role="status" className="p-6 text-sm">Cargando importaciones…</p> : <>
            {actual && <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-4 sm:px-6">
              <div className="space-y-1"><p role="status" className="text-sm font-medium">{actual.mensaje}</p>
                <p className="text-xs text-muted-foreground">{activa ? 'Ejecución' : 'Última ejecución'} #{actual.id} · {formatearFechaHora(actual.fecha_inicio)}{parametros && ` · ${parametros}`}</p>
                <p className="text-xs text-muted-foreground">{actual.responsable}{actual.periodo && ` · Período ${actual.periodo}`}{actual.reintento_de_id && ` · Reintento de #${actual.reintento_de_id}`}</p></div>
              <div className="flex items-center gap-2">
                <EstadoImportacion estado={actual.estado} />
                {!activa && <Button variant="outline" size="sm" onClick={() => setSeleccionada(actual)}><Eye aria-hidden />Ver detalle</Button>}
              </div>
            </div>}
            <div className="grid divide-y divide-border lg:grid-cols-2 lg:divide-x lg:divide-y-0">
              {Object.entries(actual?.origenes ?? origenesVacios).map(([nombre, datos]) =>
                <ResumenOrigen key={nombre} nombre={nombre} origen={datos} detenida={actual ? !enCurso(actual) || actual.estado === 'deteniendo' : false} />)}
            </div>
            {!actual && <p className="border-t border-border px-6 py-4 text-sm text-muted-foreground">Todavía no se importaron pendientes.</p>}
          </>}
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-muted-foreground">
          <span role="status" className="flex items-center gap-2"><PlugsConnected className="size-4" aria-hidden />{conectado ? 'Conectado en tiempo real' : 'Sin conexión en tiempo real'}</span>
          <div className="flex gap-2">
            {!conectado && <Button size="sm" variant="outline" onClick={reconectar}><PlugsConnected aria-hidden />Reconectar</Button>}
            <Button size="sm" variant="ghost" onClick={actualizar}><ArrowsClockwise aria-hidden />Actualizar estado</Button>
          </div>
        </div>
        {(error || errorAccion) && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{errorAccion ?? error}</p>}
      </section>}
    <DetalleImportacion ejecucion={seleccionada ? historial.find(f => f.id === seleccionada.id) ?? seleccionada : null} onCerrar={() => setSeleccionada(null)}
      puedeReintentar={puedeSincronizar && !activa && !historial.some(f => f.reintento_de_id === seleccionada?.id)}
      onReintentada={fila => { recibir([fila]); setSeleccionada(fila) }} />
  </>
}

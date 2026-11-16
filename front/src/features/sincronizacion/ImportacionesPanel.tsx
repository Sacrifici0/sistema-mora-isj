import { useRef, useState } from 'react'
import { ArrowClockwise, ClockCounterClockwise, CircleNotch, PlugsConnected } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api } from '@/shared/api/http'
import { formatearFechaHora } from '@/shared/lib/formato'
import { enCurso, type Ejecucion } from './ejecuciones'
import { useImportaciones } from './useImportaciones'
import { EstadoImportacion, ResumenOrigen } from './components/ResumenOrigen'
import { DetalleImportacion, HistorialImportaciones } from './components/HistorialImportaciones'

export function ImportacionesPanel({ puedeSincronizar }: { puedeSincronizar: boolean }) {
  const { historial, conectado, cargando, error, recibir, actualizar, reconectar, permiteCargaLimitada } = useImportaciones()
  const [enviando, setEnviando] = useState(false)
  const [origen, setOrigen] = useState('ambos')
  const [deteniendo, setDeteniendo] = useState(false)
  const [errorAccion, setErrorAccion] = useState<string>()
  const [verHistorial, setVerHistorial] = useState(false)
  const [seleccionada, setSeleccionada] = useState<Ejecucion | null>(null)
  const envio = useRef(false)
  const activa = historial.find(enCurso)
  const actual = activa ?? historial[0]

  async function ejecutar(detener = false, limitada = false) {
    if (envio.current || (detener && !activa)) return
    envio.current = true
    if (detener) setDeteniendo(true)
    else setEnviando(true)
    setErrorAccion(undefined)
    try {
      const respuesta = await api.post<{ ejecucion: Ejecucion }>(detener ? `/sincronizacion/importaciones/${activa!.id}/detener` : '/sincronizacion/importaciones',
        detener ? undefined : { origen, ...(limitada ? { limite_por_origen: 10 } : {}) })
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

  return <>
    {verHistorial ? <HistorialImportaciones historial={historial} onVolver={() => setVerHistorial(false)} onSeleccionar={setSeleccionada} />
      : <section className="space-y-5" aria-labelledby="titulo-importaciones">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div><h2 id="titulo-importaciones" className="text-xl font-semibold">Pendientes de pago</h2>
            <p className="mt-1 text-sm text-muted-foreground">Actualizá la cartera con los datos de GeoPagos y SUCIVE.</p></div>
          <Button variant="outline" onClick={() => setVerHistorial(true)}><ClockCounterClockwise aria-hidden />Ver historial</Button>
        </div>
        <div className="overflow-hidden rounded-md border border-marca/25 bg-card">
          <header className="flex flex-wrap items-start justify-between gap-5 border-b border-marca/20 bg-marca/10 p-5 sm:p-6">
            <div className="max-w-xl space-y-2">
              <div className="flex items-center gap-2 text-marca-texto"><ArrowClockwise className="size-5" aria-hidden /><h3 className="font-semibold">{activa ? 'Actualizando la cartera' : 'Sincronización de pendientes'}</h3></div>
              <p className="text-sm text-muted-foreground">{activa ? 'Podés seguir trabajando. Los avances se actualizan automáticamente.' : 'Elegí qué origen sincronizar. Si seleccionás ambos, se procesa primero GeoPagos y luego SUCIVE.'}</p>
            </div>
            {puedeSincronizar && <div className="flex flex-wrap items-end gap-2">
              <div className="space-y-1">
                <Label htmlFor="pendientes-origen">Origen</Label>
                <Select value={origen} onValueChange={setOrigen} disabled={cargando || enviando || deteniendo || Boolean(activa)}>
                  <SelectTrigger id="pendientes-origen" className="w-44"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="ambos">Ambos</SelectItem>
                    <SelectItem value="GeoPagos">Solo GeoPagos</SelectItem>
                    <SelectItem value="SUCIVE">Solo SUCIVE</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              <Button disabled={cargando || enviando || deteniendo || Boolean(activa)} onClick={() => void ejecutar()}>
                {(enviando || activa) && <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />}
                {enviando ? 'Encolando…' : activa ? 'Sincronización en curso' : 'Sincronizar pendientes'}
              </Button>
              {permiteCargaLimitada && <Button variant="outline" disabled={cargando || enviando || deteniendo || Boolean(activa)} onClick={() => void ejecutar(false, true)}>
                {origen === 'ambos' ? 'Traer 10 c/u' : 'Traer 10'}
              </Button>}
              {activa && <Button variant="outline" disabled={deteniendo || activa.estado === 'deteniendo'} onClick={() => void ejecutar(true)}>
                {deteniendo || activa.estado === 'deteniendo' ? 'Deteniendo…' : 'Detener'}
              </Button>}
            </div>}
          </header>
          {cargando ? <p role="status" className="p-6 text-sm">Cargando importaciones…</p> : <>
            {actual && <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border px-5 py-4 sm:px-6">
              <div className="space-y-1"><p role="status" className="text-sm font-medium">{actual.mensaje}</p>
                <p className="text-xs text-muted-foreground">{activa ? 'Ejecución' : 'Última ejecución'} #{actual.id} · {formatearFechaHora(actual.fecha_inicio)}</p>
                <p className="text-xs text-muted-foreground">{actual.responsable}{actual.periodo && ` · Período ${actual.periodo}`}{actual.reintento_de_id && ` · Reintento de #${actual.reintento_de_id}`}</p></div>
              {actual.limite_por_origen !== null && <p className="text-xs text-muted-foreground">Carga limitada: hasta {actual.limite_por_origen} pendientes por origen.</p>}
              <EstadoImportacion estado={actual.estado} />
            </div>}
            <div className="grid divide-y divide-border lg:grid-cols-2 lg:divide-x lg:divide-y-0">
              {Object.entries(actual?.origenes ?? { GeoPagos: { estado: 'pendiente' }, SUCIVE: { estado: 'pendiente' } }).map(([nombre, origen]) =>
                <ResumenOrigen key={nombre} nombre={nombre} origen={origen} detenida={actual ? !enCurso(actual) || actual.estado === 'deteniendo' : false} />)}
            </div>
            {!actual && <p className="border-t border-border px-6 py-4 text-sm text-muted-foreground">Todavía no se importaron pendientes. Iniciá una sincronización para actualizar la cartera.</p>}
            {actual && !activa && <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-secondary/30 px-5 py-3 sm:px-6">
              <p className="text-xs text-muted-foreground">Consultá el resumen completo y los registros que requieren revisión.</p>
              <Button variant="outline" size="sm" onClick={() => setSeleccionada(actual)}>Ver detalle de la ejecución</Button>
            </div>}
          </>}
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-muted-foreground">
          <span role="status" className="flex items-center gap-2"><PlugsConnected className="size-4" aria-hidden />{conectado ? 'Conectado en tiempo real' : 'Actualización periódica de respaldo. La importación continúa en el servidor.'}</span>
          <div className="flex gap-2">{!conectado && <Button size="sm" variant="outline" onClick={reconectar}>Reconectar</Button>}<Button size="sm" variant="ghost" onClick={actualizar}>Actualizar estado</Button></div>
        </div>
        {(error || errorAccion) && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{errorAccion ?? error}</p>}
      </section>}
    <DetalleImportacion ejecucion={seleccionada ? historial.find(f => f.id === seleccionada.id) ?? seleccionada : null} onCerrar={() => setSeleccionada(null)}
      puedeReintentar={puedeSincronizar && !activa && !historial.some(f => f.reintento_de_id === seleccionada?.id)}
      onReintentada={fila => { recibir([fila]); setSeleccionada(fila) }} />
  </>
}

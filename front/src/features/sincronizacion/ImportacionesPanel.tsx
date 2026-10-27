import { useRef, useState } from 'react'
import { CircleNotch } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { api } from '@/shared/api/http'
import { formatearFecha, formatearEntero } from '@/shared/lib/formato'
import { enCurso, estadosImportacion, type Ejecucion } from './ejecuciones'
import { useImportaciones } from './useImportaciones'

export function ImportacionesPanel({ puedeSincronizar }: { puedeSincronizar: boolean }) {
  const { historial, conectado, cargando, error, recibir, actualizar, reconectar } = useImportaciones()
  const [enviando, setEnviando] = useState(false)
  const [deteniendo, setDeteniendo] = useState(false)
  const [errorInicio, setErrorInicio] = useState<string>()
  const envio = useRef(false)
  const activa = historial.find(enCurso)
  const actual = activa ?? historial[0]

  async function detener() {
    if (envio.current || !activa) return
    envio.current = true
    setDeteniendo(true)
    setErrorInicio(undefined)
    try {
      const respuesta = await api.post<{ ejecucion: Ejecucion }>(`/sincronizacion/importaciones/${activa.id}/detener`)
      recibir([respuesta.ejecucion])
    } catch (e) {
      setErrorInicio(e instanceof Error ? e.message : 'No se pudo detener la importación.')
      actualizar()
    } finally {
      envio.current = false
      setDeteniendo(false)
    }
  }

  async function iniciar() {
    if (envio.current) return
    envio.current = true
    setEnviando(true)
    setErrorInicio(undefined)
    try {
      const respuesta = await api.post<{ ejecucion: Ejecucion }>('/sincronizacion/importaciones')
      recibir([respuesta.ejecucion])
    } catch (e) {
      setErrorInicio(e instanceof Error ? e.message : 'No se pudo iniciar la importación.')
      actualizar()
    } finally {
      envio.current = false
      setEnviando(false)
    }
  }

  return (
    <section className="space-y-4 rounded-sm border border-border bg-card p-5" aria-labelledby="titulo-importaciones">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h2 id="titulo-importaciones" className="font-semibold">Importación de pendientes</h2>
          <p className="mt-1 text-sm text-muted-foreground">Importá todos los pendientes disponibles de GeoPagos y SUCIVE.</p>
          <p className="mt-1 text-xs text-muted-foreground">El proceso continúa en segundo plano. Podés seguir trabajando en otras secciones.</p>
        </div>
        {puedeSincronizar && <div className="flex flex-wrap gap-2"><Button disabled={cargando || enviando || deteniendo || Boolean(activa)} onClick={() => void iniciar()}>
          {(enviando || activa) && <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />}
          {enviando ? 'Encolando…' : activa ? 'Sincronización en curso' : 'Sincronizar pendientes'}
        </Button>
          {activa && <Button variant="outline" disabled={deteniendo || activa.estado === 'deteniendo'} onClick={() => void detener()}>
            {deteniendo || activa.estado === 'deteniendo' ? 'Deteniendo…' : 'Detener'}
          </Button>}
        </div>}
      </div>
      <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
        <span role="status">{conectado ? 'Actualizaciones en tiempo real conectadas.' : 'Sin conexión en tiempo real. El proceso continúa en el servidor.'}</span>
        {!conectado && <Button size="sm" variant="outline" onClick={reconectar}>Reconectar</Button>}
        <Button size="sm" variant="ghost" onClick={actualizar}>Actualizar estado</Button>
      </div>
      {(error || errorInicio) && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{errorInicio ?? error}</p>}
      {cargando && <p role="status" className="text-sm">Cargando importaciones…</p>}
      {actual && <div className="space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
          <p role="status">{actual.mensaje}</p>
          <span className="text-xs text-muted-foreground">Ejecución #{actual.id} · {formatearFecha(actual.fecha_inicio)}</span>
        </div>
        <div className="grid gap-3 md:grid-cols-2">
          {Object.entries(actual.origenes).map(([nombre, origen]) => <section key={nombre} aria-label={nombre} className="rounded-sm border border-border p-4">
            <div className="flex items-center justify-between gap-3"><h3 className="text-sm font-semibold">{nombre}</h3><span className="text-xs">{estadosImportacion[origen.estado] ?? 'Estado no disponible'}</span></div>
            {origen.resumen ? <dl className="mt-3 grid grid-cols-2 gap-2 text-sm">
              {([
                ['Recibidos', origen.resumen.recibidas], ['Procesados', origen.resumen.procesadas],
                ['Creados', origen.resumen.creadas], ['Actualizados', origen.resumen.actualizadas],
                ['Sin cambios', origen.resumen.sin_cambios], ['Con incidencias', origen.resumen.con_incidencias],
              ] as const).map(([etiqueta, cantidad]) => <div key={etiqueta}><dt className="text-xs text-muted-foreground">{etiqueta}</dt><dd className="tabular-nums">{formatearEntero(cantidad)}</dd></div>)}
            </dl> : <p className="mt-3 text-sm text-muted-foreground">{origen.estado === 'procesando' ? `${origen.recibidas ?? 0} registros recibidos. Confirmando los cambios…` : 'Los contadores se confirman al terminar este origen.'}</p>}
            {origen.error && <p className="mt-3 text-sm text-destructive">{origen.error}</p>}
          </section>)}
        </div>
        <p className="text-xs text-muted-foreground">Los contadores representan registros de deuda. Una incidencia puede permitir guardar el padrón sin vincularlo a una persona.</p>
      </div>}
      {!cargando && !actual && <p className="py-4 text-sm text-muted-foreground">Todavía no se ejecutaron importaciones de pendientes.</p>}
      {historial.length > 0 && <div className="overflow-x-auto border-t border-border">
        <table className="w-full text-left text-sm">
          <caption className="py-3 text-left font-medium">Historial de importaciones</caption>
          <thead><tr>{['Ejecución', 'Inicio', 'Fin', 'Estado', 'Resultado'].map((texto) => <th key={texto} className="px-3 py-2 font-medium">{texto}</th>)}</tr></thead>
          <tbody>{historial.map((fila) => <tr key={fila.id} className="border-t border-border">
            <td className="px-3 py-2">#{fila.id}</td><td className="whitespace-nowrap px-3 py-2">{formatearFecha(fila.fecha_inicio)}</td><td className="whitespace-nowrap px-3 py-2">{formatearFecha(fila.fecha_fin)}</td>
            <td className="px-3 py-2">{estadosImportacion[fila.estado]}</td><td className="px-3 py-2">{fila.mensaje}{!enCurso(fila) && <IncidenciasEjecucion id={fila.id} />}</td>
          </tr>)}</tbody>
        </table>
      </div>}
    </section>
  )
}

type Incidencia = { id: number; cm: string | null; origen: string; resultado: string; incidencias: string[] }

function IncidenciasEjecucion({ id }: { id: number }) {
  const [filas, setFilas] = useState<Incidencia[]>()
  const [error, setError] = useState<string>()
  const [cargando, setCargando] = useState(false)
  const solicitud = useRef(false)
  async function cargar() {
    if (solicitud.current || filas) return
    solicitud.current = true
    setCargando(true)
    setError(undefined)
    try {
      const respuesta = await api.get<{ data: Incidencia[] }>(`/sincronizacion/importaciones/${id}/incidencias`)
      setFilas(respuesta.data)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'No se pudieron cargar las incidencias.')
    } finally {
      solicitud.current = false
      setCargando(false)
    }
  }
  return <details className="mt-2" onToggle={e => { if (e.currentTarget.open) void cargar() }}>
    <summary className="cursor-pointer text-sm underline underline-offset-2">Ver incidencias de la ejecución #{id}</summary>
    {cargando && <p role="status">Cargando incidencias…</p>}
    {error && <div role="alert">{error} <Button size="sm" variant="ghost" onClick={() => void cargar()}>Reintentar</Button></div>}
    {filas?.length === 0 && <p className="mt-2 text-muted-foreground">Sin incidencias.</p>}
    {filas && filas.length > 0 && <ul className="mt-2 max-h-72 space-y-3 overflow-y-auto">
      {filas.map(fila => <li key={fila.id}>
        <p className="font-medium">{fila.origen} · CM {fila.cm ?? 'no informado'} · {fila.resultado === 'pendiente' ? 'Pendiente de guardar' : 'Guardado'}</p>
        <ul className="list-disc pl-5">{fila.incidencias.map((texto, i) => <li key={i}>{texto}</li>)}</ul>
      </li>)}
    </ul>}
  </details>
}

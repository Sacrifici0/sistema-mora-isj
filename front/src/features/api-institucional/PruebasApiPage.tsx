import { useEffect, useRef, useState, type FormEvent } from 'react'
import { CircleNotch } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { DatePicker } from '@/components/ui/date-picker'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api, ApiError } from '@/shared/api/http'
import { formatearEntero, SIN_DATO } from '@/shared/lib/formato'
import { cn } from '@/shared/lib/utils'
import { fechaVisible } from '@/shared/lib/fecha'
import { ExploradorInstitucional } from './ExploradorInstitucional'

type Endpoint = {
  endpoint: string
  nombre: string
  origen: string
  requiere_fechas: boolean
}

type Resultado = {
  estado: 'ok' | 'error'
  message: string
  endpoint: string
  status_http: number | null
  cantidad_registros: number | null
  duracion_ms: number
  fecha: string
  parametros: { fecha_desde?: string; fecha_hasta?: string }
}

function fechaLocal(dias: number) {
  const fecha = new Date()
  fecha.setDate(fecha.getDate() + dias)
  return `${fecha.getFullYear()}-${String(fecha.getMonth() + 1).padStart(2, '0')}-${String(fecha.getDate()).padStart(2, '0')}`
}

export function PruebasApiPage() {
  const [endpoints, setEndpoints] = useState<Endpoint[]>([])
  const [seleccion, setSeleccion] = useState('')
  const [desde, setDesde] = useState(() => fechaLocal(-1))
  const [hasta, setHasta] = useState(() => fechaLocal(0))
  const [cargando, setCargando] = useState(true)
  const [probando, setProbando] = useState(false)
  const [error, setError] = useState<string>()
  const [resultado, setResultado] = useState<Resultado>()
  const [intentoCarga, setIntentoCarga] = useState(0)
  const enCurso = useRef(false)
  const seleccionado = endpoints.find((item) => item.endpoint === seleccion)
  const fechasInvalidas = seleccionado?.requiere_fechas && (!desde || !hasta || hasta <= desde)

  useEffect(() => {
    const controlador = new AbortController()
    api.get<{ endpoints: Endpoint[] }>('/pruebas-api/endpoints', { signal: controlador.signal })
      .then(({ endpoints: catalogo }) => {
        if (controlador.signal.aborted) return
        setEndpoints(catalogo)
        // La ventana de un día es la consulta inicial más acotada (INT-03).
        setSeleccion('facturas/canceladas')
        setError(undefined)
      })
      .catch(() => {
        if (!controlador.signal.aborted) setError('No se pudo cargar el catálogo de endpoints.')
      })
      .finally(() => {
        if (!controlador.signal.aborted) setCargando(false)
      })
    return () => controlador.abort()
  }, [intentoCarga])

  async function probar(evento: FormEvent) {
    evento.preventDefault()
    if (enCurso.current || !seleccionado || fechasInvalidas) return
    enCurso.current = true
    setProbando(true)
    setError(undefined)
    setResultado(undefined)
    try {
      const respuesta = await api.post<Resultado>('/pruebas-api/probar', {
        endpoint: seleccion,
        ...(seleccionado.requiere_fechas ? { fecha_desde: desde, fecha_hasta: hasta } : {}),
      })
      setResultado(respuesta)
      if (respuesta.estado === 'ok') toast.success(respuesta.message)
      else toast.error(respuesta.message, { duration: 10000 })
    } catch (e: unknown) {
      const mensaje = e instanceof ApiError
        ? e.status === 429
          ? 'Alcanzaste el límite de seis pruebas por minuto. Esperá un momento antes de reintentar.'
          : Object.values(e.errors)[0]?.[0] ?? e.message
        : 'No se pudo completar la prueba. Revisá la conexión con el backend.'
      setError(mensaje)
      toast.error(mensaje, { duration: 10000 })
    } finally {
      enCurso.current = false
      setProbando(false)
    }
  }

  return (
    <section className="mx-auto max-w-7xl space-y-5">
      <div>
        <h2 className="text-lg font-semibold">Pruebas de la API institucional</h2>
        <p className="mt-2 text-sm text-muted-foreground">
          Consultas reales de solo lectura a GeoPagos y SUCIVE. Las credenciales se utilizan
          únicamente en Laravel. Podés explorar contribuyentes, deudas pendientes y cobros de ambos orígenes o diagnosticar los seis endpoints.
        </p>
      </div>

      <ExploradorInstitucional />

      {cargando && <p role="status" className="flex items-center gap-2 text-sm"><CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />Cargando endpoints…</p>}
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      {!cargando && endpoints.length === 0 && (
        <Button variant="outline" onClick={() => { setCargando(true); setIntentoCarga((valor) => valor + 1) }}>Reintentar carga</Button>
      )}

      {endpoints.length > 0 && (
        <form onSubmit={(evento) => void probar(evento)} className="rounded-sm border border-border bg-card p-5">
          <fieldset disabled={probando} className="space-y-4">
            <div className="space-y-2">
              <Label htmlFor="endpoint-institucional">Endpoint</Label>
              <Select value={seleccion} onValueChange={setSeleccion} disabled={probando}>
                <SelectTrigger id="endpoint-institucional" className="h-9 w-full">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  {endpoints.map((item) => (
                    <SelectItem key={item.endpoint} value={item.endpoint}>{item.origen}: {item.nombre}</SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <p className="break-all font-mono text-xs text-muted-foreground">GET /api/v1/utec/{seleccion}</p>
            </div>

            {seleccionado?.requiere_fechas ? (
              <div className="space-y-2">
                <div className="grid gap-4 sm:grid-cols-2">
                  <div className="space-y-2">
                    <Label htmlFor="prueba-desde">Fecha inicial (incluida)</Label>
                    <DatePicker id="prueba-desde" etiqueta="Fecha inicial (incluida)" value={desde} onChange={setDesde} disabled={probando} aria-describedby="ayuda-fechas" />
                  </div>
                  <div className="space-y-2">
                    <Label htmlFor="prueba-hasta">Fecha final (excluida)</Label>
                    <DatePicker id="prueba-hasta" etiqueta="Fecha final (excluida)" value={hasta} onChange={setHasta} disabled={probando} despuesDe={desde} aria-describedby="ayuda-fechas" aria-invalid={Boolean(fechasInvalidas)} />
                  </div>
                </div>
                <p id="ayuda-fechas" className={cn('text-xs', fechasInvalidas ? 'text-destructive' : 'text-muted-foreground')}>
                  La fecha final debe ser posterior a la inicial. Empezá con un intervalo de un día.
                </p>
              </div>
            ) : (
              <p className="rounded-sm bg-muted px-3 py-2.5 text-sm">
                El diagnóstico solicita una sola fila y muestra el total informado por el servicio. Para explorar contribuyentes, usá el listado superior.
              </p>
            )}

            <Button type="submit" disabled={!seleccionado || Boolean(fechasInvalidas) || probando} aria-busy={probando}>
              {probando && <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />}
              {probando ? 'Consultando…' : 'Probar endpoint'}
            </Button>
          </fieldset>
          <p className="mt-3 text-xs text-muted-foreground">
            Una consulta por vez. Máximo seis pruebas por minuto. No se guarda este diagnóstico en el historial de sincronizaciones.
          </p>
        </form>
      )}

      {resultado && (
        <div role="status" className={cn('space-y-4 rounded-sm border bg-card p-5', resultado.estado === 'ok' ? 'border-border' : 'border-destructive/40')}>
          <h3 className="text-sm font-semibold">{resultado.message}</h3>
          <p className="break-all font-mono text-xs text-muted-foreground">GET /api/v1/utec/{resultado.endpoint}</p>
          <dl className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
            <Dato etiqueta="Resultado" valor={resultado.estado === 'ok' ? 'Correcto' : 'Error'} />
            <Dato etiqueta="HTTP institucional" valor={resultado.status_http === null ? 'Sin respuesta HTTP' : String(resultado.status_http)} />
            <Dato etiqueta="Total informado por la API" valor={resultado.cantidad_registros === null ? SIN_DATO : formatearEntero(resultado.cantidad_registros)} />
            <Dato etiqueta="Duración total" valor={`${(resultado.duracion_ms / 1000).toLocaleString('es-UY', { maximumFractionDigits: 2 })} s`} />
          </dl>
          <p className="text-xs text-muted-foreground">
            {new Date(resultado.fecha).toLocaleString('es-UY')}
            {resultado.parametros.fecha_desde && ` · Desde ${fechaVisible(resultado.parametros.fecha_desde)} hasta ${fechaVisible(resultado.parametros.fecha_hasta ?? '')} (excluida)`}
          </p>
        </div>
      )}
    </section>
  )
}

function Dato({ etiqueta, valor }: { etiqueta: string; valor: string }) {
  return <div><dt className="text-xs text-muted-foreground">{etiqueta}</dt><dd className="mt-1 font-medium tabular-nums">{valor}</dd></div>
}

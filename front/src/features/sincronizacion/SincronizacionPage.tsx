import { useCallback, useEffect, useRef, useState } from 'react'
import { CircleNotch } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { api } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearEntero, formatearFecha } from '@/shared/lib/formato'
import { etiquetaEstadoSincronizacion } from '@/shared/lib/etiquetas'
import { ImportacionesPanel } from './ImportacionesPanel'
import { CobrosPanel } from './CobrosPanel'

type Sincronizacion = {
  id: number
  origen: string | null
  endpoint: string | null
  estado: string
  fecha_inicio: string
  fecha_fin: string | null
  cantidad_registros: number
  cantidad_errores: number
  detalle_error: string | null
}

type Estado = {
  ultima_exitosa: Sincronizacion | null
  historial: Sincronizacion[]
}

const COLUMNAS = ['Inicio', 'Fin', 'Origen', 'Endpoint', 'Estado', 'Registros', 'Errores', 'Detalle']

/** Una sincronización correcta no necesita llamar la atención; un error sí. */
const colorEstado: Record<string, string> = {
  ok: 'border-border-strong text-foreground',
  error: 'border-destructive/40 text-destructive',
}

const mensajeDeError = (e: unknown) =>
  e instanceof Error ? e.message : 'No se pudo completar la operación.'

export function SincronizacionPage() {
  const { puede } = useAuth()
  const [estado, setEstado] = useState<Estado | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [probando, setProbando] = useState(false)
  const solicitud = useRef<AbortController | null>(null)
  const pruebaEnCurso = useRef(false)

  const cargar = useCallback(async () => {
    solicitud.current?.abort()
    const controlador = new AbortController()
    solicitud.current = controlador
    try {
      const datos = await api.get<Estado>('/sincronizacion/estado', { signal: controlador.signal })
      if (controlador.signal.aborted) return
      setEstado(datos)
      setError(undefined)
    } catch (e: unknown) {
      if (controlador.signal.aborted) return
      setError(mensajeDeError(e))
    } finally {
      if (!controlador.signal.aborted) setCargando(false)
    }
  }, [])

  useEffect(() => {
    void cargar()
    return () => solicitud.current?.abort()
  }, [cargar])

  const probar = async () => {
    if (pruebaEnCurso.current) return
    pruebaEnCurso.current = true
    setProbando(true)
    try {
      const { message } = await api.post<{ message: string }>('/sincronizacion/probar')
      toast.success(message)
    } catch (e: unknown) {
      toast.error(mensajeDeError(e), { duration: 10000 })
    } finally {
      // El intento queda registrado salga bien o mal, asi que se recarga igual.
      if (!solicitud.current?.signal.aborted) {
        await cargar()
        if (!solicitud.current?.signal.aborted) setProbando(false)
      }
      pruebaEnCurso.current = false
    }
  }

  const ultima = estado?.ultima_exitosa

  return (
    <div className="space-y-4">
      <ImportacionesPanel puedeSincronizar={puede('sincronizar')} />
      <CobrosPanel puedeSincronizar={puede('sincronizar')} />
      <h2 className="pt-4 font-semibold">Pruebas de conexión</h2>
      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}

      <div className="flex flex-wrap items-center gap-6">
        <Dato etiqueta="Última conexión exitosa" valor={formatearFecha(ultima?.fecha_inicio ?? null)} />
        <Dato
          etiqueta="Registros"
          valor={ultima ? formatearEntero(ultima.cantidad_registros) : SIN_DATO}
        />

        {puede('sincronizar') && (
          <Button
            size="sm"
            variant="secondary"
            className="ml-auto h-8 rounded-sm"
            onClick={() => void probar()}
            disabled={probando}
            aria-busy={probando}
          >
            {probando && <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />}
            {probando ? 'Probando…' : 'Probar conexión'}
          </Button>
        )}
      </div>

      {!error && (
        <div className="max-h-[calc(100svh-15rem)] overflow-auto border-y border-border bg-card">
          <table className="w-full border-collapse text-sm">
            <thead>
              <tr className="sticky top-0 z-10 border-b border-border bg-card">
                {COLUMNAS.map((columna) => (
                  <th
                    key={columna}
                    scope="col"
                    className={cn(
                      'px-3 py-2.5 text-left text-xs font-medium text-muted-foreground',
                      ['Registros', 'Errores'].includes(columna) && 'text-right',
                    )}
                  >
                    {columna}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {cargando &&
                Array.from({ length: 4 }).map((_, i) => (
                  <tr key={i} className="border-b border-border last:border-b-0">
                    {COLUMNAS.map((columna) => (
                      <td key={columna} className="px-3 py-2.5">
                        <Skeleton className="h-3.5 w-full" />
                      </td>
                    ))}
                  </tr>
                ))}

              {!cargando && !error && !estado?.historial.length && (
                <tr>
                  <td colSpan={COLUMNAS.length} className="px-3 py-10 text-center text-muted-foreground">
                    Todavía no se registraron pruebas de conexión.
                  </td>
                </tr>
              )}

              {!cargando &&
                estado?.historial.map((fila) => (
                  <tr key={fila.id} className="border-b border-border last:border-b-0">
                    <td className="whitespace-nowrap px-3 py-2.5 tabular-nums">{formatearFecha(fila.fecha_inicio)}</td>
                    <td className="whitespace-nowrap px-3 py-2.5 tabular-nums">{formatearFecha(fila.fecha_fin)}</td>
                    <td className="px-3 py-2.5">{fila.origen ?? SIN_DATO}</td>
                    <td className="px-3 py-2.5 font-mono text-xs">{fila.endpoint ?? SIN_DATO}</td>
                    <td className="px-3 py-2.5">
                      <span
                        className={cn(
                          'inline-block whitespace-nowrap rounded-sm border px-1.5 text-xs leading-5',
                          colorEstado[fila.estado] ?? 'border-border text-muted-foreground',
                        )}
                      >
                        {etiquetaEstadoSincronizacion(fila.estado)}
                      </span>
                    </td>
                    <td className="px-3 py-2.5 text-right tabular-nums">{formatearEntero(fila.cantidad_registros)}</td>
                    <td className="px-3 py-2.5 text-right tabular-nums">{formatearEntero(fila.cantidad_errores)}</td>
                    <td className="px-3 py-2.5 text-muted-foreground">{fila.detalle_error ?? SIN_DATO}</td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}

function Dato({ etiqueta, valor }: { etiqueta: string; valor: string }) {
  return (
    <span className="flex flex-col gap-0.5">
      <span className="text-xs text-muted-foreground">{etiqueta}</span>
      <span className="text-sm font-medium tabular-nums">{valor}</span>
    </span>
  )
}

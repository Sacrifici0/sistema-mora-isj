import { useRef, useState } from 'react'
import { ArrowsClockwise, CircleNotch } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero } from '@/shared/lib/formato'
import { ejecutarSincronizacion, probarConexion } from './api/sincronizacion'
import { useEstadoSincronizacion, useHistorialSincronizaciones } from './api/useSincronizacion'
import { ResumenSincronizacion } from './components/ResumenSincronizacion'
import { TablaEndpoints } from './components/TablaEndpoints'
import { HistorialSincronizaciones } from './components/HistorialSincronizaciones'
import { FiltrosSincronizacionMenu } from './components/FiltrosSincronizacion'
import { DetalleSincronizacionPanel } from './components/DetalleSincronizacionPanel'
import type { FiltrosSincronizacion } from './types/sincronizacion'

const mensajeDeError = (e: unknown) =>
  e instanceof Error ? e.message : 'No se pudo completar la operación.'

function Aviso({ mensaje }: { mensaje: string }) {
  return (
    <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
      {mensaje}
    </p>
  )
}

export function SincronizacionPage() {
  const { puede } = useAuth()
  const { estado, cargando, error, recargar, seguir } = useEstadoSincronizacion()
  const [filtros, setFiltros] = useState<FiltrosSincronizacion>({ per_page: 25 })
  const [seleccionada, setSeleccionada] = useState<number | null>(null)
  const [accion, setAccion] = useState<'probar' | 'ejecutar' | null>(null)
  const enProceso = useRef(false)

  // El historial se refresca cuando empieza o termina una corrida.
  const version = `${estado?.en_curso?.ejecucion_id ?? ''}|${estado?.ultima_ejecucion?.ejecucion_id ?? ''}`
  const historial = useHistorialSincronizaciones(filtros, version)

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosSincronizacion>) =>
    setFiltros((previo) => ({ ...previo, ...cambio, page: cambio.page ?? 1 }))

  const correr = async (tipo: 'probar' | 'ejecutar') => {
    if (enProceso.current) return
    enProceso.current = true
    setAccion(tipo)
    try {
      const { message } = tipo === 'probar' ? await probarConexion() : await ejecutarSincronizacion()
      toast.success(message)
      if (tipo === 'ejecutar') seguir()
    } catch (e: unknown) {
      toast.error(mensajeDeError(e), { duration: 10000 })
    } finally {
      // La prueba queda registrada salga bien o mal, así que se recarga igual.
      if (tipo === 'probar') await recargar()
      setAccion(null)
      enProceso.current = false
    }
  }

  const enCurso = estado?.en_curso !== null && estado?.en_curso !== undefined
  const meta = historial.meta

  return (
    <div className="space-y-6">
      {error && <Aviso mensaje={error} />}

      <div className="flex flex-wrap items-start gap-4">
        <ResumenSincronizacion estado={estado} cargando={cargando} />

        {puede('sincronizar') && (
          <div className="ml-auto flex gap-2">
            <Button
              size="sm"
              variant="ghost"
              className="h-8 rounded-sm"
              onClick={() => void correr('probar')}
              disabled={accion !== null}
              aria-busy={accion === 'probar'}
            >
              {accion === 'probar' && <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />}
              {accion === 'probar' ? 'Probando…' : 'Probar conexión'}
            </Button>
            <Button
              size="sm"
              variant="secondary"
              className="h-8 rounded-sm"
              onClick={() => void correr('ejecutar')}
              disabled={accion !== null || enCurso}
              aria-busy={accion === 'ejecutar'}
            >
              {accion === 'ejecutar' || enCurso ? (
                <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />
              ) : (
                <ArrowsClockwise className="size-4" aria-hidden />
              )}
              {enCurso ? 'Sincronizando…' : 'Sincronizar ahora'}
            </Button>
          </div>
        )}
      </div>

      <section className="space-y-2">
        <h2 className="text-sm font-semibold">Endpoints</h2>
        <TablaEndpoints
          endpoints={estado?.por_endpoint ?? []}
          enCurso={estado?.en_curso?.endpoints ?? []}
          cargando={cargando}
          onVerDetalle={setSeleccionada}
        />
      </section>

      <section className="space-y-2">
        <div className="flex flex-wrap items-center gap-2">
          <h2 className="mr-2 text-sm font-semibold">Historial</h2>
          <FiltrosSincronizacionMenu filtros={filtros} onAplicar={aplicar} />
        </div>
        {historial.error && <Aviso mensaje={historial.error} />}
        <HistorialSincronizaciones filas={historial.filas} cargando={historial.cargando} onVerDetalle={setSeleccionada} />
        {meta && meta.total > 0 && (
          <div className="flex items-center justify-between text-sm text-muted-foreground">
            <span className="tabular-nums">
              {formatearEntero(meta.from ?? 0)} a {formatearEntero(meta.to ?? 0)} de {formatearEntero(meta.total)} sincronizaciones
            </span>
            <nav aria-label="Paginación" className="flex items-center gap-1">
              <Button size="sm" variant="ghost" className="h-8 rounded-sm" disabled={meta.current_page <= 1} onClick={() => aplicar({ page: meta.current_page - 1 })}>
                Anterior
              </Button>
              <span className="px-2 tabular-nums">Página {meta.current_page} de {meta.last_page}</span>
              <Button size="sm" variant="ghost" className="h-8 rounded-sm" disabled={meta.current_page >= meta.last_page} onClick={() => aplicar({ page: meta.current_page + 1 })}>
                Siguiente
              </Button>
            </nav>
          </div>
        )}
      </section>

      <DetalleSincronizacionPanel sincronizacionId={seleccionada} onCerrar={() => setSeleccionada(null)} />
    </div>
  )
}

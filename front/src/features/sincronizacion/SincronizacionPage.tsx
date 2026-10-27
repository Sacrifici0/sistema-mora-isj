import { useState } from 'react'
import { Tabs } from 'radix-ui'
import { ClipboardText, Coins, Pulse } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero } from '@/shared/lib/formato'
import { ImportacionesPanel } from './ImportacionesPanel'
import { CobrosPanel } from './CobrosPanel'
import { useEstadoSincronizacion, useHistorialSincronizaciones } from './api/useSincronizacion'
import { ResumenSincronizacion } from './components/ResumenSincronizacion'
import { TablaEndpoints } from './components/TablaEndpoints'
import { HistorialSincronizaciones } from './components/HistorialSincronizaciones'
import { FiltrosSincronizacionMenu } from './components/FiltrosSincronizacion'
import { DetalleSincronizacionPanel } from './components/DetalleSincronizacionPanel'
import type { FiltrosSincronizacion } from './types/sincronizacion'

function Aviso({ mensaje }: { mensaje: string }) {
  return (
    <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
      {mensaje}
    </p>
  )
}

export function SincronizacionPage() {
  const { puede } = useAuth()
  const transicionContenido = 'data-[state=active]:animate-in data-[state=active]:fade-in-0 data-[state=active]:slide-in-from-bottom-2 duration-200 motion-reduce:animate-none'
  return <Tabs.Root defaultValue="pendientes" className="space-y-6">
    <div className="flex flex-wrap items-end justify-between gap-4 border-b border-border">
      <p className="pb-3 text-sm text-muted-foreground">Actualizá los datos institucionales y revisá el resultado de cada importación.</p>
      <Tabs.List aria-label="Secciones de sincronización" className="grid w-full grid-cols-3 gap-1 sm:w-auto">
        {([['pendientes', 'Pendientes', ClipboardText], ['cobros', 'Cobros', Coins], ['diagnostico', 'Diagnóstico', Pulse]] as const).map(([valor, etiqueta, Icono]) =>
          <Tabs.Trigger key={valor} value={valor} className="flex items-center justify-center gap-1.5 border-b-2 border-transparent px-1.5 py-3 text-xs font-medium text-muted-foreground outline-none transition-colors duration-200 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:border-marca data-[state=active]:text-marca-texto motion-reduce:transition-none sm:px-4 sm:text-sm"><Icono className="size-4 shrink-0" aria-hidden />{etiqueta}</Tabs.Trigger>)}
      </Tabs.List>
    </div>
    <Tabs.Content value="pendientes" className={transicionContenido}><ImportacionesPanel puedeSincronizar={puede('sincronizar')} /></Tabs.Content>
    <Tabs.Content value="cobros" className={transicionContenido}><CobrosPanel puedeSincronizar={puede('sincronizar')} /></Tabs.Content>
    <Tabs.Content value="diagnostico" className={transicionContenido}><DiagnosticoSincronizacion /></Tabs.Content>
  </Tabs.Root>
}

function DiagnosticoSincronizacion() {
  const { estado, cargando, error } = useEstadoSincronizacion()
  const [filtros, setFiltros] = useState<FiltrosSincronizacion>({ per_page: 25 })
  const [seleccionada, setSeleccionada] = useState<number | null>(null)

  // El historial se refresca cuando empieza o termina una corrida.
  const version = `${estado?.en_curso?.ejecucion_id ?? ''}|${estado?.ultima_ejecucion?.ejecucion_id ?? ''}`
  const historial = useHistorialSincronizaciones(filtros, version)

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosSincronizacion>) =>
    setFiltros((previo) => ({ ...previo, ...cambio, page: cambio.page ?? 1 }))

  const meta = historial.meta

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-base font-semibold">Historial del ejecutor genérico</h2>
        <p className="text-sm text-muted-foreground">
          Estas ejecuciones son independientes de las importaciones de pendientes y cobros.
        </p>
      </div>
      {error && <Aviso mensaje={error} />}

      <div className="flex flex-wrap items-start gap-4">
        <ResumenSincronizacion estado={estado} cargando={cargando} />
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

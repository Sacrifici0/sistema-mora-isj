import { useState, type FormEvent } from 'react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { useGestiones, useOpcionesFiltros } from './api/useGestiones'
import { TablaGestiones } from './components/TablaGestiones'
import { DetalleGestionPanel } from './components/DetalleGestionPanel'
import { FiltrosGestionesMenu } from './components/FiltrosGestiones'
import type { FiltrosGestiones } from './types/gestiones'
import { formatearEntero } from '@/shared/lib/formato'

export function HistorialGestionesPage() {
  const [filtros, setFiltros] = useState<FiltrosGestiones>({ per_page: 25 })
  const [busqueda, setBusqueda] = useState('')
  const [gestionSeleccionada, setGestionSeleccionada] = useState<number | null>(null)
  const { filas, meta, cargando, error } = useGestiones(filtros)
  const opciones = useOpcionesFiltros()

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosGestiones>) => setFiltros(previo => ({ ...previo, ...cambio, page: cambio.page ?? 1 }))

  function buscar(evento: FormEvent) {
    evento.preventDefault()
    aplicar({ q: busqueda.trim() || undefined })
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <form className="flex items-center gap-2" onSubmit={buscar} role="search">
          <div className="relative">
            <MagnifyingGlass className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
            <Input value={busqueda} onChange={e => setBusqueda(e.target.value)} placeholder="Contribuyente, documento o padrón" aria-label="Buscar gestiones" className="h-8 w-72 rounded-sm pl-8" />
          </div>
          <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">Buscar</Button>
        </form>
        <FiltrosGestionesMenu filtros={filtros} opciones={opciones} onAplicar={aplicar} />
      </div>
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      <TablaGestiones filas={filas} cargando={cargando} onVerDetalle={setGestionSeleccionada} />
      {meta && meta.total > 0 && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span className="tabular-nums">{formatearEntero(meta.from ?? 0)} a {formatearEntero(meta.to ?? 0)} de {formatearEntero(meta.total)} gestiones</span>
          <nav aria-label="Paginación" className="flex items-center gap-1">
            <Button size="sm" variant="ghost" className="h-8 rounded-sm" disabled={meta.current_page <= 1} onClick={() => aplicar({ page: meta.current_page - 1 })}>Anterior</Button>
            <span className="px-2 tabular-nums">Página {meta.current_page} de {meta.last_page}</span>
            <Button size="sm" variant="ghost" className="h-8 rounded-sm" disabled={meta.current_page >= meta.last_page} onClick={() => aplicar({ page: meta.current_page + 1 })}>Siguiente</Button>
          </nav>
        </div>
      )}
      <DetalleGestionPanel gestionId={gestionSeleccionada} onCerrar={() => setGestionSeleccionada(null)} />
    </div>
  )
}

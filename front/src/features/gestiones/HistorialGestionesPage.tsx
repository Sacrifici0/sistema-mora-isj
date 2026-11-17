import type { FormEvent } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { Paginacion } from '@/shared/ui/Paginacion'
import { useGestiones, useOpcionesFiltros } from './api/useGestiones'
import { TablaGestiones } from './components/TablaGestiones'
import { DetalleGestionPanel } from './components/DetalleGestionPanel'
import { FiltrosGestionesMenu } from './components/FiltrosGestiones'
import type { FiltrosGestiones } from './types/gestiones'

const DEFECTOS: FiltrosGestiones = { q: '', desde: '', hasta: '', user_id: '', tipo_accion_id: '', canal_id: '', estado: '', page: 1 }

export function HistorialGestionesPage() {
  const [filtros, actualizar] = useEstadoUrl(DEFECTOS)
  const { id } = useParams()
  const { search } = useLocation()
  const navigate = useNavigate()
  const { filas, meta, cargando, error, recargar } = useGestiones(filtros)
  const opciones = useOpcionesFiltros()

  function buscar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault()
    actualizar({ q: String(new FormData(evento.currentTarget).get('q') ?? '').trim() })
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        {/* key: si la URL cambia (Atrás), el campo muestra la búsqueda vigente. */}
        <form key={filtros.q} className="flex items-center gap-2" onSubmit={buscar} role="search">
          <div className="relative">
            <MagnifyingGlass className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
            <Input name="q" defaultValue={filtros.q} placeholder="Contribuyente, documento o padrón" aria-label="Buscar gestiones" className="h-8 w-72 rounded-sm pl-8" />
          </div>
          <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">Buscar</Button>
        </form>
        <FiltrosGestionesMenu filtros={filtros} opciones={opciones} onAplicar={actualizar} />
      </div>
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      <TablaGestiones filas={filas} cargando={cargando} onVerDetalle={gestion => navigate(`/gestiones/${gestion}${search}`)} />
      {meta && meta.total > 0 && (
        <Paginacion meta={meta} sustantivo="gestiones" cargando={cargando} onCambiar={page => actualizar({ page })} />
      )}
      <DetalleGestionPanel gestionId={id ? Number(id) : null} onCerrar={() => navigate(`/gestiones${search}`)} onActualizada={recargar} />
    </div>
  )
}

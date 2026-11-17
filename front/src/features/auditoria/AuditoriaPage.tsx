import { useState, type FormEvent } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { MagnifyingGlass } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { escribirEstadoUrl } from '@/shared/lib/estadoUrl'
import { Paginacion } from '@/shared/ui/Paginacion'
import { useAuditoria, useOpcionesAuditoria } from './api/useAuditoria'
import { TablaAuditoria } from './components/TablaAuditoria'
import { DetalleAuditoriaPanel } from './components/DetalleAuditoriaPanel'
import { FiltrosAuditoriaMenu } from './components/FiltrosAuditoria'
import type { FiltrosAuditoria } from './types/auditoria'

const DEFECTOS: FiltrosAuditoria = { q: '', desde: '', hasta: '', user_id: '', entidad: '', tipo_operacion: '', resultado: '', page: 1 }

export function AuditoriaPage() {
  const [filtros, actualizarUrl] = useEstadoUrl(DEFECTOS)
  const [busqueda, setBusqueda] = useState(filtros.q)
  const [qPrevia, setQPrevia] = useState(filtros.q)
  const { filas, meta, cargando, error } = useAuditoria(filtros)
  const opciones = useOpcionesAuditoria()
  const navegar = useNavigate()
  const { search } = useLocation()
  const id = Number(useParams().id)
  const registroId = Number.isInteger(id) && id > 0 ? id : null

  // Atrás o un enlace cambian `q` en la URL: el input la sigue.
  if (qPrevia !== filtros.q) {
    setQPrevia(filtros.q)
    setBusqueda(filtros.q)
  }

  /** Con el detalle abierto, filtrar o paginar lo cierra y vuelve a /auditoria con la nueva query. */
  const aplicar = (cambios: Partial<FiltrosAuditoria>) => {
    if (registroId === null) return actualizarUrl(cambios)
    const reinicio = 'page' in cambios ? {} : { page: DEFECTOS.page }
    const query = escribirEstadoUrl(new URLSearchParams(search), { ...filtros, ...reinicio, ...cambios }, DEFECTOS).toString()
    navegar(`/auditoria${query ? `?${query}` : ''}`)
  }

  const buscar = (e: FormEvent) => {
    e.preventDefault()
    aplicar({ q: busqueda.trim() })
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <form className="flex items-center gap-2" onSubmit={buscar} role="search">
          <div className="relative">
            <MagnifyingGlass className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
            <Input value={busqueda} onChange={e => setBusqueda(e.target.value)} placeholder="Acción, usuario o registro" aria-label="Buscar operaciones" maxLength={100} className="h-8 w-72 rounded-sm pl-8" />
          </div>
          <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">
            <MagnifyingGlass aria-hidden />
            Buscar
          </Button>
        </form>
        <FiltrosAuditoriaMenu filtros={filtros} opciones={opciones} onAplicar={aplicar} />
      </div>
      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}
      <TablaAuditoria filas={filas} cargando={cargando} onVerDetalle={idFila => navegar(`/auditoria/${idFila}${search}`)} />
      {meta && meta.total > 0 && (
        <Paginacion meta={meta} sustantivo="operaciones" cargando={cargando} onCambiar={page => aplicar({ page })} />
      )}
      <DetalleAuditoriaPanel registroId={registroId} onCerrar={() => navegar(`/auditoria${search}`)} />
    </div>
  )
}

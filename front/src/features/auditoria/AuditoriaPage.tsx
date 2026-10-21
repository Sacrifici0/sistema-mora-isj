import { useState } from 'react'
import { Button } from '@/components/ui/button'
import { useAuditoria, useOpcionesAuditoria } from './api/useAuditoria'
import { TablaAuditoria } from './components/TablaAuditoria'
import { DetalleAuditoriaPanel } from './components/DetalleAuditoriaPanel'
import { FiltrosAuditoriaMenu } from './components/FiltrosAuditoria'
import { formatearEntero } from '@/shared/lib/formato'
import type { FiltrosAuditoria } from './types/auditoria'

export function AuditoriaPage() {
  const [filtros, setFiltros] = useState<FiltrosAuditoria>({ per_page: 25 })
  const [registroSeleccionado, setRegistroSeleccionado] = useState<number | null>(null)
  const { filas, meta, cargando, error } = useAuditoria(filtros)
  const opciones = useOpcionesAuditoria()

  /** Cambiar un filtro vuelve a la primera página. */
  const aplicar = (cambio: Partial<FiltrosAuditoria>) => setFiltros(previo => ({ ...previo, ...cambio, page: cambio.page ?? 1 }))

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <FiltrosAuditoriaMenu filtros={filtros} opciones={opciones} onAplicar={aplicar} />
        <p className="ml-auto text-sm text-muted-foreground">Los registros de auditoría no se pueden modificar ni eliminar.</p>
      </div>
      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}
      <TablaAuditoria filas={filas} cargando={cargando} onVerDetalle={setRegistroSeleccionado} />
      {meta && meta.total > 0 && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span className="tabular-nums">{formatearEntero(meta.from ?? 0)} a {formatearEntero(meta.to ?? 0)} de {formatearEntero(meta.total)} operaciones</span>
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
      <DetalleAuditoriaPanel registroId={registroSeleccionado} onCerrar={() => setRegistroSeleccionado(null)} />
    </div>
  )
}

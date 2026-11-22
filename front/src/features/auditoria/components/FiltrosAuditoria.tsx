import { DatePicker } from '@/components/ui/date-picker'
import { CampoFiltro, MasFiltros, SelectFiltro } from '@/shared/ui/BarraFiltros'
import { etiquetaEntidadAuditoria } from '@/shared/lib/etiquetas'
import type { FiltrosAuditoria, OpcionesFiltrosAuditoria } from '../types/auditoria'

/** Filtros poco usados: usuario, operación y resultado están a la vista en la barra. */
export function FiltrosAuditoriaMenu({ filtros, activos, opciones, onAplicar }: { filtros: FiltrosAuditoria; activos: number; opciones: OpcionesFiltrosAuditoria | null; onAplicar: (cambio: Partial<FiltrosAuditoria>) => void }) {
  return (
    <MasFiltros activos={activos} onLimpiar={() => onAplicar({ desde: '', hasta: '', entidad: '' })}>
      <div className="grid gap-4">
        <CampoFiltro id="auditoria-desde" etiqueta="Desde">
          <DatePicker id="auditoria-desde" etiqueta="Desde" value={filtros.desde} onChange={v => onAplicar({ desde: v })} />
        </CampoFiltro>
        <CampoFiltro id="auditoria-hasta" etiqueta="Hasta">
          <DatePicker id="auditoria-hasta" etiqueta="Hasta" value={filtros.hasta} onChange={v => onAplicar({ hasta: v })} despuesDe={filtros.desde || undefined} />
        </CampoFiltro>
      </div>
      <CampoFiltro id="auditoria-entidad" etiqueta="Registro afectado">
        <SelectFiltro id="auditoria-entidad" valor={filtros.entidad} opciones={(opciones?.entidades ?? []).map(e => ({ valor: e, texto: etiquetaEntidadAuditoria(e) }))} onCambiar={v => onAplicar({ entidad: v })} />
      </CampoFiltro>
    </MasFiltros>
  )
}

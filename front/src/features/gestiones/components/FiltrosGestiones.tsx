import { DatePicker } from '@/components/ui/date-picker'
import { CampoFiltro, MasFiltros, SelectFiltro } from '@/shared/ui/BarraFiltros'
import type { FiltrosGestiones, OpcionesFiltrosGestiones } from '../types/gestiones'

/** Filtros poco usados: responsable, tipo de acción y estado están a la vista en la barra. */
export function FiltrosGestionesMenu({ filtros, activos, opciones, onAplicar }: { filtros: FiltrosGestiones; activos: number; opciones: OpcionesFiltrosGestiones | null; onAplicar: (cambio: Partial<FiltrosGestiones>) => void }) {
  return (
    <MasFiltros activos={activos} onLimpiar={() => onAplicar({ desde: '', hasta: '', canal_id: '' })}>
      <div className="grid gap-4">
        <CampoFiltro id="filtro-desde" etiqueta="Desde">
          <DatePicker id="filtro-desde" etiqueta="Desde" value={filtros.desde} onChange={v => onAplicar({ desde: v })} />
        </CampoFiltro>
        <CampoFiltro id="filtro-hasta" etiqueta="Hasta">
          <DatePicker id="filtro-hasta" etiqueta="Hasta" value={filtros.hasta} onChange={v => onAplicar({ hasta: v })} despuesDe={filtros.desde} />
        </CampoFiltro>
      </div>
      <CampoFiltro id="filtro-canal" etiqueta="Canal">
        <SelectFiltro id="filtro-canal" valor={filtros.canal_id} opciones={(opciones?.canales ?? []).map(c => ({ valor: String(c.id), texto: c.nombre }))} onCambiar={v => onAplicar({ canal_id: v })} />
      </CampoFiltro>
    </MasFiltros>
  )
}

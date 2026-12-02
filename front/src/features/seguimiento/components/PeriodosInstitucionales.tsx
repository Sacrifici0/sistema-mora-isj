import type {
  PeriodosInstitucionales as Periodos,
  EstadoPeriodoInstitucional,
} from '../types/seguimiento'

import { formatearFechaHora } from '../cortes'

const etiquetas: Record<
  EstadoPeriodoInstitucional,
  string
> = {
  disponible: 'Disponible',
  sin_referencia: 'Sin referencia',
  sin_nueva_importacion: 'Sin nueva sincronización',
  periodo_invalido: 'Período inválido',
}

export function PeriodosInstitucionales({
  periodos,
}: {
  periodos: Periodos
}) {
  const fuentes = Object.entries(periodos)

  if (fuentes.length === 0) return null

  return (
    <section className="space-y-3">
      <h3 className="text-sm font-semibold">
        Períodos institucionales
      </h3>

      <div className="overflow-x-auto rounded-lg border">
        <table className="w-full text-sm">
          <thead className="bg-muted/30 text-muted-foreground">
            <tr>
              <th className="p-3 text-left">Fuente</th>
              <th className="p-3 text-left">Desde</th>
              <th className="p-3 text-left">Hasta</th>
              <th className="p-3 text-left">Estado</th>
            </tr>
          </thead>

          <tbody>
            {fuentes.map(([nombre, periodo]) => (
              <tr key={nombre} className="border-t">
                <td className="p-3 font-medium">
                  {nombre}
                </td>

                <td className="p-3 whitespace-nowrap">
                  {periodo.inicio
                    ? formatearFechaHora(periodo.inicio)
                    : '—'}
                </td>

                <td className="p-3 whitespace-nowrap">
                  {periodo.fin
                    ? formatearFechaHora(periodo.fin)
                    : '—'}
                </td>

                <td className="p-3">
                  <span className={
                    periodo.estado === 'disponible'
                      ? 'text-green-500'
                      : 'text-amber-500'
                  }>
                    {etiquetas[periodo.estado]}
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <p className="text-xs text-muted-foreground">
        Los cobros se evalúan entre las referencias
        institucionales de cada fuente. Las gestiones
        se contabilizan entre las fechas de generación
        de los cortes.
      </p>
    </section>
  )
}
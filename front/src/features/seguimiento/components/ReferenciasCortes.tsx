import type { Corte } from '../types/seguimiento'

import {
  formatearFechaHora,
  fechaReferenciaCorte,
} from '../cortes'

export function ReferenciasCortes({
  desde,
  hasta,
}: {
  desde: Corte
  hasta: Corte
}) {
  return (
    <section
      className="space-y-3"
      aria-label="Referencias de los cortes"
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <Referencia
          titulo="Corte inicial"
          corte={desde}
        />

        <Referencia
          titulo="Corte final"
          corte={hasta}
        />
      </div>

      <p className="text-xs text-muted-foreground">
        La fecha de generación indica cuándo se
        guardó el corte. La referencia institucional
        corresponde a la sincronización utilizada
        para obtener los datos.
      </p>
    </section>
  )
}

function Referencia({
  titulo,
  corte,
}: {
  titulo: string
  corte: Corte
}) {
  return (
    <div className="space-y-3 rounded-lg border p-4">
      <div className="flex items-center justify-between">
        <h3 className="text-sm font-semibold">
          {titulo}
        </h3>

        <span className="text-xs text-muted-foreground">
          #{corte.id}
        </span>
      </div>

      <div>
        <p className="text-xs text-muted-foreground">
          Referencia institucional
        </p>

        <p className="text-xl font-semibold tabular-nums">
          {fechaReferenciaCorte(corte)}
        </p>
      </div>

      <div className="border-t pt-3">
        <p className="text-xs text-muted-foreground">
          Generado en el sistema
        </p>

        <p className="text-sm font-medium">
          {formatearFechaHora(corte.generado_en)}
        </p>
      </div>

      <p className="text-xs text-muted-foreground">
        Corte {corte.tipo === 'automatico'
          ? 'automático'
          : 'manual'}
      </p>
    </div>
  )
}
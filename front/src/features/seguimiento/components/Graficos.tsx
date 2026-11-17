import { formatearEntero } from '@/shared/lib/formato'

// ponytail: gráficos en CSS con el valor escrito sobre cada barra; una librería si se necesitan ejes o series temporales.

export type Serie = { etiqueta: string; color: string; valores: number[] }

export function Leyenda({ series }: { series: Omit<Serie, 'valores'>[] }) {
  return (
    <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
      {series.map(s => (
        <li key={s.etiqueta} className="flex items-center gap-1.5">
          <span aria-hidden className={`size-2.5 rounded-sm ${s.color}`} />{s.etiqueta}
        </li>
      ))}
    </ul>
  )
}

/** Columnas agrupadas por categoría, una por serie, sobre una escala común que arranca en cero. */
export function ColumnasAgrupadas({ titulo, categorias, series }: { titulo: string; categorias: string[]; series: Serie[] }) {
  const maximo = Math.max(1, ...series.flatMap(s => s.valores))
  return (
    <figure className="space-y-3">
      <figcaption className="text-xs font-medium text-muted-foreground">{titulo}</figcaption>
      <div className="flex h-48 items-end gap-4 border-b border-border sm:gap-8">
        {categorias.map((categoria, n) => (
          <div key={categoria} className="flex h-full flex-1 items-end justify-center gap-1">
            {series.map(s => {
              const valor = s.valores[n] ?? 0
              return (
                <div key={s.etiqueta} role="img" aria-label={`${categoria}, ${s.etiqueta}: ${formatearEntero(valor)}`} className="flex h-full w-full max-w-12 flex-col items-center justify-end gap-1">
                  <span className="text-xs tabular-nums">{formatearEntero(valor)}</span>
                  <div className={`w-full rounded-t-sm ${s.color}`} style={{ height: `${valor / maximo * 85}%`, minHeight: valor > 0 ? 2 : 0 }} />
                </div>
              )
            })}
          </div>
        ))}
      </div>
      <div className="flex gap-4 sm:gap-8">
        {categorias.map(c => <span key={c} className="flex-1 text-center text-xs text-muted-foreground">{c}</span>)}
      </div>
      {series.length > 1 && <Leyenda series={series} />}
    </figure>
  )
}

/** Barras horizontales de una sola serie, en porcentaje de 0 a 100. */
export function BarrasPorcentaje({ filas }: { filas: { etiqueta: string; porcentaje: number; detalle: string; referencia?: boolean }[] }) {
  return (
    <ul className="space-y-4">
      {filas.map(f => (
        <li key={f.etiqueta} className="space-y-1 text-sm">
          <div className="flex justify-between gap-3">
            <span className={f.referencia ? 'text-muted-foreground' : ''}>{f.etiqueta}</span>
            <span className="tabular-nums">{f.porcentaje} %</span>
          </div>
          <div role="img" aria-label={`${f.etiqueta}: ${f.porcentaje} %. ${f.detalle}`} className="h-3 rounded-sm bg-secondary">
            <div className={`h-full rounded-sm ${f.referencia ? 'bg-muted-foreground/50' : 'bg-marca'}`} style={{ width: `${f.porcentaje}%` }} />
          </div>
          <p className="text-xs text-muted-foreground">{f.detalle}</p>
        </li>
      ))}
    </ul>
  )
}

import { Skeleton } from '@/components/ui/skeleton'

type Props = {
  mensaje: string
  columnas: number
  matriz?: boolean
}

export function SkeletonConfiguracion({ mensaje, columnas, matriz = false }: Props) {
  const celdas = Array.from({ length: columnas })
  const estiloFila = { gridTemplateColumns: `minmax(0, 2fr) repeat(${columnas - 1}, minmax(0, 1fr))` }

  return <div role="status" className="w-full min-w-0 overflow-hidden border-y border-border bg-card">
    <span className="sr-only">{mensaje}</span>
    <div aria-hidden="true">
      <div className="grid gap-3 border-b border-border px-3 py-3" style={estiloFila}>
        {celdas.map((_, columna) => <Skeleton key={columna} className="h-4 w-full max-w-28 motion-reduce:animate-none" />)}
      </div>
      {Array.from({ length: 4 }).map((_, fila) => <div key={fila} className="grid items-center gap-3 border-b border-border px-3 py-3 last:border-b-0" style={estiloFila}>
        {celdas.map((_, columna) => matriz && columna > 0
          ? <Skeleton key={columna} className="mx-auto size-4 max-w-full rounded-sm motion-reduce:animate-none" />
          : <div key={columna} className="min-w-0 space-y-2">
            <Skeleton className={`${fila % 2 === 0 ? 'w-4/5' : 'w-full'} h-3.5 motion-reduce:animate-none`} />
            {columna === 0 && <Skeleton className="h-3 w-3/5 motion-reduce:animate-none" />}
          </div>)}
      </div>)}
    </div>
  </div>
}

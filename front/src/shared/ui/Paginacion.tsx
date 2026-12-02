import { CaretDoubleLeft, CaretDoubleRight, CaretLeft, CaretRight } from '@phosphor-icons/react'
import type { ReactNode } from 'react'
import { Button } from '@/components/ui/button'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { cn } from '@/shared/lib/utils'
import { formatearEntero } from '@/shared/lib/formato'

type Meta = { current_page: number; last_page: number; total: number; from?: number | null; to?: number | null }

type Props = {
  meta: Meta
  /** Qué se cuenta: "deudas", "operaciones", "sincronizaciones". */
  sustantivo: string
  onCambiar: (pagina: number) => void
  cargando?: boolean
  className?: string
}

export function Paginacion({ meta, sustantivo, onCambiar, cargando = false, className }: Props) {
  const actual = meta.current_page
  const ultima = meta.last_page
  const primeraVisible = Math.max(1, Math.min(actual - 2, ultima - 4))
  const paginas = Array.from({ length: Math.min(5, ultima) }, (_, i) => primeraVisible + i)
  const enPrimera = cargando || actual <= 1
  const enUltima = cargando || actual >= ultima

  return (
    <div className={cn('flex flex-wrap items-center justify-between gap-x-3 gap-y-2 text-sm text-muted-foreground', className)}>
      <span className="tabular-nums">
        {formatearEntero(meta.from ?? 0)} a {formatearEntero(meta.to ?? 0)} de {formatearEntero(meta.total)} {sustantivo}
      </span>

      <nav aria-label="Paginación" aria-busy={cargando} className="flex flex-wrap items-center gap-1">
        <BotonExtremo etiqueta="Primera página" disabled={enPrimera} onClick={() => onCambiar(1)}>
          <CaretDoubleLeft aria-hidden />
        </BotonExtremo>
        <Button type="button" size="sm" variant="ghost" className="h-8 rounded-sm" disabled={enPrimera} onClick={() => onCambiar(actual - 1)}>
          <CaretLeft aria-hidden />
          Anterior
        </Button>
        <span className="px-2 text-xs tabular-nums sm:sr-only sm:px-0" role="status">Página {actual} de {ultima}</span>
        {paginas.map((pagina) => (
          <Button
            type="button"
            key={pagina}
            size="sm"
            variant={pagina === actual ? 'secondary' : 'ghost'}
            className="hidden h-8 min-w-8 rounded-sm tabular-nums sm:inline-flex"
            aria-label={`Ir a la página ${pagina}`}
            aria-current={pagina === actual ? 'page' : undefined}
            disabled={cargando}
            onClick={() => { if (pagina !== actual) onCambiar(pagina) }}
          >
            {pagina}
          </Button>
        ))}
        <Button type="button" size="sm" variant="ghost" className="h-8 rounded-sm" disabled={enUltima} onClick={() => onCambiar(actual + 1)}>
          Siguiente
          <CaretRight aria-hidden />
        </Button>
        <BotonExtremo etiqueta="Última página" disabled={enUltima} onClick={() => onCambiar(ultima)}>
          <CaretDoubleRight aria-hidden />
        </BotonExtremo>
      </nav>
    </div>
  )
}

/** Botón solo con ícono: el span enfocable deja ver el Tooltip aunque esté deshabilitado. */
function BotonExtremo({ etiqueta, disabled, onClick, children }: { etiqueta: string; disabled: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <span className="hidden sm:inline-flex" tabIndex={disabled ? 0 : undefined}>
          <Button type="button" size="sm" variant="ghost" className="h-8 rounded-sm" aria-label={etiqueta} disabled={disabled} onClick={onClick}>
            {children}
          </Button>
        </span>
      </TooltipTrigger>
      <TooltipContent>{etiqueta}</TooltipContent>
    </Tooltip>
  )
}

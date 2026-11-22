import type { ReactNode } from 'react'
import { Sheet, SheetContent, SheetTitle, SheetDescription } from '@/components/ui/sheet'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO } from '@/shared/lib/formato'
import { cn } from '@/shared/lib/utils'

type PanelLateralProps = {
  abierto: boolean
  idTitulo: string
  titulo: string
  subtitulo?: ReactNode
  etiquetaCerrar: string
  onCerrar: () => void
  children: ReactNode
}

/** Panel de detalle a la derecha: Escape cierra, el foco va al botón de cerrar y vuelve al cerrar. */
export function PanelLateral({ abierto, idTitulo, titulo, subtitulo, etiquetaCerrar, onCerrar, children }: PanelLateralProps) {
  return (
    <PresenciaPanel>{abierto && <Sheet open onOpenChange={valor => { if (!valor) onCerrar() }}>
      <SheetContent className="max-w-lg">
        <header className="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
          <div>
            <SheetTitle className="text-base font-semibold"><span id={idTitulo}>
              {titulo}
            </span></SheetTitle>
            <SheetDescription className={cn('mt-0.5 text-sm text-muted-foreground', !subtitulo && 'sr-only')}>{subtitulo ?? titulo}</SheetDescription>
          </div>
          <Button variant="ghost" size="icon" onClick={onCerrar} aria-label={etiquetaCerrar}>
            <X className="size-4" aria-hidden />
          </Button>
        </header>
        <div className="flex-1 overflow-y-auto px-6 py-5">{children}</div>
      </SheetContent>
    </Sheet>}</PresenciaPanel>
  )
}

export function CargandoPanel({ etiqueta }: { etiqueta: string }) {
  return (
    <div role="status" aria-label={etiqueta} className="space-y-6">
      {Array.from({ length: 3 }).map((_, i) => (
        <div key={i} className="space-y-2.5">
          <Skeleton className="h-4 w-32" />
          {Array.from({ length: 4 }).map((_, j) => (
            <Skeleton key={j} className="h-3.5 w-full" />
          ))}
        </div>
      ))}
    </div>
  )
}

export function ErrorPanel({ mensaje }: { mensaje: string }) {
  return (
    <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
      {mensaje}
    </p>
  )
}

export function Seccion({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section>
      <h3 className="mb-3 text-sm font-semibold">{titulo}</h3>
      {children}
    </section>
  )
}

export function Datos({ children }: { children: ReactNode }) {
  return <dl className="grid grid-cols-[10rem_minmax(0,1fr)] items-center gap-x-4 gap-y-2.5 text-sm">{children}</dl>
}

export function Dato({ etiqueta, valor, mono, numerico, children }: { etiqueta: string; valor?: string | null; mono?: boolean; numerico?: boolean; children?: ReactNode }) {
  return (
    <>
      <dt className="text-muted-foreground">{etiqueta}</dt>
      <dd className={cn('min-w-0 break-words', mono && 'font-mono text-xs leading-5', numerico && 'tabular-nums')}>{children ?? (valor || SIN_DATO)}</dd>
    </>
  )
}

export function Lista<T extends { id: number }>({ items, vacio, render }: { items: T[]; vacio: string; render: (item: T) => ReactNode }) {
  if (items.length === 0) return <p className="text-sm text-muted-foreground">{vacio}</p>
  return (
    <ul className="divide-y divide-border border-y border-border">
      {items.map((item) => (
        <li key={item.id} className="flex items-start justify-between gap-4 py-2.5 text-sm">
          {render(item)}
        </li>
      ))}
    </ul>
  )
}

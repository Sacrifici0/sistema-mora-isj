import { useEffect, useRef, type ReactNode } from 'react'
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
  const botonCerrarRef = useRef<HTMLButtonElement>(null)
  const focoOriginalRef = useRef<HTMLElement | null>(null)
  // El padre pasa una función nueva en cada render: con la ref, el foco solo se mueve al abrir.
  const cerrarRef = useRef(onCerrar)

  useEffect(() => {
    cerrarRef.current = onCerrar
  })

  useEffect(() => {
    if (!abierto) return

    focoOriginalRef.current = document.activeElement as HTMLElement | null
    botonCerrarRef.current?.focus()

    const manejadorTecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') cerrarRef.current()
    }
    document.addEventListener('keydown', manejadorTecla)

    return () => {
      document.removeEventListener('keydown', manejadorTecla)
      focoOriginalRef.current?.focus()
    }
  }, [abierto])

  if (!abierto) return null

  return (
    <div className="fixed inset-0 z-50 flex justify-end">
      <div aria-hidden className="absolute inset-0 bg-[oklch(0.215_0.014_258/0.35)] dark:bg-[oklch(0.10_0.014_258/0.6)]" onClick={onCerrar} />
      <aside
        role="dialog"
        aria-modal="true"
        aria-labelledby={idTitulo}
        className="relative flex h-full w-full max-w-lg flex-col border-l border-border bg-card text-card-foreground shadow-xl"
      >
        <header className="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
          <div>
            <h2 id={idTitulo} className="text-base font-semibold">
              {titulo}
            </h2>
            {subtitulo && <p className="mt-0.5 text-sm text-muted-foreground">{subtitulo}</p>}
          </div>
          <Button ref={botonCerrarRef} variant="ghost" size="icon" onClick={onCerrar} aria-label={etiquetaCerrar}>
            <X className="size-4" aria-hidden />
          </Button>
        </header>
        <div className="flex-1 overflow-y-auto px-6 py-5">{children}</div>
      </aside>
    </div>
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
  return <dl className="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">{children}</dl>
}

export function Dato({ etiqueta, valor, mono, numerico }: { etiqueta: string; valor?: string | null; mono?: boolean; numerico?: boolean }) {
  return (
    <>
      <dt className="text-muted-foreground">{etiqueta}</dt>
      <dd className={cn('min-w-0 break-words', mono && 'font-mono text-xs leading-5', numerico && 'tabular-nums')}>{valor || SIN_DATO}</dd>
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

import { type Icon } from '@phosphor-icons/react'

export function CargandoConsulta({ icono: Icono, mensaje }: { icono: Icon; mensaje: string }) {
  return <div role="status" className="flex min-h-24 items-center justify-center gap-3 px-4 py-5 text-sm">
    <span aria-hidden="true" className="relative grid size-10 shrink-0 place-items-center rounded-full bg-primary/5 text-primary">
      <span className="absolute inset-0 rounded-full border-2 border-primary/15 border-t-primary motion-safe:animate-spin" />
      <Icono className="size-4" />
    </span>
    <span className="text-muted-foreground">{mensaje}</span>
  </div>
}

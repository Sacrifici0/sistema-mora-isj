import { Info } from '@phosphor-icons/react'
import type { ReactNode } from 'react'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'

/** Ícono de información con un dato aclaratorio en Tooltip. `etiqueta` nombra la ayuda para lectores de pantalla. */
export function Ayuda({ etiqueta, children }: { etiqueta: string; children: ReactNode }) {
  return (
    <Tooltip>
      <TooltipTrigger
        type="button"
        aria-label={etiqueta}
        className="inline-flex rounded-sm text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
      >
        <Info className="size-4" aria-hidden />
      </TooltipTrigger>
      <TooltipContent className="max-w-72 space-y-1">{children}</TooltipContent>
    </Tooltip>
  )
}

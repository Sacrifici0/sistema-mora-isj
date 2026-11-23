import { ArrowLeft } from '@phosphor-icons/react'
import { useVolver } from '@/shared/lib/useVolver'

export function BotonVolver({ destinoDirecto }: { destinoDirecto: string }) {
  const volver = useVolver(destinoDirecto)
  return <button type="button" onClick={volver} className="inline-flex items-center gap-1.5 rounded-sm text-sm text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring">
    <ArrowLeft className="size-4" aria-hidden />Volver
  </button>
}

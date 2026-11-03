
import { useState, type FormEvent } from 'react'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
import { Button } from '@/components/ui/button'
import { observarGestion } from '../api/gestiones'
import type { DetalleGestion } from '../types/gestiones'

type Props = {
  gestionId: number
  onCerrar: () => void
  onObservada: (gestion: DetalleGestion) => void
}

export function ObservarGestionPanel({
  gestionId,
  onCerrar,
  onObservada,
}: Props) {
  const [observacion, setObservacion] = useState('')
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function confirmar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault()

    const motivo = observacion.trim()

    if (motivo.length < 5 || guardando) {
      setError('El motivo debe tener al menos 5 caracteres.')
      return
    }

    setGuardando(true)
    setError(null)

    try {
      const gestion = await observarGestion(gestionId, motivo)
      onObservada(gestion)
    } catch (e) {
      setError(
        e instanceof Error
          ? e.message
          : 'No se pudo observar la gestión.'
      )
    } finally {
      setGuardando(false)
    }
  }

  return (
    <Sheet open onOpenChange={abierto => { if (!abierto && !guardando) onCerrar() }}>
      <SheetContent centrado superpuesto className="p-6" aria-describedby={undefined}
        onEscapeKeyDown={evento => { if (guardando) evento.preventDefault() }}
        onInteractOutside={evento => evento.preventDefault()}>
        <SheetTitle
          className="text-lg font-semibold"
        >
          Observar gestión
        </SheetTitle>

        <p className="mt-2 text-sm text-muted-foreground">
          Indicá por qué esta gestión necesita una corrección.
          El comentario quedará registrado junto con tu usuario
          y la fecha de la revisión.
        </p>

        <form onSubmit={confirmar} className="mt-5 space-y-4">
          <div className="space-y-2">
            <label
              htmlFor="motivo-observacion"
              className="text-sm font-medium"
            >
              Motivo de la observación *
            </label>

            <textarea
              id="motivo-observacion"
              autoFocus
              required
              minLength={5}
              maxLength={2000}
              rows={5}
              value={observacion}
              onChange={(e) => setObservacion(e.target.value)}
              disabled={guardando}
              placeholder="Explicá qué información falta o qué debe corregirse..."
              className="w-full rounded-sm border border-input bg-transparent px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 disabled:opacity-50"
            />
          </div>

          {error && (
            <p role="alert" className="text-sm text-destructive">
              {error}
            </p>
          )}

          <div className="flex justify-end gap-2">
            <Button
              type="button"
              variant="outline"
              disabled={guardando}
              onClick={onCerrar}
            >
              Cancelar
            </Button>

            <Button type="submit" disabled={guardando}>
              {guardando ? 'Guardando...' : 'Confirmar observación'}
            </Button>
          </div>
        </form>
      </SheetContent>
    </Sheet>
  )
}

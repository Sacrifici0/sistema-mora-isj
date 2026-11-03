
import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { actualizarGestion } from '../api/gestiones'
import type { DetalleGestion } from '../types/gestiones'
import { RESULTADOS_GESTION } from '../lib/resultados'

const RESPUESTAS = [
  { valor: 'SIN_RESPUESTA', etiqueta: 'No respondió' },
  { valor: 'PROMESA_PAGO', etiqueta: 'Prometió pagar' },
  { valor: 'PROMESA_CONCURRENCIA', etiqueta: 'Dijo que iba a concurrir' },
  { valor: 'DESCONOCE_DEUDA', etiqueta: 'Indica que la deuda no le corresponde' },
  { valor: 'PAGO_INFORMADO', etiqueta: 'Informa que ya pagó' },
  { valor: 'SOLICITA_INFORMACION', etiqueta: 'Solicita información' },
  { valor: 'RECHAZA_GESTION', etiqueta: 'Rechaza la gestión' },
] as const

type Props = {
  gestion: DetalleGestion
  onCerrar: () => void
  onActualizada: (gestion: DetalleGestion) => void
}

export function EditarGestionPanel({
  gestion,
  onCerrar,
  onActualizada,
}: Props) {
  const [respuesta, setRespuesta] = useState(
    gestion.respuesta ?? 'SIN_RESPUESTA'
  )
  const [resultado, setResultado] = useState(
    gestion.resultado ?? 'PENDIENTE'
  )
  const [descripcion, setDescripcion] = useState(
    gestion.descripcion ?? ''
  )
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const botonCerrarRef = useRef<HTMLButtonElement>(null)
  const guardandoRef = useRef(false)

  useEffect(() => {
    setRespuesta(gestion.respuesta ?? 'SIN_RESPUESTA')
    setResultado(gestion.resultado ?? 'PENDIENTE')
    setDescripcion(gestion.descripcion ?? '')
    setError(null)
  }, [gestion])

  async function guardar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault()

    if (guardandoRef.current ||!['REGISTRADA', 'OBSERVADA'].includes(gestion.estado)) {
      return
    }

    const huboRespuesta =
      respuesta !== '' && respuesta !== 'SIN_RESPUESTA'

    guardandoRef.current = true
    setGuardando(true)
    setError(null)

    try {
      const actualizada = await actualizarGestion(gestion.id, {
        hubo_respuesta: huboRespuesta,
        respuesta: huboRespuesta ? respuesta : null,
        resultado: resultado || null,
        descripcion: descripcion.trim() || null,
      })

      onActualizada(actualizada)
    } catch (e) {
      setError(
        e instanceof Error
          ? e.message
          : 'No se pudo actualizar la gestión.'
      )
    } finally {
      guardandoRef.current = false
      setGuardando(false)
    }
  }

  return (
    <Sheet open onOpenChange={abierto => { if (!abierto && !guardandoRef.current) onCerrar() }}>
      <SheetContent superpuesto className="max-w-lg" aria-describedby={undefined}
        onEscapeKeyDown={evento => { if (guardandoRef.current) evento.preventDefault() }}
        onInteractOutside={evento => { if (guardandoRef.current) evento.preventDefault() }}
        onOpenAutoFocus={evento => { evento.preventDefault(); botonCerrarRef.current?.focus() }}>
        <header className="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
          <div>
            <SheetTitle
              className="text-base font-semibold"
            >
              Editar gestión
            </SheetTitle>

            <p className="mt-1 text-sm text-muted-foreground">
              Gestión #{gestion.id} · Padrón {gestion.deuda.cm ?? 'Sin dato'}
            </p>
          </div>

          <Button
            ref={botonCerrarRef}
            variant="ghost"
            size="icon"
            onClick={onCerrar}
            disabled={guardando}
            aria-label="Cerrar formulario"
          >
            <X className="size-4" aria-hidden />
          </Button>
        </header>

        <form
          onSubmit={guardar}
          className="flex flex-1 flex-col overflow-hidden"
        >
          <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
            <div className="rounded-sm border border-border bg-muted/40 px-3 py-3">
              <p className="text-xs text-muted-foreground">
                Acción registrada
              </p>
              <p className="mt-1 text-sm font-medium">
                {gestion.tipo_accion?.nombre ?? 'Sin dato'}
              </p>
              <p className="mt-1 text-xs text-muted-foreground">
                Canal: {gestion.canal?.nombre ?? 'Sin canal'}
              </p>
            </div>

            <div className="space-y-2">
              <label className="text-sm font-medium">
                Respuesta del contribuyente
              </label>

              <Select
                value={respuesta}
                onValueChange={setRespuesta}
                disabled={guardando}
              >
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Seleccionar respuesta" />
                </SelectTrigger>

                <SelectContent>
                  {RESPUESTAS.map((opcion) => (
                    <SelectItem
                      key={opcion.valor}
                      value={opcion.valor}
                    >
                      {opcion.etiqueta}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>

              <p className="text-xs text-muted-foreground">
                Seleccioná «No respondió» si todavía no se obtuvo
                una respuesta del contribuyente.
              </p>
            </div>

            <div className="space-y-2">
              <label className="text-sm font-medium">
                Resultado final de la gestión
              </label>

              <Select
                value={resultado}
                onValueChange={setResultado}
                disabled={guardando}
              >
                <SelectTrigger className="w-full">
                  <SelectValue placeholder="Seleccionar resultado" />
                </SelectTrigger>

                <SelectContent>
                  {RESULTADOS_GESTION.map((opcion) => (
                    <SelectItem
                      key={opcion.valor}
                      value={opcion.valor}
                    >
                      {opcion.etiqueta}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>

              <p className="text-xs text-muted-foreground">
                Indica qué ocurrió como consecuencia de la gestión.
                Podés actualizarlo mientras esté registrada.
              </p>
            </div>

            <div className="space-y-2">
              <label
                htmlFor="descripcion-editar-gestion"
                className="text-sm font-medium"
              >
                Descripción
              </label>

              <textarea
                id="descripcion-editar-gestion"
                value={descripcion}
                onChange={(evento) =>
                  setDescripcion(evento.target.value)
                }
                maxLength={2000}
                rows={5}
                disabled={guardando}
                placeholder="Describí la gestión realizada..."
                className="w-full rounded-sm border border-input bg-transparent px-3 py-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 disabled:opacity-50"
              />
            </div>

            {error && (
              <p
                role="alert"
                className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"
              >
                {error}
              </p>
            )}
          </div>

          <footer className="flex justify-end gap-2 border-t border-border px-6 py-4">
            <Button
              type="button"
              variant="outline"
              onClick={onCerrar}
              disabled={guardando}
            >
              Cancelar
            </Button>

            <Button
              type="submit"
              disabled={guardando || gestion.estado !== 'REGISTRADA'}
            >
              {guardando ? 'Guardando...' : 'Guardar cambios'}
            </Button>
          </footer>
        </form>
      </SheetContent>
    </Sheet>
  )
}

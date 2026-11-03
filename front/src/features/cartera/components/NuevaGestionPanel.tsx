import { useEffect, useRef, useState, type FormEvent } from 'react'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { api } from '@/shared/api/http'

type AccionDisponible = {
  tipo_accion_id: number
  nombre: string
  descripcion: string | null
  canal: { id: number; nombre: string } | null
  segmento: { nivel: number; nombre: string }
  clasificaciones: { id: number; nombre: string }[]
}

type Disponibilidad = {
  segmentos_mora: { nivel: number; nombre: string }[]
  deuda_id: number
  segmento: {
    id: number
    nombre: string
    nivel: number
  } | null
  acciones: AccionDisponible[]
  message: string | null
}

type Canal = {
  id: number
  nombre: string
}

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
  deudaId: number | null
  onCerrar: () => void
  onRegistrada: () => void
}

export function NuevaGestionPanel({
  deudaId,
  onCerrar,
  onRegistrada,
}: Props) {
  const [disponibilidad, setDisponibilidad] =
    useState<Disponibilidad | null>(null)

  const [canales, setCanales] = useState<Canal[]>([])

  const [cargando, setCargando] = useState(false)
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const [accionSeleccionada, setAccionSeleccionada] = useState('')
  const [canalId, setCanalId] = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [respuesta, setRespuesta] = useState('')

  const botonCerrarRef = useRef<HTMLButtonElement>(null)
  const cerrarRef = useRef(onCerrar)
  const guardandoRef = useRef(false)

  useEffect(() => {
    cerrarRef.current = onCerrar
  }, [onCerrar])

  useEffect(() => {
    if (deudaId === null) return

    let vigente = true

    setDisponibilidad(null)
    setCanales([])
    setAccionSeleccionada('')
    setCanalId('')
    setDescripcion('')
    setRespuesta('')
    setError(null)
    setCargando(true)

    Promise.all([
      api.get<Disponibilidad>(
        `/deudas/${deudaId}/acciones-disponibles`,
      ),
      api.get<Canal[]>('/canales'),
    ])
      .then(([datosDisponibilidad, datosCanales]) => {
        if (!vigente) return

        setDisponibilidad(datosDisponibilidad)
        setCanales(datosCanales)
      })
      .catch((e) => {
        if (!vigente) return

        setError(
          e instanceof Error
            ? e.message
            : 'No se pudieron cargar las acciones y canales.',
        )
      })
      .finally(() => {
        if (vigente) setCargando(false)
      })

    return () => {
      vigente = false
    }
  }, [deudaId])

  useEffect(() => {
    if (deudaId === null) return

    const focoAnterior = document.activeElement as HTMLElement | null

    botonCerrarRef.current?.focus()

    const cerrarConEscape = (evento: KeyboardEvent) => {
      if (evento.key === 'Escape' && !guardandoRef.current) {
        cerrarRef.current()
      }
    }

    document.addEventListener('keydown', cerrarConEscape)

    return () => {
      document.removeEventListener('keydown', cerrarConEscape)
      focoAnterior?.focus()
    }
  }, [deudaId])

  // La selección identifica una configuración concreta de acción y canal.
  // Así evitamos confundir acciones que aparecen más de una vez
  // con diferentes canales permitidos.
  const opcionesAcciones = disponibilidad?.acciones.map((accion, indice) => ({
    ...accion,
    clave: String(indice),
  })) ?? []

  const accion = opcionesAcciones.find(
    (item) => item.clave === accionSeleccionada,
  )

  // Si la configuración exige un canal, se usa ese canal.
  // Si no exige ninguno, se puede elegir entre los canales activos.
  const canalObligatorio = accion?.canal ?? null

  function cambiarAccion(valor: string) {
    setAccionSeleccionada(valor)
    setCanalId('')
    setError(null)
  }

  async function registrar(evento: FormEvent<HTMLFormElement>) {
    evento.preventDefault()

    if (
      deudaId === null ||
      !accion ||
      cargando ||
      guardandoRef.current
    ) {
      return
    }

    const canalSeleccionado = canalObligatorio
      ? canalObligatorio.id
      : canalId && canalId !== 'ninguno'
        ? Number(canalId)
        : null

    if (
      canalSeleccionado !== null &&
      !canales.some((canal) => canal.id === canalSeleccionado)
    ) {
      setError('El canal seleccionado no está disponible.')
      return
    }

    guardandoRef.current = true
    setGuardando(true)
    setError(null)

    try {
      await api.post('/gestiones', {
        deuda_id: deudaId,
        tipo_accion_id: accion.tipo_accion_id,
        canal_id: canalSeleccionado,
        descripcion: descripcion.trim() || null,
        hubo_respuesta:
          respuesta !== '' && respuesta !== 'SIN_RESPUESTA',
        respuesta: respuesta || null,
      })

      onRegistrada()
    } catch (e) {
      setError(
        e instanceof Error
          ? e.message
          : 'No se pudo registrar la gestión.',
      )
    } finally {
      guardandoRef.current = false
      setGuardando(false)
    }
  }

  if (deudaId === null) return null

  return (
    <div className="fixed inset-0 z-50 flex justify-end">
      <div
        aria-hidden
        className="absolute inset-0 bg-[oklch(0.215_0.014_258/0.35)] dark:bg-[oklch(0.10_0.014_258/0.6)]"
        onClick={() => {
          if (!guardandoRef.current) onCerrar()
        }}
      />

      <aside
        role="dialog"
        aria-modal="true"
        aria-labelledby="titulo-nueva-gestion"
        className="relative flex h-full w-full max-w-lg flex-col border-l border-border bg-card text-card-foreground shadow-xl"
      >
        <header className="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
          <div>
            <h2
              id="titulo-nueva-gestion"
              className="text-base font-semibold"
            >
              Registrar gestión
            </h2>

            <p className="mt-1 text-sm text-muted-foreground">
              Deuda #{deudaId}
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
          onSubmit={registrar}
          className="flex flex-1 flex-col overflow-hidden"
        >
          <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
            {cargando ? (
              <p
                role="status"
                className="text-sm text-muted-foreground"
              >
                Cargando acciones y canales disponibles...
              </p>
            ) : disponibilidad ? (
              <>
                <div>
                  <p className="text-xs text-muted-foreground">
                    Segmento de mora
                  </p>

                  <p className="font-medium">
                    {disponibilidad.segmentos_mora.map(segmento => segmento.nombre).join(' · ') || 'Sin segmento'}
                  </p>
                </div>

                {disponibilidad.acciones.length === 0 ? (
                  <p className="text-sm text-muted-foreground">
                    {disponibilidad.message ??
                      'No hay acciones habilitadas para esta deuda.'}
                  </p>
                ) : (
                  <>
                    {/* TIPO DE ACCIÓN */}
                    <div className="space-y-2">
                      <label className="text-sm font-medium">
                        Tipo de acción *
                      </label>

                      <Select
                        value={accionSeleccionada}
                        onValueChange={cambiarAccion}
                        disabled={guardando}
                      >
                        <SelectTrigger className="w-full" aria-label="Acción a registrar">
                          <SelectValue placeholder="Seleccionar acción" />
                        </SelectTrigger>

                        <SelectContent>
                          {opcionesAcciones.map((item) => (
                            <SelectItem
                              key={item.clave}
                              value={item.clave}
                            >
                              {item.nombre}
                              {` · ${item.segmento.nombre}`}
                              {item.canal
                                ? ` — ${item.canal.nombre}`
                                : ''}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>

                      {accion?.descripcion && (
                        <p className="text-xs text-muted-foreground">
                          {accion.descripcion}
                        </p>
                      )}
                      {accion && <p className="text-xs text-muted-foreground">Disponible por {accion.clasificaciones.map(clase => clase.nombre).join(', ') || 'la configuración general'} · {accion.segmento.nombre}.</p>}
                    </div>

                    {/* CANAL */}
                    {accion && (
                      <div className="space-y-2">
                        <label className="text-sm font-medium">
                          Canal utilizado
                        </label>

                        {canalObligatorio ? (
                          <>
                            <div className="rounded-sm border border-input bg-muted/40 px-3 py-2 text-sm">
                              {canalObligatorio.nombre}
                            </div>
                            <p className="text-xs text-muted-foreground">
                              Este canal está definido por la
                              configuración de la acción.
                            </p>
                          </>
                        ) : (
                          <Select
                            value={canalId}
                            onValueChange={setCanalId}
                            disabled={guardando}
                          >
                            <SelectTrigger className="w-full" aria-label="Canal de la gestión">
                              <SelectValue placeholder="Seleccionar canal" />
                            </SelectTrigger>

                            <SelectContent>
                              <SelectItem value="ninguno">
                                Sin canal
                              </SelectItem>

                              {canales.map((canal) => (
                                <SelectItem
                                  key={canal.id}
                                  value={String(canal.id)}
                                >
                                  {canal.nombre}
                                </SelectItem>
                              ))}
                            </SelectContent>
                          </Select>
                        )}
                      </div>
                    )}

                    {/* DESCRIPCIÓN */}
                    <div className="space-y-2">
                      <label
                        htmlFor="descripcion-gestion"
                        className="text-sm font-medium"
                      >
                        Descripción
                      </label>

                      <textarea
                        id="descripcion-gestion"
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

                    {/* RESPUESTA */}
                    <div className="space-y-2">
                      <label className="text-sm font-medium">
                        Respuesta del contribuyente
                      </label>

                      <Select
                        value={respuesta}
                        onValueChange={setRespuesta}
                        disabled={guardando}
                      >
                        <SelectTrigger className="w-full" aria-label="Respuesta del contribuyente">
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
                        Podés dejar la respuesta sin seleccionar
                        si todavía estás realizando la gestión.
                      </p>
                    </div>
                  </>
                )}
              </>
            ) : null}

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
              disabled={
                guardando ||
                cargando ||
                !accion ||
                !disponibilidad
              }
            >
              {guardando
                ? 'Registrando...'
                : 'Registrar gestión'}
            </Button>
          </footer>
        </form>
      </aside>
    </div>
  )
}

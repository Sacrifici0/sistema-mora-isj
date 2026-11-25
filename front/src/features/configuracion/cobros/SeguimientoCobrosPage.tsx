
import {
  useEffect,
  useRef,
  useState,
  type FormEvent,
} from 'react'

import { toast } from 'sonner'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'

import { ApiError } from '@/shared/api/http'

import {
  obtenerConfiguracionSeguimiento,
  actualizarConfiguracionSeguimiento,
  type ConfiguracionSeguimientoCobros,
  type UnidadSeguimiento,
} from './api'

const maximos: Record<UnidadSeguimiento, number> = {
  dias: 365,
  semanas: 52,
  meses: 12,
}

function describirPeriodo(
  cantidad: number,
  unidad: UnidadSeguimiento
): string {
  const nombres = {
    dias: ['día', 'días'],
    semanas: ['semana', 'semanas'],
    meses: ['mes', 'meses'],
  }

  return `${cantidad} ${
    nombres[unidad][cantidad === 1 ? 0 : 1]
  }`
}

type ResultadoCarga = {
  intento: number
  datos?: ConfiguracionSeguimientoCobros
  error?: string
}

export function SeguimientoCobrosPage() {
  const [intento, setIntento] = useState(0)

  const [resultado, setResultado] =
    useState<ResultadoCarga | null>(null)

  useEffect(() => {
    const controlador = new AbortController()

    obtenerConfiguracionSeguimiento(controlador.signal)
      .then(datos => {
        if (!controlador.signal.aborted) {
          setResultado({ intento, datos })
        }
      })
      .catch((e: unknown) => {
        if (controlador.signal.aborted) return

        setResultado({
          intento,
          error:
            e instanceof Error
              ? e.message
              : 'No se pudo cargar la configuración.',
        })
      })

    return () => controlador.abort()
  }, [intento])

  const vigente =
    resultado?.intento === intento
      ? resultado
      : null

  return (
    <section className="space-y-6">
      <div className="space-y-1">
        <h2 className="text-xl font-semibold">
          Seguimiento de cobros
        </h2>

        <p className="text-sm text-muted-foreground">
          Configurá el período durante el cual se
          consultarán los cobros posteriores a una
          gestión de morosidad.
        </p>
      </div>

      {!vigente ? (
        <p className="text-sm text-muted-foreground">
          Cargando configuración...
        </p>
      ) : vigente.error ? (
        <div className="space-y-3">
          <p
            role="alert"
            className="text-sm text-destructive"
          >
            {vigente.error}
          </p>

          <Button
            variant="outline"
            onClick={() => setIntento(v => v + 1)}
          >
            Reintentar
          </Button>
        </div>
      ) : vigente.datos ? (
        <EditorSeguimiento
          key={intento}
          inicial={vigente.datos}
          onActualizar={() => setIntento(v => v + 1)}
        />
      ) : null}
    </section>
  )
}

type EditorProps = {
  inicial: ConfiguracionSeguimientoCobros
  onActualizar: () => void
}

function EditorSeguimiento({
  inicial,
  onActualizar,
}: EditorProps) {
  const [guardada, setGuardada] = useState(inicial)

  const [cantidad, setCantidad] = useState(
    String(inicial.cantidad)
  )

  const [unidad, setUnidad] =
    useState<UnidadSeguimiento>(inicial.unidad)

  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [conflicto, setConflicto] = useState(false)

  const ocupado = useRef(false)

  const cantidadNumerica = Number(cantidad)

  const valido =
    cantidad.trim() !== '' &&
    Number.isInteger(cantidadNumerica) &&
    cantidadNumerica >= 1 &&
    cantidadNumerica <= maximos[unidad]

  const cambios =
    cantidadNumerica !== guardada.cantidad ||
    unidad !== guardada.unidad

  async function guardar(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()

    if (
      ocupado.current ||
      !valido ||
      !cambios ||
      conflicto
    ) {
      return
    }

    ocupado.current = true
    setGuardando(true)
    setError(null)

    try {
      const actualizada =
        await actualizarConfiguracionSeguimiento({
          cantidad: cantidadNumerica,
          unidad,
          version: guardada.version,
        })

      setGuardada(actualizada)
      setCantidad(String(actualizada.cantidad))
      setUnidad(actualizada.unidad)

      toast.success(
        'Configuración actualizada correctamente.'
      )
    } catch (e: unknown) {
      if (e instanceof ApiError) {
        setError(
          Object.values(e.errors).flat().join(' ') ||
            e.message
        )

        if (e.status === 409) {
          setConflicto(true)
        }
      } else {
        setError(
          'No se pudo guardar la configuración.'
        )
      }
    } finally {
      ocupado.current = false
      setGuardando(false)
    }
  }

  function restablecer() {
    setCantidad('1')
    setUnidad('meses')
    setError(null)
  }

  return (
    <div className="grid gap-6 lg:grid-cols-3">
      <form
        onSubmit={guardar}
        className="space-y-5 rounded-lg border p-5
                   lg:col-span-2"
      >
        <div className="space-y-1">
          <h3 className="font-semibold">
            Período de seguimiento
          </h3>

          <p className="text-sm text-muted-foreground">
            Definí la duración del seguimiento desde
            la fecha en que se registra cada gestión.
          </p>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-2">
            <Label htmlFor="cantidad-seguimiento">
              Cantidad
            </Label>

            <Input
              id="cantidad-seguimiento"
              type="number"
              min={1}
              max={maximos[unidad]}
              step={1}
              value={cantidad}
              disabled={guardando || conflicto}
              onChange={e =>
                setCantidad(e.target.value)
              }
              required
            />
          </div>

          <div className="space-y-2">
            <Label htmlFor="unidad-seguimiento">
              Unidad de tiempo
            </Label>

            <Select
              value={unidad}
              disabled={guardando || conflicto}
              onValueChange={valor =>
                setUnidad(valor as UnidadSeguimiento)
              }
            >
              <SelectTrigger id="unidad-seguimiento">
                <SelectValue />
              </SelectTrigger>

              <SelectContent>
                <SelectItem value="dias">
                  Días
                </SelectItem>

                <SelectItem value="semanas">
                  Semanas
                </SelectItem>

                <SelectItem value="meses">
                  Meses
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
        </div>

        <p className="text-xs text-muted-foreground">
          La cantidad debe estar entre 1 y{' '}
          {maximos[unidad]}.
        </p>

        {valido && (
          <div className="rounded-md border p-3 text-sm">
            El período seleccionado es de{' '}
            <strong>
              {describirPeriodo(
                cantidadNumerica,
                unidad
              )}
            </strong>{' '}
            desde la fecha de cada gestión.
          </div>
        )}

        {!valido && (
          <p
            role="alert"
            className="text-sm text-destructive"
          >
            Ingresá una cantidad válida para la
            unidad seleccionada.
          </p>
        )}

        {error && (
          <div
            role="alert"
            className="rounded-md border
                       border-destructive/30 p-3
                       text-sm text-destructive"
          >
            {error}
          </div>
        )}

        <div className="flex flex-wrap gap-2">
          <Button
            type="submit"
            disabled={
              guardando ||
              !valido ||
              !cambios ||
              conflicto
            }
          >
            {guardando
              ? 'Guardando...'
              : 'Guardar cambios'}
          </Button>

          <Button
            type="button"
            variant="outline"
            disabled={
              guardando ||
              conflicto ||
              (cantidadNumerica === 1 &&
                unidad === 'meses')
            }
            onClick={restablecer}
          >
            Restablecer predeterminado
          </Button>

          {conflicto && (
            <Button
              type="button"
              variant="outline"
              onClick={onActualizar}
            >
              Actualizar configuración
            </Button>
          )}
        </div>

        <p className="text-xs text-muted-foreground">
          Las modificaciones se aplican al guardar
          y quedan registradas en auditoría.
        </p>
      </form>

      <aside className="space-y-4 rounded-lg border p-5">
        <h3 className="font-semibold">
          Configuración vigente
        </h3>

        <div>
          <p className="text-2xl font-semibold">
            {describirPeriodo(
              guardada.cantidad,
              guardada.unidad
            )}
          </p>

          <p className="text-sm text-muted-foreground">
            Período aplicado actualmente.
          </p>
        </div>

        <div className="space-y-1 border-t pt-4">
          <p className="text-sm font-medium">
            Valor predeterminado
          </p>

          <p className="text-sm text-muted-foreground">
            1 mes
          </p>
        </div>

        {guardada.actualizada_en && (
          <div className="space-y-1 border-t pt-4">
            <p className="text-sm font-medium">
              Última actualización
            </p>

            <p className="text-sm text-muted-foreground">
              {new Intl.DateTimeFormat('es-UY', {
                dateStyle: 'short',
                timeStyle: 'short',
                timeZone: 'America/Montevideo',
              }).format(
                new Date(guardada.actualizada_en)
              )}
            </p>
          </div>
        )}

        <p className="border-t pt-4 text-xs
                      text-muted-foreground">
          La configuración vigente se utiliza en las
          nuevas consultas de cobros, incluso para
          gestiones registradas anteriormente.
          No se consultan fechas futuras.
        </p>
      </aside>
    </div>
  )
}

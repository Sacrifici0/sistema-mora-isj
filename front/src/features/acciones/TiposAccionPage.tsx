import { useEffect, useState, type FormEvent } from 'react'
import { Check, CircleNotch, Plus } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { ApiError } from '@/shared/api/http'
import type { CatalogosTipoAccion, DatosTipoAccion, TipoAccion } from './types/tipoAccion'
import {
  actualizarTipoAccion,
  crearTipoAccion,
  listarTiposAccion,
  obtenerCatalogos,
} from './api/tiposAccion'
import { FilaTipoAccion } from './components/FilaTipoAccion'

const mensajeDeError = (e: unknown) =>
  e instanceof Error ? e.message : 'No se pudo completar la operación.'

type FormularioTipoProps = {
  tipo: TipoAccion | null
  onGuardado: (t: TipoAccion) => void
  onCancelar: () => void
}

function FormularioTipo({ tipo, onGuardado, onCancelar }: FormularioTipoProps) {
  const [nombre, setNombre] = useState(tipo?.nombre ?? '')
  const [descripcion, setDescripcion] = useState(tipo?.descripcion ?? '')
  const [guardando, setGuardando] = useState(false)
  const [errores, setErrores] = useState<Record<string, string[]>>({})

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault()
    if (guardando) return
    setGuardando(true)
    setErrores({})
    const datos: DatosTipoAccion = {
      nombre: nombre.trim(),
      descripcion: descripcion.trim() || null,
    }
    try {
      const resultado = tipo
        ? await actualizarTipoAccion(tipo.id, datos)
        : await crearTipoAccion(datos)
      toast.success(tipo ? 'Tipo de acción actualizado.' : 'Tipo de acción agregado.')
      if (!tipo) {
        setNombre('')
        setDescripcion('')
      }
      setErrores({})
      onGuardado(resultado)
    } catch (e: unknown) {
      if (e instanceof ApiError && e.status === 422) {
        setErrores(e.errors)
      } else {
        toast.error(mensajeDeError(e))
      }
    } finally {
      setGuardando(false)
    }
  }

  return (
    <form onSubmit={handleSubmit} className="rounded-sm border border-border bg-card p-4">
      {tipo && (
        <p className="mb-3 text-sm font-medium">
          Editando «{tipo.nombre}»
        </p>
      )}
      <div className="grid gap-x-3 gap-y-1.5 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)_auto] md:grid-rows-[auto_auto_auto]">
        <div className="grid gap-1.5 md:row-span-3 md:grid-rows-subgrid">
          <Label htmlFor="tipo-nombre">Nombre</Label>
          <Input
            id="tipo-nombre"
            value={nombre}
            onChange={(e) => setNombre(e.target.value)}
            maxLength={120}
            required
            className="rounded-sm"
            aria-invalid={!!errores.nombre}
            aria-describedby={errores.nombre ? 'error-nombre' : undefined}
          />
          <p id="error-nombre" className="text-xs text-destructive empty:hidden">
            {errores.nombre?.[0]}
          </p>
        </div>
        <div className="mt-2 grid gap-1.5 md:row-span-3 md:mt-0 md:grid-rows-subgrid">
          <Label htmlFor="tipo-descripcion">Descripción (opcional)</Label>
          <Input
            id="tipo-descripcion"
            value={descripcion}
            onChange={(e) => setDescripcion(e.target.value)}
            maxLength={500}
            className="rounded-sm"
            aria-invalid={!!errores.descripcion}
            aria-describedby={errores.descripcion ? 'error-descripcion' : undefined}
          />
          <p id="error-descripcion" className="text-xs text-destructive empty:hidden">
            {errores.descripcion?.[0]}
          </p>
        </div>
        <div className="mt-2 flex gap-2 md:col-start-3 md:row-start-2 md:mt-0">
          <Button
            type="submit"
            className="h-8 rounded-sm"
            disabled={guardando || nombre.trim() === ''}
            aria-busy={guardando}
          >
            {guardando ? (
              <CircleNotch className="size-4 animate-spin motion-reduce:animate-none" aria-hidden />
            ) : tipo ? (
              <Check className="size-4" aria-hidden />
            ) : (
              <Plus className="size-4" aria-hidden />
            )}
            {guardando ? 'Guardando…' : tipo ? 'Guardar cambios' : 'Agregar'}
          </Button>
          {tipo && (
            <Button type="button" variant="ghost" className="h-8 rounded-sm" onClick={onCancelar}>
              Cancelar
            </Button>
          )}
        </div>
      </div>
    </form>
  )
}

export function TiposAccionPage() {
  const [tipos, setTipos] = useState<TipoAccion[]>([])
  const [catalogos, setCatalogos] = useState<CatalogosTipoAccion | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [editando, setEditando] = useState<TipoAccion | null>(null)
  const [intento, setIntento] = useState(0)

  useEffect(() => {
    const controlador = new AbortController()
    Promise.all([listarTiposAccion(controlador.signal), obtenerCatalogos(controlador.signal)])
      .then(([tipos, catalogos]) => {
        if (controlador.signal.aborted) return
        setTipos(tipos)
        setCatalogos(catalogos)
        setError(undefined)
      })
      .catch((e: unknown) => {
        if (controlador.signal.aborted) return
        setError(mensajeDeError(e))
      })
      .finally(() => {
        if (!controlador.signal.aborted) setCargando(false)
      })

    return () => controlador.abort()
  }, [intento])

  const recargar = () => {
    setCargando(true)
    setError(undefined)
    setIntento((n) => n + 1)
  }

  const reemplazar = (tipo: TipoAccion) => {
    setTipos((prev) => {
      const index = prev.findIndex((t) => t.id === tipo.id)
      if (index !== -1) {
        const nuevos = [...prev]
        nuevos[index] = tipo
        return nuevos
      } else {
        return [...prev, tipo]
      }
    })
  }

  const segmentos = catalogos?.segmentos ?? []

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-lg font-semibold">Tipos de acción</h2>
      </div>

      {error && (
        <div role="alert" className="flex items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          <span>{error}</span>
          <Button variant="secondary" size="sm" onClick={recargar}>
            Reintentar
          </Button>
        </div>
      )}

      <FormularioTipo
        key={editando?.id ?? 'nuevo'}
        tipo={editando}
        onGuardado={(t) => {
          reemplazar(t)
          setEditando(null)
        }}
        onCancelar={() => setEditando(null)}
      />

      <div className="max-h-[calc(100svh-15rem)] overflow-auto rounded-sm border border-border bg-card">
        <table className="w-full border-collapse text-sm">
          <thead>
            <tr className="sticky top-0 z-10 border-b border-border bg-card">
              <th scope="col" className="px-3 py-2.5 text-left text-xs font-medium text-muted-foreground">
                Tipo de acción
              </th>
              {segmentos.map((segmento) => (
                <th key={segmento.id} scope="col" className="px-3 py-2.5 text-center text-xs font-medium text-muted-foreground">
                  <div>{segmento.nombre}</div>
                  <div className="text-xs text-muted-foreground">
                    {segmento.dia_hasta !== null
                      ? `${segmento.dia_desde} a ${segmento.dia_hasta} días`
                      : `${segmento.dia_desde} días o más`}
                  </div>
                </th>
              ))}
              <th scope="col" className="px-3 py-2.5 text-left text-xs font-medium text-muted-foreground">
                Estado
              </th>
              <th scope="col" className="px-3 py-2.5 text-right text-xs font-medium text-muted-foreground sr-only">
                Acciones
              </th>
            </tr>
          </thead>
          <tbody>
            {cargando &&
              Array.from({ length: 4 }).map((_, i) => (
                <tr key={i} className="border-b border-border last:border-b-0">
                  <td colSpan={segmentos.length + 3} className="px-3 py-2.5">
                    <Skeleton className="h-3.5 w-full" />
                  </td>
                </tr>
              ))}

            {!cargando && !error && !tipos.length && (
              <tr>
                <td colSpan={segmentos.length + 3} className="px-3 py-10 text-center text-muted-foreground">
                  Todavía no hay tipos de acción cargados.
                </td>
              </tr>
            )}

            {!cargando &&
              tipos.map((tipo) => (
                <FilaTipoAccion
                  key={tipo.id}
                  tipo={tipo}
                  segmentos={segmentos}
                  canales={catalogos?.canales ?? []}
                  onEditar={() => setEditando(tipo)}
                  onActualizado={reemplazar}
                />
              ))}
          </tbody>
        </table>
      </div>
    </div>
  )
}

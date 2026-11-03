import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { Check, CircleNotch, Plus, X } from '@phosphor-icons/react'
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
  const nombreRef = useRef<HTMLInputElement>(null)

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
    <Sheet open onOpenChange={abierto => { if (!abierto) onCancelar() }}>
      <SheetContent asChild className="max-w-md" aria-describedby={undefined}
        onOpenAutoFocus={evento => { evento.preventDefault(); nombreRef.current?.focus() }}>
      <form
        onSubmit={handleSubmit}
      >
        <header className="flex items-center justify-between gap-4 border-b border-border px-6 py-4">
          <div className="min-w-0">
            <SheetTitle className="text-base font-semibold">
              {tipo ? 'Editar tipo de acción' : 'Nuevo tipo de acción'}
            </SheetTitle>
            {tipo && <p className="mt-0.5 truncate text-sm text-muted-foreground">{tipo.nombre}</p>}
          </div>
          <Button type="button" variant="ghost" size="icon" onClick={onCancelar} aria-label="Cerrar">
            <X className="size-4" aria-hidden />
          </Button>
        </header>

        <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
          <div className="grid gap-1.5">
            <Label htmlFor="tipo-nombre">Nombre</Label>
            <Input
              id="tipo-nombre"
              value={nombre}
              onChange={(e) => setNombre(e.target.value)}
              maxLength={120}
              required
              ref={nombreRef}
              className="rounded-sm"
              aria-invalid={!!errores.nombre}
              aria-describedby={errores.nombre ? 'error-nombre' : undefined}
            />
            {errores.nombre && (
              <p id="error-nombre" className="text-xs text-destructive">
                {errores.nombre[0]}
              </p>
            )}
          </div>

          <div className="grid gap-1.5">
            <Label htmlFor="tipo-descripcion">Descripción (opcional)</Label>
            <textarea
              id="tipo-descripcion"
              value={descripcion}
              onChange={(e) => setDescripcion(e.target.value)}
              maxLength={500}
              rows={3}
              className="w-full resize-y rounded-sm border border-border-strong bg-transparent px-2.5 py-1.5 text-sm outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30"
              aria-invalid={!!errores.descripcion}
              aria-describedby={errores.descripcion ? 'error-descripcion' : undefined}
            />
            {errores.descripcion && (
              <p id="error-descripcion" className="text-xs text-destructive">
                {errores.descripcion[0]}
              </p>
            )}
          </div>
        </div>

        <footer className="flex justify-end gap-2 border-t border-border px-6 py-4">
          <Button type="button" variant="ghost" className="h-8 rounded-sm" onClick={onCancelar}>
            Cancelar
          </Button>
          <Button
            type="submit"
            className="h-8 gap-1.5 rounded-sm leading-none"
            disabled={guardando || nombre.trim() === ''}
            aria-busy={guardando}
          >
            {guardando ? (
              <CircleNotch className="size-3.5 animate-spin motion-reduce:animate-none" aria-hidden />
            ) : tipo ? (
              <Check className="size-3.5" aria-hidden />
            ) : (
              <Plus className="size-3.5" aria-hidden />
            )}
            {guardando ? 'Guardando…' : tipo ? 'Guardar cambios' : 'Agregar'}
          </Button>
        </footer>
      </form>
      </SheetContent>
    </Sheet>
  )
}

export function TiposAccionPage() {
  const [tipos, setTipos] = useState<TipoAccion[]>([])
  const [catalogos, setCatalogos] = useState<CatalogosTipoAccion | null>(null)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  // null: cerrado; 'nuevo': alta; un tipo: edición.
  const [formulario, setFormulario] = useState<TipoAccion | 'nuevo' | null>(null)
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
  // Los eliminados van al final, también cuando se eliminan o restauran sin recargar.
  const tiposOrdenados = [...tipos].sort(
    (a, b) =>
      Number(a.estado === 'inactivo') - Number(b.estado === 'inactivo') ||
      a.nombre.localeCompare(b.nombre, 'es'),
  )

  return (
    <div className="space-y-6">
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-lg font-semibold">Tipos de acción</h2>
        <Button className="h-8 gap-1.5 rounded-sm leading-none" onClick={() => setFormulario('nuevo')}>
          <Plus className="size-3.5" aria-hidden />
          Nuevo tipo
        </Button>
      </div>

      {error && (
        <div role="alert" className="flex items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          <span>{error}</span>
          <Button variant="secondary" size="sm" onClick={recargar}>
            Reintentar
          </Button>
        </div>
      )}

      <PresenciaPanel>{formulario !== null && (
        <FormularioTipo
          key={formulario === 'nuevo' ? 'nuevo' : formulario.id}
          tipo={formulario === 'nuevo' ? null : formulario}
          onGuardado={(t) => {
            reemplazar(t)
            setFormulario(null)
          }}
          onCancelar={() => setFormulario(null)}
        />
      )}</PresenciaPanel>

      <p className="text-sm text-muted-foreground">Las columnas corresponden a las referencias generales vigentes de cada segmento. Las configuraciones anteriores y los canales inactivos se conservan al guardar.</p>
      {cargando ? <div role="status" aria-label="Cargando tipos de acción" className="w-full min-w-0 overflow-hidden border-y border-border bg-card">
        <span className="sr-only">Cargando tipos de acción…</span>
        <div aria-hidden="true">
          <div className="border-b border-border px-3 py-3">
            <Skeleton className="h-4 w-32 max-w-full motion-reduce:animate-none" />
          </div>
          {Array.from({ length: 4 }).map((_, i) => <div key={i} className="border-b border-border px-3 py-2.5 last:border-b-0">
            <Skeleton className="h-3.5 w-full motion-reduce:animate-none" />
          </div>)}
        </div>
      </div> : <div className="max-h-[calc(100svh-15rem)] overflow-auto border-y border-border bg-card">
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
                    Días según la clasificación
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
            {!error && !tipos.length && (
              <tr>
                <td colSpan={segmentos.length + 3} className="px-3 py-10 text-center text-muted-foreground">
                  Todavía no hay tipos de acción cargados.
                </td>
              </tr>
            )}

            {tiposOrdenados.map((tipo) => (
                <FilaTipoAccion
                  key={tipo.id}
                  tipo={tipo}
                  segmentos={segmentos}
                  canales={catalogos?.canales ?? []}
                  onEditar={() => setFormulario(tipo)}
                  onActualizado={reemplazar}
                />
              ))}
          </tbody>
        </table>
      </div>}
    </div>
  )
}

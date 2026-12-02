import { useEffect, useState } from 'react'
import { ArrowClockwise, CircleNotch, FloppyDisk, PencilSimple, Plus, Power, X } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { CajaResultados, EstadoResultados } from '@/shared/ui/BarraFiltros'
import { api, ApiError } from '@/shared/api/http'
import { SkeletonConfiguracion } from '../SkeletonConfiguracion'

type Canal = { id: number; nombre: string; activo: boolean }
const ruta = '/configuracion/canales'
const mensaje = (e: unknown) => e instanceof ApiError ? Object.values(e.errors).flat()[0] ?? e.message : 'No se pudo conectar. Volvé a intentarlo.'

export function CanalesPage() {
  const [canales, setCanales] = useState<Canal[] | null>(null)
  const [intento, setIntento] = useState(0)
  const [falloCarga, setFalloCarga] = useState('')
  const [editor, setEditor] = useState<Canal | 'nuevo' | null>(null)
  const [nombre, setNombre] = useState('')
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState<number | 'formulario' | null>(null)

  useEffect(() => {
    const controller = new AbortController()
    api.get<Canal[]>(ruta, { signal: controller.signal }).then(setCanales).catch(e => {
      if (!controller.signal.aborted) setFalloCarga(mensaje(e))
    })
    return () => controller.abort()
  }, [intento])

  function abrir(canal: Canal | 'nuevo') {
    setEditor(canal)
    setNombre(canal === 'nuevo' ? '' : canal.nombre)
    setError('')
  }

  async function guardar(canal: Canal | null, datos: { nombre: string } | { activo: boolean }) {
    const cambioEstado = 'activo' in datos
    setOcupado(cambioEstado && canal ? canal.id : 'formulario')
    setError('')
    try {
      const actualizado = canal ? await api.patch<Canal>(`${ruta}/${canal.id}`, datos) : await api.post<Canal>(ruta, datos)
      setCanales(lista => [...(lista ?? []).filter(c => c.id !== actualizado.id), actualizado].sort((a, b) => a.nombre.localeCompare(b.nombre, 'es')))
      setEditor(null)
      toast.success(cambioEstado ? (actualizado.activo ? 'Canal activado.' : 'Canal desactivado.') : 'Canal guardado.')
    } catch (e) {
      setError(mensaje(e))
    } finally {
      setOcupado(null)
    }
  }

  function cerrar() {
    if (ocupado !== null) return
    setEditor(null)
    setError('')
  }

  return <section className="space-y-6">
    <header className="flex flex-wrap items-center justify-between gap-3">
      <h2 className="text-lg font-semibold">Canales</h2>
      <Button disabled={!canales || ocupado !== null} onClick={() => abrir('nuevo')}><Plus aria-hidden />Nuevo canal</Button>
    </header>
    <PresenciaPanel>{editor !== null && <Sheet open onOpenChange={abierto => { if (!abierto) cerrar() }}>
      <SheetContent centrado asChild aria-describedby={undefined}>
        <form onSubmit={e => {
          e.preventDefault()
          if (ocupado === null) void guardar(editor === 'nuevo' ? null : editor, { nombre: nombre.trim() })
        }}>
          <header className="border-b border-border px-6 py-4"><SheetTitle>{editor === 'nuevo' ? 'Nuevo canal' : 'Editar canal'}</SheetTitle></header>
          <div className="grid gap-1.5 px-6 py-5"><Label htmlFor="nombre-canal">Nombre</Label>
            <Input id="nombre-canal" required maxLength={255} value={nombre} disabled={ocupado !== null} aria-describedby={error ? 'error-canal' : undefined} onChange={e => setNombre(e.target.value)} />
            {error && <p id="error-canal" role="alert" className="text-sm text-destructive">{error}</p>}
          </div>
          <footer className="flex justify-end gap-2 border-t border-border px-6 py-4">
            <Button type="button" variant="ghost" disabled={ocupado !== null} onClick={cerrar}><X aria-hidden />Cancelar</Button>
            <Button type="submit" disabled={!nombre.trim() || ocupado !== null}>{ocupado === 'formulario' ? <CircleNotch aria-hidden className="animate-spin" /> : <FloppyDisk aria-hidden />}{ocupado === 'formulario' ? 'Guardando…' : editor === 'nuevo' ? 'Crear canal' : 'Guardar cambios'}</Button>
          </footer>
        </form>
      </SheetContent>
    </Sheet>}</PresenciaPanel>
    {editor === null && error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    {falloCarga ? <div role="alert" className="space-y-2"><p>{falloCarga}</p><Button variant="outline" onClick={() => { setFalloCarga(''); setIntento(i => i + 1) }}><ArrowClockwise aria-hidden />Reintentar</Button></div>
      : !canales ? <SkeletonConfiguracion mensaje="Cargando canales…" columnas={3} />
      : <CajaResultados etiqueta="Canales" estado={<EstadoResultados cargando={false} total={canales.length} singular="canal" plural="canales" />}>
        <div className="overflow-x-auto"><table className="w-full border-collapse text-sm" aria-label="Canales de gestión">
        <thead className="tabla-encabezado"><tr><th scope="col" className="px-3 py-2.5 text-left">Nombre</th><th scope="col" className="px-3 py-2.5 text-left">Estado</th><th scope="col"><span className="sr-only">Acciones</span></th></tr></thead>
        <tbody>{!canales.length && <tr><td colSpan={3} className="px-3 py-10 text-center text-muted-foreground">Todavía no hay canales. Agregá el primero para usarlo en una gestión.</td></tr>}
        {canales.map(c => <tr key={c.id} className="border-b border-border last:border-b-0"><td className="px-3 py-2.5 font-medium">{c.nombre}</td><td className="px-3 py-2.5"><Badge variant={c.activo ? 'exito' : 'peligro'}>{c.activo ? 'Activo' : 'Inactivo'}</Badge></td><td className="px-3 py-2.5">
          <div className="flex justify-end gap-1">
            <Button size="sm" variant="outline" aria-label={`${c.activo ? 'Desactivar' : 'Activar'} ${c.nombre}`} disabled={editor !== null || ocupado !== null} onClick={() => void guardar(c, { activo: !c.activo })}>
              {ocupado === c.id ? <CircleNotch aria-hidden className="animate-spin" /> : <Power aria-hidden />}{c.activo ? 'Desactivar' : 'Activar'}
            </Button>
            <Button size="sm" variant="outline" aria-label={`Editar ${c.nombre}`} disabled={ocupado !== null} onClick={() => abrir(c)}><PencilSimple aria-hidden />Editar</Button>
          </div></td></tr>)}</tbody></table></div></CajaResultados>}
  </section>
}

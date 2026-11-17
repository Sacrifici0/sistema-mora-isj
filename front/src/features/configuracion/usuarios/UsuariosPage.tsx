import { useEffect, useState, type FormEvent } from 'react'
import { ArrowClockwise, ArrowCounterClockwise, CaretDown, DotsThree, Key, MagnifyingGlass, PencilSimple, Plus, Prohibit } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { useAuth } from '@/shared/auth/useAuth'
import { etiquetaRol } from '@/shared/lib/etiquetas'
import { formatearFechaHora } from '@/shared/lib/formato'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { cn } from '@/shared/lib/utils'
import { Paginacion } from '@/shared/ui/Paginacion'
import { listarRoles, listarUsuarios, type FiltrosUsuarios, type ListadoUsuarios, type RolUsuario } from './api'
import { EditorUsuario, type SeleccionUsuario } from './EditorUsuario'
import { SkeletonConfiguracion } from '../SkeletonConfiguracion'

const DEFECTOS: FiltrosUsuarios = { q: '', estado: '', rol_id: '', page: 1 }

export function UsuariosPage() {
  const { usuario } = useAuth()
  const [filtros, actualizar] = useEstadoUrl(DEFECTOS)
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ clave: string; listado?: ListadoUsuarios; error?: string }>()
  const [roles, setRoles] = useState<RolUsuario[]>([])
  const [editor, setEditor] = useState<SeleccionUsuario | null>(null)
  const clave = JSON.stringify([filtros, intento])
  const vigente = resultado?.clave === clave
  const cargando = !vigente
  const listado = vigente ? resultado.listado : undefined
  const error = vigente ? resultado.error : undefined
  useEffect(() => {
    const controlador = new AbortController()
    Promise.all([listarUsuarios(filtros, controlador.signal), listarRoles(controlador.signal)])
      .then(([listado, roles]) => {
        if (controlador.signal.aborted) return
        setRoles(roles)
        if (filtros.page > listado.meta.last_page) { actualizar({ page: listado.meta.last_page }); return }
        setResultado({ clave, listado })
      }).catch(e => { if (!controlador.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudieron cargar los usuarios.' }) })
    return () => controlador.abort()
  }, [filtros, clave, actualizar])
  function buscar(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    actualizar({ q: String(new FormData(e.currentTarget).get('q') ?? '').trim() })
  }
  return <section className="space-y-4" aria-labelledby="titulo-usuarios">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <h2 id="titulo-usuarios" className="text-lg font-semibold">Usuarios</h2>
      <Button id="nuevo-usuario" className="h-8 gap-1.5 rounded-sm" onClick={() => setEditor({ modo: 'nuevo' })}><Plus className="size-3.5" aria-hidden />Nuevo usuario</Button>
    </div>
    <div className="flex flex-wrap items-center gap-2">
      {/* key: si la URL cambia (Atrás), el campo muestra la búsqueda vigente. */}
      <form key={filtros.q} onSubmit={buscar} role="search" className="flex items-center gap-2">
        <div className="relative">
          <MagnifyingGlass className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
          <Input name="q" defaultValue={filtros.q} maxLength={255} placeholder="Nombre o correo" aria-label="Buscar usuarios" className="h-8 w-64 rounded-sm pl-8" />
        </div>
        <Button type="submit" size="sm" variant="secondary" className="h-8 rounded-sm">Buscar</Button>
      </form>
      <FiltrosUsuariosMenu filtros={filtros} roles={roles} onAplicar={actualizar} />
    </div>
    {error && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
      <span>{error}</span>
      <Button variant="secondary" className="h-8 gap-1.5 rounded-sm" onClick={() => setIntento(n => n + 1)}><ArrowClockwise className="size-3.5" aria-hidden />Reintentar</Button>
    </div>}
    {cargando ? <SkeletonConfiguracion mensaje="Cargando usuarios…" columnas={5} /> : <div className="overflow-x-auto border-y border-border">
      <table className="w-full text-left text-sm">
        <caption className="sr-only">Usuarios, roles, estado y acciones de administración</caption>
        <thead className="tabla-encabezado"><tr>
          {['Usuario', 'Roles', 'Estado', 'Último acceso'].map(texto => <th scope="col" key={texto} className="whitespace-nowrap px-3 py-2.5">{texto}</th>)}
          <th scope="col" className="px-3 py-2.5"><span className="sr-only">Acciones</span></th>
        </tr></thead>
        <tbody>
          {listado?.data.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-muted-foreground">No hay usuarios que coincidan con los filtros.</td></tr>}
          {listado?.data.map(cuenta => {
            const propia = cuenta.id === usuario?.id
            const activa = cuenta.estado === 'activo'
            return <tr key={cuenta.id} className="border-t border-border align-top">
              <th scope="row" className="px-3 py-2.5 font-medium"><span className="block">{cuenta.nombre}{propia && ' (vos)'}</span><span className="block break-all text-xs font-normal text-muted-foreground">{cuenta.email}</span></th>
              <td className="px-3 py-2.5">{cuenta.roles.map(rol => etiquetaRol(rol.nombre)).join(', ')}</td>
              <td className="px-3 py-2.5">
                <Badge variant={activa ? 'exito' : 'peligro'}>{activa ? 'Activo' : 'Inactivo'}</Badge>
                {cuenta.debe_cambiar_password && <Badge variant="advertencia" className="mt-1 flex">Cambio de contraseña pendiente</Badge>}
              </td>
              <td className="whitespace-nowrap px-3 py-2.5 tabular-nums">{cuenta.ultimo_acceso ? formatearFechaHora(cuenta.ultimo_acceso) : 'Sin ingresos'}</td>
              <td className="px-3 py-2.5 text-right">
                {/* modal={false}: el Sheet que se abre desde el menú recibe el foco sin conflictos. */}
                <DropdownMenu modal={false}>
                  <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon" className="size-8 rounded-sm" aria-label={`Acciones para ${cuenta.nombre}`}><DotsThree className="size-4" weight="bold" aria-hidden /></Button>
                  </DropdownMenuTrigger>
                  <DropdownMenuContent align="end" className="rounded-sm">
                    <DropdownMenuItem onSelect={() => setEditor({ modo: 'editar', id: cuenta.id })}><PencilSimple aria-hidden />Editar</DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => setEditor({ modo: 'password', id: cuenta.id })}><Key aria-hidden />Restablecer contraseña</DropdownMenuItem>
                    {activa
                      ? <DropdownMenuItem variant="destructive" disabled={propia} onSelect={() => setEditor({ modo: 'estado', id: cuenta.id })}>
                        <Prohibit aria-hidden />{propia ? 'No podés desactivar tu cuenta' : 'Desactivar'}
                      </DropdownMenuItem>
                      : <DropdownMenuItem onSelect={() => setEditor({ modo: 'estado', id: cuenta.id })}><ArrowCounterClockwise aria-hidden />Reactivar</DropdownMenuItem>}
                  </DropdownMenuContent>
                </DropdownMenu>
              </td>
            </tr>
          })}
        </tbody>
      </table>
    </div>}
    {listado && listado.meta.total > 0 && <Paginacion meta={listado.meta} sustantivo="usuarios" cargando={cargando} onCambiar={page => actualizar({ page })} />}
    <PresenciaPanel>{editor && <EditorUsuario key={editor.modo === 'nuevo' ? 'nuevo' : `${editor.modo}-${editor.id}`} seleccion={editor} onCerrar={() => setEditor(null)} onGuardado={() => {
      setEditor(null)
      setIntento(n => n + 1)
    }} />}</PresenciaPanel>
  </section>
}

function FiltrosUsuariosMenu({ filtros, roles, onAplicar }: { filtros: FiltrosUsuarios; roles: RolUsuario[]; onAplicar: (cambio: Partial<FiltrosUsuarios>) => void }) {
  const [abierto, setAbierto] = useState(false)
  const activos = [filtros.estado, filtros.rol_id].filter(Boolean).length
  const selector = (id: string, etiqueta: string, valor: string, opciones: { valor: string; texto: string }[], cambiar: (valor: string) => void) => <div className="grid gap-1.5">
    <Label htmlFor={id}>{etiqueta}</Label>
    <Select value={valor || 'todos'} onValueChange={v => cambiar(v === 'todos' ? '' : v)}>
      <SelectTrigger id={id} className="h-8 w-full rounded-sm"><SelectValue /></SelectTrigger>
      <SelectContent>
        <SelectItem value="todos">Todos</SelectItem>
        {opciones.map(opcion => <SelectItem key={opcion.valor} value={opcion.valor}>{opcion.texto}</SelectItem>)}
      </SelectContent>
    </Select>
  </div>
  return <Popover open={abierto} onOpenChange={setAbierto}>
    <PopoverTrigger asChild>
      <Button variant="outline" size="sm" className="h-8 gap-1.5 rounded-sm" aria-label={activos === 0 ? 'Filtros' : activos === 1 ? 'Filtros, 1 activo' : `Filtros, ${activos} activos`}>
        Filtros
        {activos > 0 && <span className="rounded-sm bg-secondary px-1.5 text-xs tabular-nums text-foreground">{activos}</span>}
        <CaretDown className={cn('size-3.5 transition-transform motion-reduce:transition-none', abierto && 'rotate-180')} aria-hidden />
      </Button>
    </PopoverTrigger>
    <PopoverContent align="start" className="w-72 space-y-4 rounded-sm p-4">
      {selector('filtro-estado-usuario', 'Estado', filtros.estado, [{ valor: 'activo', texto: 'Activos' }, { valor: 'inactivo', texto: 'Inactivos' }], estado => onAplicar({ estado }))}
      {selector('filtro-rol-usuario', 'Rol', filtros.rol_id, roles.map(rol => ({ valor: String(rol.id), texto: etiquetaRol(rol.nombre) })), rol_id => onAplicar({ rol_id }))}
      <div className="flex justify-end border-t border-border pt-3">
        <Button variant="ghost" size="sm" className="h-8 rounded-sm" disabled={activos === 0} onClick={() => onAplicar({ estado: '', rol_id: '' })}>Limpiar filtros</Button>
      </div>
    </PopoverContent>
  </Popover>
}

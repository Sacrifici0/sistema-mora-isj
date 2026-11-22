import { useEffect, useState } from 'react'
import { ArrowClockwise, ArrowCounterClockwise, DotsThree, Key, PencilSimple, Plus, Prohibit } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { useAuth } from '@/shared/auth/useAuth'
import { etiquetaRol } from '@/shared/lib/etiquetas'
import { formatearFechaHora } from '@/shared/lib/formato'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { Paginacion } from '@/shared/ui/Paginacion'
import { BarraFiltros, CajaResultados, CampoBusqueda, EstadoResultados, FiltroSelect } from '@/shared/ui/BarraFiltros'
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
  const [busqueda, setBusqueda] = useState(filtros.q)
  const [qPrevia, setQPrevia] = useState(filtros.q)
  // Atrás o un enlace cambian `q` en la URL: el campo la sigue.
  if (qPrevia !== filtros.q) {
    setQPrevia(filtros.q)
    setBusqueda(filtros.q)
  }
  const rol = roles.find(r => String(r.id) === filtros.rol_id)
  const aplicados = [
    filtros.q && `«${filtros.q}»`,
    filtros.estado && (filtros.estado === 'activo' ? 'estado activo' : 'estado inactivo'),
    rol && `rol ${etiquetaRol(rol.nombre)}`,
  ].filter(Boolean) as string[]
  return <section className="space-y-4" aria-labelledby="titulo-usuarios">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <h2 id="titulo-usuarios" className="text-lg font-semibold">Usuarios</h2>
      <Button id="nuevo-usuario" className="h-8 gap-1.5 rounded-sm" onClick={() => setEditor({ modo: 'nuevo' })}><Plus className="size-3.5" aria-hidden />Nuevo usuario</Button>
    </div>
    <BarraFiltros>
      <CampoBusqueda valor={busqueda} onCambiar={setBusqueda} onBuscar={q => actualizar({ q })} ayuda="Nombre o correo" maxLength={255} />
      <FiltroSelect etiqueta="Estado" valor={filtros.estado} opciones={[{ valor: 'activo', texto: 'Activos' }, { valor: 'inactivo', texto: 'Inactivos' }]} onCambiar={estado => actualizar({ estado })} />
      <FiltroSelect etiqueta="Rol" valor={filtros.rol_id} opciones={roles.map(r => ({ valor: String(r.id), texto: etiquetaRol(r.nombre) }))} onCambiar={rol_id => actualizar({ rol_id })} />
    </BarraFiltros>
    {error && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
      <span>{error}</span>
      <Button variant="secondary" className="h-8 gap-1.5 rounded-sm" onClick={() => setIntento(n => n + 1)}><ArrowClockwise className="size-3.5" aria-hidden />Reintentar</Button>
    </div>}
    {cargando ? <SkeletonConfiguracion mensaje="Cargando usuarios…" columnas={5} /> : <CajaResultados etiqueta="Usuarios" estado={<EstadoResultados cargando={cargando} total={listado?.meta.total} singular="usuario" plural="usuarios" aplicados={aplicados} onLimpiar={() => { setBusqueda(''); actualizar({ q: '', estado: '', rol_id: '' }) }} />}><div className="overflow-x-auto">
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
    </div></CajaResultados>}
    {listado && listado.meta.total > 0 && <Paginacion meta={listado.meta} sustantivo="usuarios" cargando={cargando} onCambiar={page => actualizar({ page })} />}
    <PresenciaPanel>{editor && <EditorUsuario key={editor.modo === 'nuevo' ? 'nuevo' : `${editor.modo}-${editor.id}`} seleccion={editor} onCerrar={() => setEditor(null)} onGuardado={() => {
      setEditor(null)
      setIntento(n => n + 1)
    }} />}</PresenciaPanel>
  </section>
}


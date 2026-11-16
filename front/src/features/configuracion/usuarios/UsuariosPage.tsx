import { useEffect, useState, type FormEvent } from 'react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { useAuth } from '@/shared/auth/useAuth'
import { etiquetaRol } from '@/shared/lib/etiquetas'
import { formatearFechaHora } from '@/shared/lib/formato'
import { listarRoles, listarUsuarios, type FiltrosUsuarios, type ListadoUsuarios, type RolUsuario } from './api'
import { EditorUsuario, type SeleccionUsuario } from './EditorUsuario'
import { SkeletonConfiguracion } from '../SkeletonConfiguracion'

export function UsuariosPage() {
  const { usuario } = useAuth()
  const [filtros, setFiltros] = useState<FiltrosUsuarios>({ q: '', estado: '', rol_id: '', page: 1 })
  const [busqueda, setBusqueda] = useState('')
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ clave: string; listado?: ListadoUsuarios; roles?: RolUsuario[]; error?: string }>()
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
        if (filtros.page > listado.meta.last_page) { setFiltros(actual => ({ ...actual, page: listado.meta.last_page })); return }
        setResultado({ clave, listado, roles })
      }).catch(e => { if (!controlador.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudieron cargar los usuarios.' }) })
    return () => controlador.abort()
  }, [filtros, clave])
  const filtrar = (cambio: Partial<FiltrosUsuarios>) => setFiltros(actual => ({ ...actual, ...cambio, page: 1 }))
  function buscar(e: FormEvent) { e.preventDefault(); filtrar({ q: busqueda.trim() }) }
  return <section className="space-y-5" aria-labelledby="titulo-usuarios">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div><h2 id="titulo-usuarios" className="text-lg font-semibold">Usuarios</h2><p className="mt-1 text-sm text-muted-foreground">Administrá las cuentas, sus roles y el acceso al sistema.</p></div>
      <Button id="nuevo-usuario" onClick={() => setEditor({ modo: 'nuevo' })}>Nuevo usuario</Button>
    </div>
    <div className="flex flex-wrap items-end gap-3">
      <form onSubmit={buscar} role="search" className="flex items-end gap-2">
        <div className="space-y-1"><Label htmlFor="buscar-usuario">Nombre o correo</Label><Input id="buscar-usuario" value={busqueda} onChange={e => setBusqueda(e.target.value)} maxLength={255} className="w-56" /></div>
        <Button type="submit" variant="secondary">Buscar</Button>
      </form>
      <div className="space-y-1"><Label htmlFor="filtro-estado-usuario">Estado</Label>
        <Select value={filtros.estado || 'todos'} onValueChange={valor => filtrar({ estado: valor === 'todos' ? '' : valor })}>
          <SelectTrigger id="filtro-estado-usuario"><SelectValue /></SelectTrigger><SelectContent>
            <SelectItem value="todos">Todos los estados</SelectItem><SelectItem value="activo">Activos</SelectItem><SelectItem value="inactivo">Inactivos</SelectItem>
          </SelectContent>
        </Select>
      </div>
      <div className="space-y-1"><Label htmlFor="filtro-rol-usuario">Rol</Label>
        <Select value={filtros.rol_id || 'todos'} onValueChange={valor => filtrar({ rol_id: valor === 'todos' ? '' : valor })}>
          <SelectTrigger id="filtro-rol-usuario"><SelectValue /></SelectTrigger><SelectContent>
            <SelectItem value="todos">Todos los roles</SelectItem>
            {resultado?.roles?.map(rol => <SelectItem key={rol.id} value={String(rol.id)}>{etiquetaRol(rol.nombre)}</SelectItem>)}
          </SelectContent>
        </Select>
      </div>
      <Button variant="ghost" onClick={() => { setBusqueda(''); setFiltros({ q: '', estado: '', rol_id: '', page: 1 }) }}>Limpiar filtros</Button>
    </div>
    {error && <div role="alert" className="flex flex-wrap items-center gap-3 text-sm text-destructive"><p>{error}</p><Button variant="outline" onClick={() => setIntento(n => n + 1)}>Reintentar</Button></div>}
    {cargando ? <SkeletonConfiguracion mensaje="Cargando usuarios…" columnas={5} /> : <div className="overflow-x-auto border-y border-border">
      <table className="w-full text-left text-sm">
        <caption className="sr-only">Usuarios, roles, estado y acciones de administración</caption>
        <thead className="bg-muted/50"><tr>{['Usuario', 'Roles', 'Estado', 'Último acceso', 'Acciones'].map(texto => <th scope="col" key={texto} className="whitespace-nowrap px-3 py-3 font-medium">{texto}</th>)}</tr></thead>
        <tbody>
          {listado?.data.length === 0 && <tr><td colSpan={5} className="p-8 text-center text-muted-foreground">No hay usuarios que coincidan con los filtros.</td></tr>}
          {listado?.data.map(cuenta => <tr key={cuenta.id} className="border-t border-border align-top">
            <th scope="row" className="px-3 py-3 font-medium"><span className="block">{cuenta.nombre}{cuenta.id === usuario?.id && ' (vos)'}</span><span className="block break-all text-xs font-normal text-muted-foreground">{cuenta.email}</span></th>
            <td className="px-3 py-3">{cuenta.roles.map(rol => etiquetaRol(rol.nombre)).join(', ')}</td>
            <td className="px-3 py-3"><span>{cuenta.estado === 'activo' ? 'Activo' : 'Inactivo'}</span>{cuenta.debe_cambiar_password && <span className="mt-1 block text-xs text-muted-foreground">Cambio de contraseña pendiente</span>}</td>
            <td className="whitespace-nowrap px-3 py-3 tabular-nums">{cuenta.ultimo_acceso ? formatearFechaHora(cuenta.ultimo_acceso) : 'Sin ingresos'}</td>
            <td className="px-3 py-3"><div className="flex flex-wrap gap-2">
              <Button variant="outline" size="sm" aria-label={`Editar a ${cuenta.nombre}`} onClick={() => setEditor({ modo: 'editar', id: cuenta.id })}>Editar</Button>
              <Button variant="outline" size="sm" aria-label={`Restablecer contraseña de ${cuenta.nombre}`} onClick={() => setEditor({ modo: 'password', id: cuenta.id })}>Restablecer contraseña</Button>
              {cuenta.id === usuario?.id ? <Tooltip><TooltipTrigger asChild><span tabIndex={0} aria-label="No podés desactivar tu propia cuenta"><Button variant="outline" size="sm" disabled>Desactivar</Button></span></TooltipTrigger><TooltipContent>No podés desactivar tu propia cuenta.</TooltipContent></Tooltip>
                : <Button variant="outline" size="sm" aria-label={`${cuenta.estado === 'activo' ? 'Desactivar' : 'Reactivar'} a ${cuenta.nombre}`} onClick={() => setEditor({ modo: 'estado', id: cuenta.id })}>{cuenta.estado === 'activo' ? 'Desactivar' : 'Reactivar'}</Button>}
            </div></td>
          </tr>)}
        </tbody>
      </table>
    </div>}
    {listado && <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
      <p aria-live="polite">{listado.meta.total} usuarios · Página {listado.meta.current_page} de {listado.meta.last_page}</p>
      <nav aria-label="Páginas de usuarios" className="flex gap-2"><Button variant="outline" disabled={filtros.page <= 1} onClick={() => setFiltros(actual => ({ ...actual, page: actual.page - 1 }))}>Anterior</Button><Button variant="outline" disabled={filtros.page >= listado.meta.last_page} onClick={() => setFiltros(actual => ({ ...actual, page: actual.page + 1 }))}>Siguiente</Button></nav>
    </div>}
    <PresenciaPanel>{editor && <EditorUsuario key={editor.modo === 'nuevo' ? 'nuevo' : `${editor.modo}-${editor.id}`} seleccion={editor} onCerrar={() => setEditor(null)} onGuardado={() => {
      setEditor(null)
      setIntento(n => n + 1)
    }} />}</PresenciaPanel>
  </section>
}

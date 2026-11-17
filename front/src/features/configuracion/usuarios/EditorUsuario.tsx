import { useEffect, useRef, useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { ArrowClockwise, X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Checkbox } from '@/components/ui/checkbox'
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet'
import { ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'
import { etiquetaRol } from '@/shared/lib/etiquetas'
import { cambiarEstado, guardarUsuario, listarRoles, obtenerUsuario, restablecerPassword, type CuentaUsuario, type RolUsuario } from './api'

export type SeleccionUsuario = { modo: 'nuevo' } | { modo: 'editar' | 'password' | 'estado'; id: number }
type Props = { seleccion: SeleccionUsuario; onCerrar: () => void; onGuardado: () => void }
const titulos = { nuevo: 'Nuevo usuario', editar: 'Editar usuario', password: 'Restablecer contraseña', estado: 'Cambiar estado de la cuenta' }

export function EditorUsuario({ seleccion, onCerrar, onGuardado }: Props) {
  const [datos, setDatos] = useState<{ cuenta: CuentaUsuario | null; roles: RolUsuario[] }>()
  const [error, setError] = useState('')
  const [intento, setIntento] = useState(0)
  const ocupado = useRef(false)
  const [focoAnterior] = useState(() => document.activeElement as HTMLElement | null)
  const id = seleccion.modo === 'nuevo' ? null : seleccion.id
  useEffect(() => {
    const controlador = new AbortController()
    Promise.all([id === null ? Promise.resolve(null) : obtenerUsuario(id, controlador.signal), listarRoles(controlador.signal)])
      .then(([cuenta, roles]) => { if (!controlador.signal.aborted) setDatos({ cuenta, roles }) })
      .catch(e => { if (!controlador.signal.aborted) setError(e instanceof Error ? e.message : 'No se pudo cargar el usuario.') })
    return () => controlador.abort()
  }, [id, intento])
  const cerrar = () => { if (!ocupado.current) onCerrar() }
  return <Sheet open onOpenChange={abierto => { if (!abierto) cerrar() }}>
    <SheetContent onEscapeKeyDown={e => { if (ocupado.current) e.preventDefault() }} onInteractOutside={e => e.preventDefault()}
      onCloseAutoFocus={e => { e.preventDefault(); if (focoAnterior?.isConnected) focoAnterior.focus(); else document.getElementById('nuevo-usuario')?.focus() }}>
      <header className="space-y-2 border-b border-border px-6 py-4">
        <SheetTitle>{titulos[seleccion.modo]}</SheetTitle>
        <SheetDescription>{datos?.cuenta ? `${datos.cuenta.nombre} · ${datos.cuenta.email}` : 'Administración de acceso al sistema.'}</SheetDescription>
      </header>
      {datos ? <Formulario cuenta={datos.cuenta} roles={datos.roles} modo={seleccion.modo} onCerrar={cerrar} onGuardado={onGuardado} onOcupado={valor => { ocupado.current = valor }} />
        : <div className="space-y-4 p-6">
          {error ? <><p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p><Button variant="outline" className="h-8 gap-1.5 rounded-sm" onClick={() => { setError(''); setIntento(n => n + 1) }}><ArrowClockwise className="size-3.5" aria-hidden />Reintentar</Button></> : <p role="status">Cargando usuario…</p>}
          <Button variant="ghost" className="h-8 gap-1.5 rounded-sm" onClick={cerrar}><X className="size-3.5" aria-hidden />Cancelar</Button>
        </div>}
    </SheetContent>
  </Sheet>
}

function Formulario({ cuenta, roles, modo, onCerrar, onGuardado, onOcupado }: {
  cuenta: CuentaUsuario | null; roles: RolUsuario[]; modo: SeleccionUsuario['modo']; onCerrar: () => void; onGuardado: () => void; onOcupado: (valor: boolean) => void
}) {
  const ocupado = useRef(false)
  const { usuario } = useAuth()
  const propia = cuenta?.id === usuario?.id
  const [nombre, setNombre] = useState(cuenta?.nombre ?? '')
  const [email, setEmail] = useState(cuenta?.email ?? '')
  const [seleccionados, setSeleccionados] = useState(cuenta?.roles.map(rol => rol.id) ?? [])
  const [password, setPassword] = useState('')
  const [confirmacion, setConfirmacion] = useState('')
  const [enviando, setEnviando] = useState(false)
  const [errores, setErrores] = useState<string[]>([])
  const edita = modo === 'nuevo' || modo === 'editar'
  const pidePassword = modo === 'nuevo' || modo === 'password'
  const desactiva = cuenta?.estado === 'activo'
  const bloqueado = modo === 'estado' && propia && desactiva
  async function guardar(e: FormEvent) {
    e.preventDefault()
    if (ocupado.current || bloqueado) return
    if (edita && seleccionados.length === 0) { setErrores(['Seleccioná al menos un rol.']); return }
    if (pidePassword && password !== confirmacion) { setErrores(['Las contraseñas no coinciden.']); return }
    ocupado.current = true
    onOcupado(true)
    setEnviando(true)
    setErrores([])
    try {
      if (edita) await guardarUsuario(cuenta?.id ?? null, { nombre, email, roles: seleccionados, ...(modo === 'nuevo' ? { password } : {}) })
      else if (modo === 'password') await restablecerPassword(cuenta!.id, password)
      else await cambiarEstado(cuenta!.id, desactiva ? 'inactivo' : 'activo')
      setPassword(''); setConfirmacion('')
      toast.success(modo === 'nuevo' ? 'Usuario creado.' : modo === 'password' ? 'Contraseña restablecida.' : modo === 'estado' ? (desactiva ? 'Cuenta desactivada.' : 'Cuenta reactivada.') : 'Usuario actualizado.')
      if (propia) window.dispatchEvent(new Event(modo === 'password' ? 'sesion-expirada' : 'permisos-desactualizados'))
      onGuardado()
    } catch (e) {
      setErrores(e instanceof ApiError ? (Object.keys(e.errors).length ? Object.values(e.errors).flat() : [e.message]) : ['No se pudo completar la operación. Intentá nuevamente.'])
    } finally { ocupado.current = false; onOcupado(false); setEnviando(false) }
  }
  return <form onSubmit={guardar} className="flex min-h-0 flex-1 flex-col">
    <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
      <fieldset disabled={enviando} className="space-y-5">
        {edita && <>
          <div className="space-y-2"><Label htmlFor="usuario-nombre">Nombre</Label><Input id="usuario-nombre" required maxLength={255} value={nombre} onChange={e => setNombre(e.target.value)} autoComplete="name" /></div>
          <div className="space-y-2"><Label htmlFor="usuario-email">Correo</Label><Input id="usuario-email" type="email" required maxLength={255} value={email} onChange={e => setEmail(e.target.value)} autoComplete="off" /></div>
          <fieldset className="space-y-3"><legend className="mb-2 text-sm font-medium">Roles</legend>
            {roles.map(rol => <div key={rol.id} className="flex items-center gap-2">
              <Checkbox id={`usuario-rol-${rol.id}`} checked={seleccionados.includes(rol.id)} disabled={enviando || (propia && rol.nombre === 'ADMINISTRADOR')}
                onCheckedChange={marcado => setSeleccionados(actual => marcado === true ? [...actual, rol.id] : actual.filter(id => id !== rol.id))} />
              <Label htmlFor={`usuario-rol-${rol.id}`}>{etiquetaRol(rol.nombre)}</Label>
            </div>)}
            {propia && <p className="text-xs text-muted-foreground">No podés quitarte tu propio rol de Administrador.</p>}
          </fieldset>
        </>}
        {pidePassword && <>
          {propia && <p className="text-sm font-medium">Vas a tener que volver a ingresar con la nueva contraseña.</p>}
          <div className="space-y-2"><Label htmlFor="usuario-password">Contraseña temporal (mínimo 12 caracteres)</Label><Input id="usuario-password" type="password" autoComplete="new-password" required minLength={12} maxLength={128} value={password} onChange={e => setPassword(e.target.value)} /></div>
          <div className="space-y-2"><Label htmlFor="usuario-confirmacion">Confirmá la contraseña temporal</Label><Input id="usuario-confirmacion" type="password" autoComplete="new-password" required minLength={12} maxLength={128} value={confirmacion} onChange={e => setConfirmacion(e.target.value)} /></div>
        </>}
        {modo === 'estado' && <p className="text-sm">{bloqueado ? 'No podés desactivar tu propia cuenta.' : desactiva ? '¿Querés desactivar esta cuenta?' : '¿Querés reactivar esta cuenta?'}</p>}
      </fieldset>
      {errores.length > 0 && <div role="alert" className="space-y-1 border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{errores.map((error, i) => <p key={i}>{error}</p>)}</div>}
    </div>
    <footer className="flex justify-end gap-2 border-t border-border px-6 py-4">
      <Button type="button" variant="outline" className="h-8 gap-1.5 rounded-sm" disabled={enviando} onClick={onCerrar}><X className="size-3.5" aria-hidden />Cancelar</Button>
      <Button type="submit" className="h-8 rounded-sm" variant={modo === 'estado' && desactiva ? 'destructive' : 'default'} disabled={enviando || bloqueado}>{enviando ? 'Guardando…' : modo === 'nuevo' ? 'Crear usuario' : modo === 'password' ? 'Restablecer contraseña' : modo === 'estado' ? (desactiva ? 'Desactivar cuenta' : 'Reactivar cuenta') : 'Guardar cambios'}</Button>
    </footer>
  </form>
}

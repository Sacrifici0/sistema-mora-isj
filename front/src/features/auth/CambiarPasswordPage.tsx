import { useState, type FormEvent } from 'react'
import { CircleNotch, Key, SignOut } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'

export function CambiarPasswordPage() {
  const { cambiarPassword, salir } = useAuth()
  const [actual, setActual] = useState('')
  const [nueva, setNueva] = useState('')
  const [confirmacion, setConfirmacion] = useState('')
  const [error, setError] = useState('')
  const [enviando, setEnviando] = useState(false)

  async function guardar(evento: FormEvent) {
    evento.preventDefault()
    setError('')
    if (nueva !== confirmacion) {
      setError('Las contraseñas no coinciden.')
      return
    }
    setEnviando(true)
    try {
      await cambiarPassword(actual, nueva, confirmacion)
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : 'No se pudo conectar con el servidor.')
    } finally {
      setEnviando(false)
    }
  }

  async function cerrarSesion() {
    setEnviando(true)
    try { await salir() } catch {
      setError('No se pudo cerrar la sesión. Intentá nuevamente.')
    } finally { setEnviando(false) }
  }

  return <main className="flex min-h-svh items-center justify-center bg-background px-6 py-12">
    <form onSubmit={guardar} className="w-full max-w-md space-y-5 rounded-md bg-card p-8 text-card-foreground shadow-lg">
      <h1 className="text-xl font-semibold">Cambiá tu contraseña</h1>
      <p className="text-sm text-muted-foreground">Elegí una contraseña nueva de al menos 12 caracteres.</p>
      <div className="space-y-2">
        <Label htmlFor="password-actual">Contraseña actual</Label>
        <Input id="password-actual" type="password" autoComplete="current-password" required value={actual} onChange={e => setActual(e.target.value)} disabled={enviando} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="password-nueva">Nueva contraseña</Label>
        <Input id="password-nueva" type="password" autoComplete="new-password" required minLength={12} maxLength={128} value={nueva} onChange={e => setNueva(e.target.value)} disabled={enviando} />
      </div>
      <div className="space-y-2">
        <Label htmlFor="password-confirmacion">Confirmá la nueva contraseña</Label>
        <Input id="password-confirmacion" type="password" autoComplete="new-password" required minLength={12} maxLength={128} value={confirmacion} onChange={e => setConfirmacion(e.target.value)} disabled={enviando} />
      </div>
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
      <Button type="submit" className="w-full" disabled={enviando}>{enviando ? <CircleNotch className="animate-spin" aria-hidden /> : <Key aria-hidden />}{enviando ? 'Procesando…' : 'Cambiar contraseña y continuar'}</Button>
      <Button type="button" variant="ghost" className="w-full" disabled={enviando} onClick={cerrarSesion}><SignOut aria-hidden />Cerrar sesión</Button>
    </form>
  </main>
}

import { useState } from 'react'
import { Link } from 'react-router'
import { House, SignOut } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { useAuth } from './useAuth'
import { destinoInicial } from './accesos'

export function AccesoDenegado({ sinAccesos = false }: { sinAccesos?: boolean }) {
  const { usuario, salir } = useAuth()
  const [error, setError] = useState('')
  const [saliendo, setSaliendo] = useState(false)
  async function cerrar() {
    setSaliendo(true)
    try { await salir() } catch { setError('No se pudo cerrar la sesión. Intentá nuevamente.') }
    finally { setSaliendo(false) }
  }
  return <section className="mx-auto max-w-xl space-y-4 py-12" aria-labelledby="titulo-acceso">
    <h1 id="titulo-acceso" className="text-2xl font-semibold">{sinAccesos ? 'Sin accesos asignados' : 'Acceso denegado'}</h1>
    <p className="text-muted-foreground">{sinAccesos ? 'Tu cuenta no tiene acceso a ninguna sección. Contactá a un administrador para que revise tus roles y permisos.' : 'No tenés permiso para acceder a esta sección.'}</p>
    <div className="flex flex-wrap gap-3">
      {!sinAccesos && usuario && <Button asChild><Link to={destinoInicial(usuario)} replace><House aria-hidden />Ir a mi inicio</Link></Button>}
      <Button variant="outline" disabled={saliendo} onClick={() => void cerrar()}><SignOut aria-hidden />{saliendo ? 'Cerrando sesión…' : 'Cerrar sesión'}</Button>
    </div>
    {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
  </section>
}

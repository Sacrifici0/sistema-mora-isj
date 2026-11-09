import { createContext, useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'
import { api } from '@/shared/api/http'

export type Usuario = {
  id: number
  nombre: string
  email: string
  estado: string
  debe_cambiar_password: boolean
  roles: string[]
  permisos: string[]
}

type AuthState = {
  usuario: Usuario | null
  cargando: boolean
  ingresar: (email: string, password: string, recordarme?: boolean) => Promise<void>
  salir: () => Promise<void>
  cambiarPassword: (actual: string, nueva: string, confirmacion: string) => Promise<void>
  puede: (permiso: string) => boolean
}

export const AuthContext = createContext<AuthState | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [usuario, setUsuario] = useState<Usuario | null>(null)
  const [cargando, setCargando] = useState(true)
  const revision = useRef(0)

  useEffect(() => {
    const controlador = new AbortController()
    api
      .get<Usuario>('/me', { signal: controlador.signal })
      .then((perfil) => {
        if (!controlador.signal.aborted) setUsuario(perfil)
      })
      .catch(() => {
        if (!controlador.signal.aborted) setUsuario(null)
      })
      .finally(() => {
        if (!controlador.signal.aborted) setCargando(false)
      })

    return () => controlador.abort()
  }, [])

  useEffect(() => {
    let controlador: AbortController | undefined
    const expirar = () => {
      revision.current++
      controlador?.abort()
      setUsuario(null)
    }
    const refrescar = () => {
      if (!usuario || document.visibilityState === 'hidden') return
      controlador?.abort()
      controlador = new AbortController()
      const actual = controlador
      const version = revision.current
      api.get<Usuario>('/me', { signal: actual.signal }).then(perfil => {
        if (!actual.signal.aborted && version === revision.current) {
          setUsuario(anterior => JSON.stringify(anterior) === JSON.stringify(perfil) ? anterior : perfil)
        }
      }).catch(() => { /* Los errores de red conservan la sesión; HTTP 401 la cierra. */ })
    }
    const intervalo = window.setInterval(refrescar, 30_000)
    window.addEventListener('focus', refrescar)
    document.addEventListener('visibilitychange', refrescar)
    window.addEventListener('permisos-desactualizados', refrescar)
    window.addEventListener('sesion-expirada', expirar)
    return () => {
      controlador?.abort()
      window.clearInterval(intervalo)
      window.removeEventListener('focus', refrescar)
      document.removeEventListener('visibilitychange', refrescar)
      window.removeEventListener('permisos-desactualizados', refrescar)
      window.removeEventListener('sesion-expirada', expirar)
    }
  }, [usuario])

  const ingresar = useCallback(async (email: string, password: string, recordarme = false) => {
    revision.current++
    setUsuario(await api.post<Usuario>('/login', { email, password, recordarme }))
  }, [])

  const salir = useCallback(async () => {
    await api.post('/logout')
    revision.current++
    setUsuario(null)
  }, [])

  const cambiarPassword = useCallback(async (actual: string, nueva: string, confirmacion: string) => {
    revision.current++
    const perfil = await api.put<Usuario>('/me/password', {
      password_actual: actual, password: nueva, password_confirmation: confirmacion,
    })
    revision.current++
    setUsuario(perfil)
  }, [])

  const valor = useMemo<AuthState>(
    () => ({
      usuario,
      cargando,
      ingresar,
      salir,
      cambiarPassword,
      puede: (permiso) => usuario?.permisos.includes(permiso) ?? false,
    }),
    [usuario, cargando, ingresar, salir, cambiarPassword],
  )

  return <AuthContext.Provider value={valor}>{children}</AuthContext.Provider>
}

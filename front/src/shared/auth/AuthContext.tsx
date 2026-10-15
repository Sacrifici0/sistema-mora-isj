import { createContext, useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { api } from '@/shared/api/http'

export type Usuario = {
  id: number
  nombre: string
  email: string
  estado: string
  roles: string[]
  permisos: string[]
}

type AuthState = {
  usuario: Usuario | null
  cargando: boolean
  ingresar: (email: string, password: string, recordarme?: boolean) => Promise<void>
  salir: () => Promise<void>
  puede: (permiso: string) => boolean
}

export const AuthContext = createContext<AuthState | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [usuario, setUsuario] = useState<Usuario | null>(null)
  const [cargando, setCargando] = useState(true)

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

  const ingresar = useCallback(async (email: string, password: string, recordarme = false) => {
    setUsuario(await api.post<Usuario>('/login', { email, password, recordarme }))
  }, [])

  const salir = useCallback(async () => {
    await api.post('/logout')
    setUsuario(null)
  }, [])

  const valor = useMemo<AuthState>(
    () => ({
      usuario,
      cargando,
      ingresar,
      salir,
      puede: (permiso) => usuario?.permisos.includes(permiso) ?? false,
    }),
    [usuario, cargando, ingresar, salir],
  )

  return <AuthContext.Provider value={valor}>{children}</AuthContext.Provider>
}

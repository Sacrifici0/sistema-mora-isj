import { BrowserRouter, Navigate, Route, Routes } from 'react-router'
import { AuthProvider } from '@/shared/auth/AuthContext'
import { useAuth } from '@/shared/auth/useAuth'
import { AppLayout } from '@/app/layout/AppLayout'
import { LoginPage } from '@/features/auth/LoginPage'
import { CarteraPage } from '@/features/cartera/CarteraPage'
import { SincronizacionPage } from '@/features/sincronizacion/SincronizacionPage'

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Rutas />
      </AuthProvider>
    </BrowserRouter>
  )
}

function Rutas() {
  const { usuario, cargando } = useAuth()

  if (cargando) {
    return (
      <div className="flex min-h-svh items-center justify-center bg-background text-sm text-muted-foreground">
        Verificando sesion…
      </div>
    )
  }

  if (!usuario) {
    return (
      <Routes>
        <Route path="/ingresar" element={<LoginPage />} />
        <Route path="*" element={<Navigate to="/ingresar" replace />} />
      </Routes>
    )
  }

  return (
    <Routes>
      <Route element={<AppLayout />}>
        <Route path="/cartera" element={<CarteraPage />} />
        <Route path="/sincronizacion" element={<SincronizacionPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/cartera" replace />} />
    </Routes>
  )
}

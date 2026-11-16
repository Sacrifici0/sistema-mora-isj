import { lazy, Suspense } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router'
import { AuthProvider } from '@/shared/auth/AuthContext'
import { useAuth } from '@/shared/auth/useAuth'
import { AppLayout } from '@/app/layout/AppLayout'
import { LoginPage } from '@/features/auth/LoginPage'
import { CarteraPage } from '@/features/cartera/CarteraPage'
import { SincronizacionPage } from '@/features/sincronizacion/SincronizacionPage'
import { ContribuyentePage } from '@/features/contribuyentes/ContribuyentePage'
import { ConfiguracionPage } from '@/features/configuracion/ConfiguracionPage'
import { HistorialGestionesPage } from '@/features/gestiones/HistorialGestionesPage'
import { AuditoriaPage } from '@/features/auditoria/AuditoriaPage'
import { MuestraPage } from '@/features/seguimiento/MuestraPage'
import { SeguimientoPage } from '@/features/seguimiento/SeguimientoPage'
import { PaginaNoEncontrada } from '@/app/PaginaNoEncontrada'

const NotificacionesPruebaPage = import.meta.env.DEV
  ? lazy(() => import('@/features/desarrollo/NotificacionesPruebaPage'))
  : null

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
        Verificando sesión…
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
      <Route path="/" element={<Navigate to="/cartera" replace />} />
      <Route path="/ingresar" element={<Navigate to="/cartera" replace />} />
      <Route element={<AppLayout />}>
        <Route path="/cartera" element={<CarteraPage />} />
        <Route path="/contribuyentes/:id" element={<ContribuyentePage />} />
        <Route
          path="/gestiones"
          element={usuario.permisos.includes('ver_cartera')
            ? <HistorialGestionesPage />
            : <Navigate to="/cartera" replace />}
        />
        <Route
          path="/auditoria"
          element={usuario.permisos.includes('ver_auditoria')
            ? <AuditoriaPage />
            : <Navigate to="/cartera" replace />}
        />
        <Route
          path="/seguimiento"
          element={usuario.permisos.includes('ver_seguimiento')
            ? <SeguimientoPage />
            : <Navigate to="/cartera" replace />}
        />
        <Route
          path="/seguimiento/:id"
          element={usuario.permisos.includes('ver_seguimiento')
            ? <MuestraPage />
            : <Navigate to="/cartera" replace />}
        />
        <Route
          path="/sincronizacion"
          element={usuario.permisos.includes('ver_sincronizacion')
            ? <SincronizacionPage />
            : <Navigate to="/cartera" replace />}
        />
        <Route
          path="/configuracion/*"
          element={<ConfiguracionPage />}
        />
        {NotificacionesPruebaPage && (
          <Route
            path="/dev/notificaciones"
            element={
              <Suspense fallback={<p role="status">Cargando pruebas…</p>}>
                <NotificacionesPruebaPage />
              </Suspense>
            }
          />
        )}
        <Route path="*" element={<PaginaNoEncontrada />} />
      </Route>
    </Routes>
  )
}

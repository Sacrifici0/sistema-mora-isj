import { lazy, Suspense } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router'
import { AuthProvider } from '@/shared/auth/AuthContext'
import { useAuth } from '@/shared/auth/useAuth'
import { AppLayout } from '@/app/layout/AppLayout'
import { LoginPage } from '@/features/auth/LoginPage'
import { CambiarPasswordPage } from '@/features/auth/CambiarPasswordPage'
import { CarteraPage } from '@/features/cartera/CarteraPage'
import { SincronizacionPage } from '@/features/sincronizacion/SincronizacionPage'
import { ContribuyentePage } from '@/features/contribuyentes/ContribuyentePage'
import { ConfiguracionPage } from '@/features/configuracion/ConfiguracionPage'
import { HistorialGestionesPage } from '@/features/gestiones/HistorialGestionesPage'
import { AuditoriaPage } from '@/features/auditoria/AuditoriaPage'
import { MuestraPage } from '@/features/seguimiento/MuestraPage'
import { SeguimientoPage } from '@/features/seguimiento/SeguimientoPage'
import { PaginaNoEncontrada } from '@/app/PaginaNoEncontrada'
import { AccesoDenegado } from '@/shared/auth/AccesoDenegado'
import { destinoInicial, puedeAcceder } from '@/shared/auth/accesos'

const NotificacionesPruebaPage = import.meta.env.DEV
  ? lazy(() => import('@/features/desarrollo/NotificacionesPruebaPage'))
  : null

export default function App() {
  return (
    <BrowserRouter basename={import.meta.env.BASE_URL}>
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

  if (usuario.debe_cambiar_password) {
    return <Routes>
      <Route path="/cambiar-contrasena" element={<CambiarPasswordPage />} />
      <Route path="*" element={<Navigate to="/cambiar-contrasena" replace />} />
    </Routes>
  }

  const inicio = destinoInicial(usuario)
  return (
    <Routes>
      <Route path="/cambiar-contrasena" element={<Navigate to={inicio} replace />} />
      <Route path="/" element={<Navigate to={inicio} replace />} />
      <Route path="/ingresar" element={<Navigate to={inicio} replace />} />
      <Route element={<AppLayout />}>
        <Route path="/sin-accesos" element={inicio === '/sin-accesos' ? <AccesoDenegado sinAccesos /> : <Navigate to={inicio} replace />} />
        <Route path="/cartera" element={puedeAcceder(usuario, '/cartera') ? <CarteraPage /> : <AccesoDenegado />} />
        <Route path="/contribuyentes/:id" element={puedeAcceder(usuario, '/contribuyentes') ? <ContribuyentePage /> : <AccesoDenegado />} />
        <Route
          path="/gestiones"
          element={puedeAcceder(usuario, '/gestiones')
            ? <HistorialGestionesPage />
            : <AccesoDenegado />}
        />
        <Route
          path="/auditoria"
          element={puedeAcceder(usuario, '/auditoria')
            ? <AuditoriaPage />
            : <AccesoDenegado />}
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
          element={puedeAcceder(usuario, '/sincronizacion')
            ? <SincronizacionPage />
            : <AccesoDenegado />}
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

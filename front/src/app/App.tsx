import { lazy, Suspense } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router'
import { AuthProvider } from '@/shared/auth/AuthContext'
import { useAuth } from '@/shared/auth/useAuth'
import { AppLayout } from '@/app/layout/AppLayout'
import { PaginaNoEncontrada } from '@/app/PaginaNoEncontrada'
import { AccesoDenegado } from '@/shared/auth/AccesoDenegado'
import { destinoInicial, puedeAcceder } from '@/shared/auth/accesos'

// Una página por chunk: cada sección se descarga al entrar.
const LoginPage = lazy(() => import('@/features/auth/LoginPage').then(m => ({ default: m.LoginPage })))
const CambiarPasswordPage = lazy(() => import('@/features/auth/CambiarPasswordPage').then(m => ({ default: m.CambiarPasswordPage })))
const CarteraPage = lazy(() => import('@/features/cartera/CarteraPage').then(m => ({ default: m.CarteraPage })))
const DetalleDeudaPage = lazy(() => import('@/features/cartera/DetalleDeudaPage'))
const SincronizacionPage = lazy(() => import('@/features/sincronizacion/SincronizacionPage').then(m => ({ default: m.SincronizacionPage })))
const ContribuyentePage = lazy(() => import('@/features/contribuyentes/ContribuyentePage').then(m => ({ default: m.ContribuyentePage })))
const ConfiguracionPage = lazy(() => import('@/features/configuracion/ConfiguracionPage').then(m => ({ default: m.ConfiguracionPage })))
const HistorialGestionesPage = lazy(() => import('@/features/gestiones/HistorialGestionesPage').then(m => ({ default: m.HistorialGestionesPage })))
const CobrosPage = lazy(() => import('@/features/cobros/CobrosPage').then(m => ({ default: m.CobrosPage })))
const AuditoriaPage = lazy(() => import('@/features/auditoria/AuditoriaPage').then(m => ({ default: m.AuditoriaPage })))
const MuestraPage = lazy(() => import('@/features/seguimiento/MuestraPage').then(m => ({ default: m.MuestraPage })))
const SeguimientoPage = lazy(() => import('@/features/seguimiento/SeguimientoPage').then(m => ({ default: m.SeguimientoPage })))

const NotificacionesPruebaPage = import.meta.env.DEV
  ? lazy(() => import('@/features/desarrollo/NotificacionesPruebaPage'))
  : null

export default function App() {
  return (
    <BrowserRouter basename={import.meta.env.BASE_URL}>
      <AuthProvider>
        <Suspense fallback={<CargandoPagina />}>
          <Rutas />
        </Suspense>
      </AuthProvider>
    </BrowserRouter>
  )
}

function CargandoPagina() {
  return <p role="status" className="p-4 text-sm text-muted-foreground">Cargando…</p>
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
        <Route path="/cartera/:deudaId" element={puedeAcceder(usuario, '/cartera') ? <DetalleDeudaPage /> : <AccesoDenegado />} />
        <Route path="/contribuyentes/:id" element={puedeAcceder(usuario, '/contribuyentes') ? <ContribuyentePage /> : <AccesoDenegado />} />
        {/* `:id` opcional: abrir el detalle no remonta la página. */}
        <Route path="/gestiones/:id?" element={puedeAcceder(usuario, '/gestiones') ? <HistorialGestionesPage /> : <AccesoDenegado />} />
        <Route path="/cobros/:id?" element={puedeAcceder(usuario, '/cobros') ? <CobrosPage /> : <AccesoDenegado />} />
        <Route path="/auditoria/:id?" element={puedeAcceder(usuario, '/auditoria') ? <AuditoriaPage /> : <AccesoDenegado />} />
        <Route
          path="/seguimiento"
          element={puedeAcceder(usuario, '/seguimiento')
            ? <SeguimientoPage />
            : <AccesoDenegado />}
        />
        <Route
          path="/seguimiento/:id"
          element={puedeAcceder(usuario, '/seguimiento')
            ? <MuestraPage />
            : <AccesoDenegado />}
        />
        <Route
          path="/sincronizacion/*"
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
            element={<NotificacionesPruebaPage />}
          />
        )}
        <Route path="*" element={<PaginaNoEncontrada />} />
      </Route>
    </Routes>
  )
}

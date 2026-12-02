import { Navigate, useLocation } from 'react-router'
import { useAuth } from '@/shared/auth/useAuth'
import { ImportacionesPanel } from './ImportacionesPanel'

export function SincronizacionPage() {
  const { puede } = useAuth()
  const seccion = useLocation().pathname.split('/')[2]
  if (seccion === 'pendientes') return <ImportacionesPanel puedeSincronizar={puede('sincronizar')} />
  return <Navigate to="/sincronizacion/pendientes" replace />
}

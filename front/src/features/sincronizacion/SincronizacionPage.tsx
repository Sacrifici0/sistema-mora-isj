import { Navigate, useLocation } from 'react-router'
import { useAuth } from '@/shared/auth/useAuth'
import { ImportacionesPanel } from './ImportacionesPanel'
import { CobrosPanel } from './CobrosPanel'

/** Pendientes y Cobros son subopciones del menú lateral; `/sincronizacion` lleva a Pendientes. */
export function SincronizacionPage() {
  const { puede } = useAuth()
  const seccion = useLocation().pathname.split('/')[2]
  if (seccion === 'pendientes') return <ImportacionesPanel puedeSincronizar={puede('sincronizar')} />
  if (seccion === 'cobros') return <CobrosPanel puedeSincronizar={puede('sincronizar')} />
  return <Navigate to="/sincronizacion/pendientes" replace />
}

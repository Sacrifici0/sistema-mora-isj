import { useAuth } from '@/shared/auth/useAuth'
import { ImportacionesPanel } from './ImportacionesPanel'
import { CobrosPanel } from './CobrosPanel'

export function SincronizacionPage() {
  const { puede } = useAuth()

  return (
    <div className="space-y-4">
      <ImportacionesPanel puedeSincronizar={puede('sincronizar')} />
      <CobrosPanel puedeSincronizar={puede('sincronizar')} />
    </div>
  )
}

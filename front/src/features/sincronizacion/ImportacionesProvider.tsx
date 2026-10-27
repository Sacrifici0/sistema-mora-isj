import type { ReactNode } from 'react'
import { useAuth } from '@/shared/auth/useAuth'
import { ImportacionesContext, useEstadoImportaciones } from './useImportaciones'

export function ImportacionesProvider({ children }: { children: ReactNode }) {
  const { puede } = useAuth()
  const estado = useEstadoImportaciones(puede('ver_sincronizacion'))
  return <ImportacionesContext value={estado}>{children}</ImportacionesContext>
}

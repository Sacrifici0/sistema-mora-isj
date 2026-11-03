import { createContext, useContext } from 'react'

type Presencia = { abierto: boolean; finalizar: () => void }
export const ContextoPresencia = createContext<Presencia | null>(null)

export function usePresenciaPanel() {
  return useContext(ContextoPresencia)
}

import { useState, type ReactNode } from 'react'
import { ContextoPresencia } from './presencia-panel-context'

/** Conserva el último contenido hasta que Sheet termina su animación de salida. */
export function PresenciaPanel({ children }: { children: ReactNode }) {
  const abierto = children !== null && children !== undefined && children !== false
  const [contenido, setContenido] = useState(children)
  if (abierto && contenido !== children) setContenido(children)

  return <ContextoPresencia.Provider value={{ abierto, finalizar: () => {
    if (!abierto) setContenido(null)
  } }}>
    {abierto ? children : contenido}
  </ContextoPresencia.Provider>
}

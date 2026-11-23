import { useNavigate } from 'react-router'

/** Usa la entrada anterior del router; una entrada directa necesita un destino local. */
export function useVolver(alEntrarDirectamente: string | (() => void)) {
  const navegar = useNavigate()
  return () => {
    const indice = window.history.state?.idx
    if (typeof indice === 'number' && indice > 0) void navegar(-1)
    else if (typeof alEntrarDirectamente === 'function') alEntrarDirectamente()
    else void navegar(alEntrarDirectamente, { replace: true })
  }
}

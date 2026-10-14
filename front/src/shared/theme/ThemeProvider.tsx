import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react'
import { flushSync } from 'react-dom'
import { ThemeContext, type Theme } from './ThemeContext'

export function ThemeProvider({ children }: { children: ReactNode }) {
  const cambiando = useRef(false)
  const [tema, setTema] = useState<Theme>(() =>
    document.documentElement.classList.contains('dark') ? 'dark' : 'light',
  )

  useLayoutEffect(() => {
    document.documentElement.classList.toggle('dark', tema === 'dark')
  }, [tema])

  useEffect(() => {
    try {
      localStorage.setItem('mora-theme', tema)
    } catch {
      // El tema sigue funcionando aunque el navegador bloquee el almacenamiento.
    }
  }, [tema])

  function alternarTema() {
    if (cambiando.current) return
    const actualizar = () => setTema((actual) => (actual === 'dark' ? 'light' : 'dark'))
    const reducirMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches

    if (!document.startViewTransition || reducirMovimiento) {
      actualizar()
      return
    }

    // Captura ambas paletas completas, sin animar componentes a ritmos distintos.
    cambiando.current = true
    document.documentElement.setAttribute('data-theme-changing', '')
    const transicion = document.startViewTransition(() => flushSync(actualizar))
    const terminar = () => {
      document.documentElement.removeAttribute('data-theme-changing')
      cambiando.current = false
    }
    void transicion.finished.then(terminar, terminar)
  }

  return (
    <ThemeContext.Provider
      value={{ tema, alternarTema }}
    >
      {children}
    </ThemeContext.Provider>
  )
}

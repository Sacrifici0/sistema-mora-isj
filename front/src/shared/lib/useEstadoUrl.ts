import { useCallback, useMemo } from 'react'
import { useSearchParams } from 'react-router'
import { escribirEstadoUrl, leerEstadoUrl, type EstadoUrl } from './estadoUrl'

/**
 * Filtros, `q` y `page` guardados en la URL, para que las vistas se puedan
 * compartir y el botón Atrás funcione.
 *
 * `defectos` debe ser una constante fuera del componente (su identidad se usa
 * como dependencia). Cambiar cualquier clave que no sea `page` vuelve `page` a
 * su valor por defecto. Por defecto reemplaza la entrada del historial (tipeo);
 * cambiar solo `page` agrega una entrada nueva, salvo que se indique `push`.
 */
export function useEstadoUrl<T extends EstadoUrl>(defectos: T) {
  const [params, setParams] = useSearchParams()
  const estado = useMemo(() => leerEstadoUrl(params, defectos), [params, defectos])

  const actualizar = useCallback(
    (cambios: Partial<T>, opciones?: { push?: boolean }) => {
      const soloPagina = Object.keys(cambios).every((clave) => clave === 'page')
      setParams(
        (previos) => {
          const actual = leerEstadoUrl(previos, defectos)
          const reinicio = !soloPagina && 'page' in defectos ? { page: defectos.page } : {}
          return escribirEstadoUrl(previos, { ...actual, ...reinicio, ...cambios }, defectos)
        },
        { replace: !(opciones?.push ?? soloPagina) },
      )
    },
    [defectos, setParams],
  )

  return [estado, actualizar] as const
}

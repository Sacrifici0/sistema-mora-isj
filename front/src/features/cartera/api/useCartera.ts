import { useEffect, useState } from 'react'
import type {
  FilaCartera,
  FiltrosCartera,
  MetaPaginacion,
  ResumenCartera,
} from '../types/cartera'
import { listarCartera, obtenerResumen } from './cartera'

export function useCartera(filtros: FiltrosCartera, revision = 0) {
  const [filas, setFilas] = useState<FilaCartera[]>([])
  const [meta, setMeta] = useState<MetaPaginacion | null>(null)
  const [resultadoResumen, setResultadoResumen] = useState<{ datos: ResumenCartera; claveTotales: string }>()
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [cargandoResumen, setCargandoResumen] = useState(true)
  const [errorResumen, setErrorResumen] = useState<string>()

  const clave = JSON.stringify(filtros)
  const camposResumen = Object.entries(filtros).filter(([campo]) => !['orden', 'direccion', 'page', 'per_page'].includes(campo))
  const claveResumen = JSON.stringify(Object.fromEntries(camposResumen))
  const claveTotales = JSON.stringify(Object.fromEntries(camposResumen.filter(([campo]) => campo !== 'seccion')))

  useEffect(() => {
    let vigente = true
    setCargando(true)
    setError(undefined)

    listarCartera(JSON.parse(clave) as FiltrosCartera)
      .then(cartera => {
        if (!vigente) return
        setFilas(cartera.data)
        setMeta(cartera.meta)
      })
      .catch((e: unknown) => {
        if (!vigente) return
        setError(e instanceof Error ? e.message : 'No se pudo cargar la cartera.')
      })
      .finally(() => {
        if (vigente) setCargando(false)
      })

    return () => {
      vigente = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [clave, revision])

  useEffect(() => {
    let vigente = true
    setCargandoResumen(true)
    setErrorResumen(undefined)
    obtenerResumen(JSON.parse(claveResumen) as FiltrosCartera)
      .then(totales => {
        if (vigente) setResultadoResumen({ datos: totales, claveTotales })
      })
      .catch((e: unknown) => {
        if (vigente) setErrorResumen(e instanceof Error ? e.message : 'No se pudo actualizar el resumen de la cartera.')
      })
      .finally(() => {
        if (vigente) setCargandoResumen(false)
      })
    return () => { vigente = false }
  }, [claveResumen, claveTotales, revision])

  const totalesPorSeccion = resultadoResumen?.claveTotales === claveTotales ? resultadoResumen.datos.totales_por_seccion : undefined
  return { filas, meta, resumen: resultadoResumen?.datos, totalesPorSeccion, cargando, cargandoResumen, error: error ?? errorResumen }
}

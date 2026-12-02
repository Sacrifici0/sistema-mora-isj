import { useEffect, useState } from 'react'
import { listarFacturas, type FiltrosFacturas, type RespuestaFacturas } from './api/facturas'

type Resultado = { clave: string; respuesta: RespuestaFacturas } | { clave: string; error: string }

export function useFacturas(cm: string | undefined, { origen, estado, vencida, incluir_convenios }: FiltrosFacturas, revision = 0) {
  const [resultado, setResultado] = useState<Resultado>()
  const clave = JSON.stringify([origen, cm, estado, vencida, incluir_convenios, revision])
  useEffect(() => {
    if (!cm) return
    const controlador = new AbortController()
    listarFacturas(cm, { origen, estado, vencida, incluir_convenios }, controlador.signal).then(
      respuesta => { if (!controlador.signal.aborted) setResultado({ clave, respuesta }) },
      e => { if (!controlador.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudieron consultar las facturas.' }) },
    )
    return () => controlador.abort()
  }, [clave, cm, origen, estado, vencida, incluir_convenios])
  return resultado?.clave === clave ? resultado : undefined
}

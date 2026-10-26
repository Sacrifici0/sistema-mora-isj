import { useEffect, useState } from 'react'
import { Button } from '@/components/ui/button'
import { api } from '@/shared/api/http'
import { ExploradorInstitucional } from './ExploradorInstitucional'

export function PruebasApiPage() {
  const [limite, setLimite] = useState<number>()
  const [error, setError] = useState<string>()
  const [intentoCarga, setIntentoCarga] = useState(0)

  useEffect(() => {
    const controlador = new AbortController()
    api.get<{ consultas_por_minuto: number }>('/pruebas-api/configuracion', { signal: controlador.signal })
      .then(({ consultas_por_minuto }) => {
        if (controlador.signal.aborted) return
        setLimite(consultas_por_minuto)
        setError(undefined)
      })
      .catch(() => {
        if (!controlador.signal.aborted) setError('No se pudo cargar el límite de consultas del servicio.')
      })
    return () => controlador.abort()
  }, [intentoCarga])

  return (
    <section className="mx-auto max-w-7xl space-y-5">
      <div>
        <h2 className="text-lg font-semibold">Explorador de la API institucional</h2>
        <p className="mt-2 text-sm text-muted-foreground">
          Consultá contribuyentes, deudas pendientes y cobros de GeoPagos y SUCIVE,
          con filtros, paginación y detalle de los datos informados por cada origen.
        </p>
      </div>
      {error && (
        <div className="space-y-2">
          <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>
          <Button variant="outline" onClick={() => { setError(undefined); setIntentoCarga((valor) => valor + 1) }}>Reintentar carga</Button>
        </div>
      )}
      <ExploradorInstitucional limite={limite} />
    </section>
  )
}

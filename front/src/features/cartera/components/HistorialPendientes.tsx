import { useEffect, useState } from 'react'
import { Button } from '@/components/ui/button'
import { api } from '@/shared/api/http'
import { formatearFechaHora } from '@/shared/lib/formato'

type Consulta = {
  id: number; version_id: number; importacion_id: number; ejecucion_id: number | null
  fecha: string; endpoint: string; parcial: boolean; documentos_ficticios: boolean
  resultado: string; incidencias: string[]; datos_json: string
}
type Respuesta = { data: Consulta[]; current_page: number; last_page: number; total: number }

/** Montar con key=padronId para reiniciar la navegación al cambiar de padrón. */
export function HistorialPendientes({ padronId }: { padronId: number }) {
  const [abierto, setAbierto] = useState(false)
  const [pagina, setPagina] = useState(1)
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ clave: string; datos?: Respuesta; error?: string }>()
  const clave = `${padronId}-${pagina}-${intento}`
  const datos = resultado?.clave === clave ? resultado.datos : undefined
  const error = resultado?.clave === clave ? resultado.error : undefined
  useEffect(() => {
    if (!abierto) return
    const abort = new AbortController()
    void api.get<Respuesta>(`/padrones/${padronId}/historial-pendientes?page=${pagina}`, { signal: abort.signal })
      .then(datos => { if (!abort.signal.aborted) setResultado({ clave, datos }) })
      .catch(e => { if (!abort.signal.aborted) setResultado({ clave, error: e instanceof Error ? e.message : 'No se pudo cargar el historial de pendientes.' }) })
    return () => abort.abort()
  }, [abierto, padronId, pagina, clave])

  return <details className="space-y-3 text-sm" open={abierto} onToggle={evento => setAbierto(evento.currentTarget.open)}>
    <summary className="cursor-pointer font-semibold">Historial de consultas de pendientes</summary>
    {abierto && <>
      <p className="text-xs text-muted-foreground">Cada consulta conserva su resultado. Una misma versión indica que se reutilizó el JSON porque su contenido no cambió o volvió a un contenido anterior.</p>
      {!datos && !error && <p role="status">Cargando historial…</p>}
      {error && <div role="alert" className="text-destructive">{error} <Button size="sm" variant="outline" onClick={() => setIntento(i => i + 1)}>Reintentar historial</Button></div>}
      {datos && <>
        {datos.total === 0 && <p>No hay consultas de pendientes registradas para este padrón.</p>}
        <ul className="divide-y divide-border">{datos.data.map(consulta => <li key={consulta.id} className="space-y-2 py-3">
          <p className="font-medium">{formatearFechaHora(consulta.fecha)} · Versión n.º {consulta.version_id}</p>
          <p className="text-xs text-muted-foreground">Importación n.º {consulta.importacion_id}{consulta.ejecucion_id !== null && ` · Ejecución n.º ${consulta.ejecucion_id}`}{consulta.parcial && ' · Carga parcial'}</p>
          <p className="text-xs">{consulta.resultado === 'pendiente' ? 'Pendiente de guardar' : consulta.resultado === 'sin_cambios' ? 'Sin cambios en los datos operativos' : 'Datos guardados'}</p>
          {consulta.documentos_ficticios && <p className="text-xs text-muted-foreground">Consulta realizada en modo de documentos ficticios.</p>}
          {consulta.incidencias.length > 0 && <ul className="list-disc pl-4 text-xs">{consulta.incidencias.map((incidencia, i) => <li key={i}>{incidencia}</li>)}</ul>}
          <details>
            <summary className="cursor-pointer text-xs underline underline-offset-2">Ver JSON de esta consulta</summary>
            <p className="my-2 break-all text-xs text-muted-foreground">{consulta.endpoint}</p>
            <pre className="max-h-64 overflow-auto whitespace-pre-wrap break-all rounded-sm bg-muted p-3 text-xs" tabIndex={0} aria-label={`JSON de la consulta ${consulta.id}`}>{consulta.datos_json}</pre>
          </details>
        </li>)}</ul>
        {datos.last_page > 1 && <nav aria-label="Páginas del historial de pendientes" className="flex flex-wrap items-center gap-2">
          <Button size="sm" variant="outline" disabled={pagina <= 1} onClick={() => setPagina(p => p - 1)}>Anterior</Button>
          <span className="text-xs">Página {datos.current_page} de {datos.last_page}</span>
          <Button size="sm" variant="outline" disabled={pagina >= datos.last_page} onClick={() => setPagina(p => p + 1)}>Siguiente</Button>
        </nav>}
      </>}
    </>}
  </details>
}

import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero, formatearFecha } from '@/shared/lib/formato'
import { listarMuestras } from './api/seguimiento'
import { CrearMuestraPanel } from './components/CrearMuestraPanel'
import type { Muestra } from './types/seguimiento'

const COLUMNAS = ['Muestra', 'Criterio', 'Padrones', 'Cortes', 'Último corte', 'Estado']

export function SeguimientoPage() {
  const { puede } = useAuth()
  const navegar = useNavigate()
  const [muestras, setMuestras] = useState<Muestra[]>([])
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [creando, setCreando] = useState(false)

  useEffect(() => {
    let vigente = true
    listarMuestras()
      .then(filas => { if (vigente) setMuestras(filas) })
      .catch((e: unknown) => { if (vigente) setError(e instanceof Error ? e.message : 'No se pudieron cargar las muestras.') })
      .finally(() => { if (vigente) setCargando(false) })
    return () => { vigente = false }
  }, [])

  return (
    <div className="space-y-4">
      {puede('gestionar_seguimiento') && (
        <div className="flex justify-end">
          <Button onClick={() => setCreando(true)}>Nueva muestra</Button>
        </div>
      )}
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      <div className="overflow-x-auto border-y border-border bg-card">
        <table className="w-full min-w-[44rem] border-collapse text-sm">
          <thead>
            <tr className="border-b border-border">
              {COLUMNAS.map(titulo => <th key={titulo} scope="col" className="whitespace-nowrap px-2.5 py-2.5 text-left text-xs font-medium text-muted-foreground">{titulo}</th>)}
            </tr>
          </thead>
          <tbody>
            {cargando && Array.from({ length: 4 }).map((_, i) => (
              <tr key={i} className="border-b border-border last:border-b-0">
                {COLUMNAS.map(c => <td key={c} className="px-2.5 py-3"><Skeleton className="h-3.5 w-full" /></td>)}
              </tr>
            ))}
            {!cargando && !error && muestras.length === 0 && (
              <tr>
                <td colSpan={COLUMNAS.length} className="px-3 py-12 text-center">
                  <p className="font-medium">Todavía no hay muestras.</p>
                </td>
              </tr>
            )}
            {!cargando && muestras.map(muestra => (
              <tr key={muestra.id} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
                <td className="px-2.5 py-2.5 font-medium">
                  <Link className="underline-offset-2 hover:underline" to={`/seguimiento/${muestra.id}`}>{muestra.nombre}</Link>
                </td>
                <td className="px-2.5 py-2.5 text-muted-foreground">
                  {muestra.criterio.tipo === 'rango'
                    ? `Inicio de la mora: ${formatearFecha(muestra.criterio.desde)} a ${formatearFecha(muestra.criterio.hasta)}`
                    : 'Selección individual'}
                </td>
                <td className="px-2.5 py-2.5 tabular-nums">{formatearEntero(muestra.padrones_count)}</td>
                <td className="px-2.5 py-2.5 tabular-nums">{formatearEntero(muestra.cortes_count)}</td>
                <td className="px-2.5 py-2.5 tabular-nums">{formatearFecha(muestra.ultimo_corte)}</td>
                <td className="px-2.5 py-2.5"><Badge variant="outline" className="rounded-sm">{muestra.estado === 'activa' ? 'Activa' : 'Archivada'}</Badge></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {creando && <CrearMuestraPanel abierto onCerrar={() => setCreando(false)} onCreada={muestra => navegar(`/seguimiento/${muestra.id}`)} />}
    </div>
  )
}

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { formatearFechaHora } from '@/shared/lib/formato'
import { etiquetaEstado, etiquetaOperacionAuditoria, etiquetaEntidadAuditoria } from '@/shared/lib/etiquetas'
import type { RegistroAuditoria, ResultadoAuditoria } from '../types/auditoria'

const COLUMNAS: { titulo: string; oculto?: boolean }[] = [
  { titulo: 'Fecha y hora' },
  { titulo: 'Usuario' },
  { titulo: 'Operación' },
  { titulo: 'Registro afectado' },
  { titulo: 'Resultado' },
  { titulo: 'Detalle', oculto: true }
]

export function ResultadoBadge({ resultado }: { resultado: ResultadoAuditoria }) {
  return (
    <Badge variant={resultado === 'FALLIDA' ? 'destructive' : 'outline'} className="rounded-sm">
      {resultado === 'FALLIDA' ? 'Fallida' : 'Exitosa'}
    </Badge>
  )
}

export function TablaAuditoria({ filas, cargando, onVerDetalle }: { filas: RegistroAuditoria[]; cargando: boolean; onVerDetalle: (id: number) => void }) {
  return (
    <div className="max-h-[calc(100svh-13rem)] overflow-auto rounded-sm border border-border bg-card">
      <table className="w-full min-w-[48rem] border-collapse text-sm">
        <thead>
          <tr className="sticky top-0 z-10 border-b border-border bg-card">
            {COLUMNAS.map(({ titulo, oculto }) => (
              <th key={titulo} scope="col" className="whitespace-nowrap px-2.5 py-2.5 text-left text-xs font-medium text-muted-foreground">
                {oculto ? <span className="sr-only">{titulo}</span> : titulo}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {cargando && Array.from({ length: 8 }).map((_, i) => (
            <tr key={i} className="border-b border-border last:border-b-0">
              {COLUMNAS.map(c => (
                <td key={c.titulo} className="px-2.5 py-3">
                  <Skeleton className="h-3.5 w-full" />
                </td>
              ))}
            </tr>
          ))}
          {!cargando && filas.length === 0 && (
            <tr>
              <td colSpan={COLUMNAS.length} className="px-3 py-12 text-center">
                <p className="font-medium">No hay operaciones registradas con estos filtros.</p>
                <p className="mt-1 text-sm text-muted-foreground">Probá con otro período o quitá alguno de los filtros aplicados.</p>
              </td>
            </tr>
          )}
          {!cargando && filas.map(fila => (
            <tr key={fila.id} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
              <td className="px-2.5 py-2.5 align-top">
                <span className="whitespace-nowrap tabular-nums">{formatearFechaHora(fila.fecha_hora)}</span>
              </td>
              <td className="px-2.5 py-2.5 align-top">
                {fila.usuario?.nombre ?? 'Sistema o sin usuario'}
              </td>
              <td className="px-2.5 py-2.5 align-top">
                <div>{etiquetaOperacionAuditoria(fila.tipo_operacion)}</div>
                {fila.accion && <div className="text-xs text-muted-foreground">{etiquetaEstado(fila.accion)}</div>}
              </td>
              <td className="px-2.5 py-2.5 align-top">
                <div>{etiquetaEntidadAuditoria(fila.entidad)}</div>
                {fila.entidad_id !== null && <div className="font-mono text-xs text-muted-foreground">#{fila.entidad_id}</div>}
              </td>
              <td className="px-2.5 py-2.5 align-top">
                <ResultadoBadge resultado={fila.resultado} />
              </td>
              <td className="px-2.5 py-2 text-right align-top">
                <Button variant="ghost" size="sm" className="h-7 rounded-sm" onClick={() => onVerDetalle(fila.id)} aria-label={`Ver detalle de la operación del ${formatearFechaHora(fila.fecha_hora)}`}>
                  Ver detalle
                </Button>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

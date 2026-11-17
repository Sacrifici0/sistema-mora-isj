import { CheckCircle, CircleNotch, WarningCircle } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import { formatearEntero } from '@/shared/lib/formato'
import { cn } from '@/shared/lib/utils'
import { estadosImportacion, type ResultadoOrigen } from '../ejecuciones'

const variantes: Record<string, 'exito' | 'advertencia' | 'peligro' | 'secondary'> = {
  ok: 'exito', con_incidencias: 'advertencia', error: 'peligro',
}

/** Verde completada, ámbar con incidencias, rojo con error; el resto, neutro. */
export function EstadoImportacion({ estado }: { estado: string }) {
  return <Badge variant={variantes[estado] ?? 'secondary'}>
    {estado === 'ok' && <CheckCircle aria-hidden />}
    {['error', 'con_incidencias'].includes(estado) && <WarningCircle aria-hidden />}
    {estadosImportacion[estado] ?? 'Estado no disponible'}
  </Badge>
}

export function ResumenOrigen({ nombre, origen, detenida = false }: { nombre: string; origen: ResultadoOrigen; detenida?: boolean }) {
  const trabajando = !detenida && ['procesando', 'consultando'].includes(origen.estado)
  const finalizada = ['ok', 'con_incidencias'].includes(origen.estado)
  const revisadas = origen.resumen?.revisadas ?? (finalizada ? origen.resumen?.recibidas : undefined)
  const total = origen.total ?? (finalizada ? origen.resumen?.recibidas : undefined)
  const porcentaje = total != null && revisadas != null ? (total === 0 ? (finalizada ? 100 : 0) : Math.min(100, Math.floor(revisadas / total * 100))) : undefined
  return <section aria-label={nombre} className="min-w-0 space-y-5 p-5 sm:p-6">
    <div className="flex flex-wrap items-center justify-between gap-2">
      <h3 className="flex items-center gap-2 text-base font-semibold">{trabajando && <CircleNotch className="size-4 animate-spin motion-reduce:animate-none text-marca-texto" aria-hidden />}{nombre}</h3>
      <EstadoImportacion estado={origen.estado} />
    </div>
    <div className="space-y-2">
      <div className="flex justify-between gap-3 text-sm tabular-nums">
        <span className="text-muted-foreground">{revisadas != null ? `${formatearEntero(revisadas)}${total != null ? ` de ${formatearEntero(total)}` : ''} revisados` : trabajando ? 'Consultando pendientes…' : origen.estado === 'pendiente' ? 'Esperando su turno' : 'Sin avance informado'}</span>
        {porcentaje != null && <span className="font-semibold">{porcentaje}%</span>}
      </div>
      <div role="progressbar" aria-label={`Avance de ${nombre}`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={porcentaje}
        aria-valuetext={porcentaje != null ? `${porcentaje}% revisado` : trabajando ? 'Consultando pendientes' : 'Sin avance informado'}
        className="h-2 overflow-hidden rounded-full bg-secondary">
        <div className={cn('h-full rounded-full transition-[width] duration-500 motion-reduce:transition-none',
          origen.estado === 'cancelada' ? 'bg-muted-foreground' : 'bg-marca',
          trabajando && porcentaje == null && 'w-1/3 animate-pulse motion-reduce:animate-none')}
          style={porcentaje != null ? { width: `${porcentaje}%` } : trabajando ? undefined : { width: 0 }} />
      </div>
    </div>
    {origen.resumen && <dl className="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3">
      {([
        ['Guardados', origen.resumen.procesadas], ['Creados', origen.resumen.creadas], ['Actualizados', origen.resumen.actualizadas],
        ['Sin cambios', origen.resumen.sin_cambios], ['Con incidencias', origen.resumen.con_incidencias], ['Recibidos', origen.resumen.recibidas],
      ] as const).map(([etiqueta, valor]) => <div key={etiqueta}>
        <dt className="text-xs text-muted-foreground">{etiqueta}</dt>
        <dd className={cn('mt-1 text-lg font-medium tabular-nums', etiqueta === 'Con incidencias' && valor > 0 && 'text-advertencia-texto')}>{formatearEntero(valor)}</dd>
      </div>)}
    </dl>}
    {origen.resumen?.avisos?.map((aviso, i) => <p key={i} className="flex gap-1.5 text-sm text-advertencia-texto"><WarningCircle className="mt-0.5 size-4 shrink-0" aria-hidden />{aviso}</p>)}
    {origen.error && <p className="text-sm text-destructive">{origen.error}</p>}
    {origen.evaluacion_ausencias && <p className="text-xs text-muted-foreground">{({
      aplicada: 'Presencias, ausencias y reapariciones evaluadas para este origen.',
      bloqueada_identidad: 'No se detectaron nuevas ausencias: hay registros sin CM válido. Se conservaron las presencias identificables.',
      bloqueada_duplicados: 'No se detectaron nuevas ausencias: hay CM repetidos y no se puede acreditar la integridad de la descarga.',
      omitida_parcial: 'La carga limitada no evalúa ausencias ni reapariciones.',
      omitida_obsoleta: 'No se evaluaron ausencias: existe una consulta posterior de este origen.',
      no_evaluada: 'No se evaluaron ausencias en esta importación.',
    } as Record<string, string>)[origen.evaluacion_ausencias] ?? 'Evaluación de ausencias no disponible.'}</p>}
  </section>
}

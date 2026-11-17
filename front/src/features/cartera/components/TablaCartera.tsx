import { Link } from 'react-router'
import { Coins, Eye, NotePencil } from '@phosphor-icons/react'
import { useAuth } from '@/shared/auth/useAuth'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearDiasMora, formatearEntero, formatearFecha } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { etiquetaTipoPadron } from '@/shared/lib/etiquetas'
import type { FilaCartera } from '../types/cartera'

/** Cada celda agrupa un dato principal con su contexto, para que la tabla entre en una notebook. */
const COLUMNAS: { titulo: string; derecha?: boolean; oculto?: boolean }[] = [
  { titulo: 'Padrón' },
  { titulo: 'Contribuyente' },
  { titulo: 'Clasificación del deudor' },
  { titulo: 'Segmento' },
  { titulo: 'Acción sugerida' },
  { titulo: 'Deuda vencida', derecha: true },
  { titulo: 'Última gestión' },
  { titulo: 'Situación' },
  { titulo: 'Acciones', oculto: true },
]

/** Color del segmento según el nivel del rango de mora (1 temprana, 3 tardía). */
const colorSegmento: Record<number, string> = {
  1: 'text-mora-temprana border-mora-temprana/40',
  2: 'text-mora-inicial border-mora-inicial/40',
  3: 'text-mora-tardia border-mora-tardia/50',
}

const accionConCanal = ({ nombre, canal }: FilaCartera['acciones_sugeridas'][number]) => canal ? `${nombre} · ${canal}` : nombre

function AccionSugerida({ fila }: { fila: FilaCartera }) {
  if (fila.segmentos_mora.length === 0) return <span className="text-muted-foreground">{SIN_DATO}</span>
  const [primera, ...resto] = fila.acciones_sugeridas
  if (!primera) return <span className="text-xs text-muted-foreground">Sin acción configurada</span>
  return (
    <span className="flex max-w-[13rem] items-center gap-1.5">
      <span className="truncate">{accionConCanal(primera)}</span>
      {resto.length > 0 && (
        <Tooltip>
          <TooltipTrigger
            type="button"
            aria-label={`${resto.length} acciones más: ${resto.map(accionConCanal).join(', ')}`}
            className="shrink-0 rounded-sm border border-border px-1 text-xs leading-5 text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
          >
            +{resto.length}
          </TooltipTrigger>
          <TooltipContent>
            <ul className="space-y-0.5">{fila.acciones_sugeridas.map((accion, i) => <li key={i}>{accionConCanal(accion)}</li>)}</ul>
          </TooltipContent>
        </Tooltip>
      )}
    </span>
  )
}

type Props = {
  pagadas?: boolean
  filas: FilaCartera[]
  cargando: boolean
  onVerDetalle: (id: number) => void
  onGestionar: (id: number) => void
}

export function TablaCartera({ filas, cargando, pagadas = false, onVerDetalle, onGestionar }: Props) {
  const { puede } = useAuth()
  return (
    <div className="cartera-tabla overflow-auto border-t border-border bg-card">
      <table className="w-full min-w-[62rem] border-collapse text-sm">
        <thead className="tabla-encabezado">
          <tr>
            {COLUMNAS.map(({ titulo, derecha, oculto }) => (
              <th
                key={titulo}
                scope="col"
                className={cn(
                  'whitespace-nowrap px-2.5 py-2.5 text-left',
                  derecha && 'text-right',
                )}
              >
                {oculto ? <span className="sr-only">{titulo}</span> : pagadas && titulo === 'Deuda vencida' ? 'Último importe informado' : titulo}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {cargando &&
            Array.from({ length: 8 }).map((_, i) => (
              <tr key={i} className="border-b border-border last:border-b-0">
                {COLUMNAS.map(({ titulo }) => (
                  <td key={titulo} className="px-2.5 py-3">
                    <Skeleton className="h-3.5 w-full" />
                    <Skeleton className="mt-2 h-3 w-2/3" />
                  </td>
                ))}
              </tr>
            ))}

          {!cargando && filas.length === 0 && (
            <tr>
              <td colSpan={COLUMNAS.length} className="px-3 py-12 text-center">
                <p className="font-medium">No hay deudas que coincidan con los filtros.</p>
                <p className="mt-1 text-sm text-muted-foreground">
                  Probá con otra búsqueda o quitá alguno de los filtros aplicados.
                </p>
              </td>
            </tr>
          )}

          {!cargando &&
            filas.map((fila) => (
              <tr key={fila.id} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
                <td className="whitespace-nowrap px-2.5 py-2.5">
                  <span className="block font-mono text-xs">CM {fila.cm}</span>
                  {fila.revision_pendientes_abierta && <span className="block text-xs font-medium text-amber-800 dark:text-amber-300">{fila.ausencia_detectada_en ? 'Requiere revisión: no informado' : 'Requiere revisión por reaparición'}</span>}
                  <span className="block text-xs text-muted-foreground">{fila.numero_padron ? `Padrón ${fila.numero_padron}` : fila.matricula ?? SIN_DATO}</span>
                  <span className="block text-xs text-muted-foreground">{fila.institucional ? fila.pad_tipo ?? SIN_DATO : etiquetaTipoPadron(fila.pad_tipo)}</span>
                </td>

                <td className="px-2.5 py-2.5">
                  {fila.contribuyente.id !== null ? <Link
                    to={`/contribuyentes/${fila.contribuyente.id}`}
                    className="block max-w-[12rem] truncate font-medium underline-offset-2 hover:text-marca-texto hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                  >
                    {fila.contribuyente.nombre ?? 'Nombre no informado'}
                  </Link> : <span className="text-muted-foreground">Persona pendiente de vinculación</span>}
                  <span className="block font-mono text-xs text-muted-foreground">{fila.contribuyente.documento ?? fila.contribuyente.codigo ?? SIN_DATO}</span>
                </td>

                <td className="px-2.5 py-2.5">
                  {fila.clasificaciones_deudor.length > 0
                    ? <ul className="space-y-1">{fila.clasificaciones_deudor.map(clase => <li key={clase.codigo} className="font-medium">{clase.nombre} · {clase.segmento?.nombre ?? 'Sin segmento'}</li>)}</ul>
                    : <span className="block text-muted-foreground">{fila.clasificacion_explicacion.motivo ?? 'Sin clasificación'}</span>}
                  <span className="block whitespace-nowrap">{fila.tributo?.nombre ?? (fila.tributos_informados ? `Códigos: ${fila.tributos_informados}` : SIN_DATO)}</span>
                  <span className="block text-xs text-muted-foreground">{fila.fuente?.nombre ?? SIN_DATO}</span>
                </td>

                <td className="whitespace-nowrap px-2.5 py-2.5">
                  {fila.segmentos_mora.length > 0 ? (
                    <>
                      {fila.segmentos_mora.map(segmento => (
                      <span
                        key={segmento.nivel}
                        className={cn(
                          'inline-block rounded-sm border px-1.5 text-xs leading-5',
                           colorSegmento[segmento.nivel] ?? 'border-border text-muted-foreground',
                        )}
                      >
                         {segmento.nombre}
                      </span>
                      ))}
                      <span className="block text-xs text-muted-foreground tabular-nums">
                        {formatearDiasMora(fila.dias_mora)}
                      </span>
                    </>
                  ) : (
                    'Sin segmento de mora'
                  )}
                </td>

                <td className="px-2.5 py-2.5 text-xs">
                  <AccionSugerida fila={fila} />
                </td>

                <td className="whitespace-nowrap px-2.5 py-2.5 text-right">
                  <span className="block font-medium tabular-nums">{formatearImporte(fila.importe_vencido)}</span>
                  <span className="block text-xs text-muted-foreground">
                    {fila.institucional && fila.facturas === 0 ? 'Desglose no disponible' : fila.facturas === 1 ? '1 factura local' : `${formatearEntero(fila.facturas)} facturas locales`}
                  </span>
                </td>

                <td className="whitespace-nowrap px-2.5 py-2.5 text-xs tabular-nums text-muted-foreground">
                  {formatearFecha(fila.ultima_gestion)}
                </td>

                <td className="whitespace-nowrap px-2.5 py-2.5 text-xs">
                  {fila.tiene_pagos_informados && <Tooltip>
                    <TooltipTrigger asChild><button type="button" onClick={() => onVerDetalle(fila.id)} aria-label="Ver cobros informados" className="mb-1 inline-flex items-center gap-1 rounded-sm text-marca-texto focus-visible:outline-2 focus-visible:outline-ring"><Coins className="size-4" aria-hidden />Cobros informados</button></TooltipTrigger>
                    <TooltipContent>Hay cobros con motivo PAGO. No se descuentan del saldo institucional ni confirman por sí solos la cancelación total.</TooltipContent>
                  </Tooltip>}
                  {fila.estado === 'pagada' && <span className="block font-medium text-emerald-700 dark:text-emerald-400">Pagada · {formatearFecha(fila.pago_confirmado_en ?? null)}<span className="block font-normal">{fila.pago_confirmado_por ?? 'Sin confirmación registrada'}</span></span>}
                  <span className={cn('block', !fila.tiene_contacto && 'text-muted-foreground')}>
                    {fila.tiene_contacto ? 'Con contacto operativo' : 'Sin contacto operativo'}
                  </span>
                  <span className={cn('block', !fila.tiene_convenio && 'text-muted-foreground')}>
                    {fila.tiene_convenio ? 'Convenio local vigente' : 'Sin convenio local vigente'}
                  </span>
                  {fila.institucional && <span className="block text-muted-foreground">Convenio informado: {fila.convenio_informado === 'SI' ? 'Sí' : fila.convenio_informado === 'NO' ? 'No' : SIN_DATO}</span>}
                </td>

                <td className="whitespace-nowrap px-2.5 py-2.5 text-right">
                  <div className="flex items-center justify-end gap-1">
                    <Button
                      variant="ghost"
                      size="sm"
                      className="h-7 rounded-sm text-xs"
                      onClick={() => onVerDetalle(fila.id)}
                    >
                      <Eye aria-hidden />
                      Ver detalle
                    </Button>

                    {fila.estado !== 'pagada' && puede('registrar_acciones') && <Button
                      variant="outline"
                      size="sm"
                      className="h-7 rounded-sm text-xs"
                      onClick={() => onGestionar(fila.id)}
                    >
                      <NotePencil aria-hidden />
                      Gestionar
                    </Button>}
                  </div>
                </td>
              </tr>
            ))}
        </tbody>
      </table>
    </div>
  )
}

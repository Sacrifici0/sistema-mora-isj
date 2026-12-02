import { useState } from 'react'
import {
  Money,
  MagnifyingGlass,
  CircleNotch,
  CheckCircle,
  Info,
  WarningCircle,
  ArrowClockwise,
} from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { consultarCobrosGestion } from '../api/gestiones'
import type {
  RespuestaCobrosGestion,
} from '../types/gestiones'
import { formatearFecha } from '@/shared/lib/formato'
import {
  formatearImporteInformado,
} from '@/shared/lib/decimal'

type Props = {
  gestionId: number
}

function describirPeriodo(
  cantidad: number,
  unidad: 'dias' | 'semanas' | 'meses'
): string {
  const nombres = {
    dias: ['día', 'días'],
    semanas: ['semana', 'semanas'],
    meses: ['mes', 'meses'],
  }

  return `${cantidad} ${
    nombres[unidad][cantidad === 1 ? 0 : 1]
  }`
}

export function CobrosGestion({ gestionId }: Props) {
  const [resultado, setResultado] =
    useState<RespuestaCobrosGestion | null>(null)

  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [mostrarDetalle, setMostrarDetalle] = useState(false)

  async function consultar() {
    if (cargando) return

    setCargando(true)
    setError(null)
    setResultado(null)
    setMostrarDetalle(false)

    try {
      const respuesta = await consultarCobrosGestion(gestionId)

      setResultado(respuesta)
    } catch (e: unknown) {
      setError(
        e instanceof Error
          ? e.message
          : 'No se pudieron consultar los cobros.'
      )
    } finally {
      setCargando(false)
    }
  }

  return (
    <section className="space-y-3">
      <h3 className="font-semibold">
        Seguimiento de cobros
      </h3>

      {!resultado && !error && (
        <p className="text-sm text-muted-foreground">
    Consultá si se registraron pagos en el padrón
    dentro del período de seguimiento configurado.
</p>
      )}

      {error && (
        <div
          role="alert"
          className="flex items-start gap-2 rounded-md
                     border border-destructive/30 p-3
                     text-sm text-destructive"
        >
          <WarningCircle size={20} className="shrink-0" />
          <span>{error}</span>
        </div>
      )}

      {resultado && (
        <div className="space-y-3 rounded-md border p-3">

          <div className="space-y-1 text-sm
                text-muted-foreground">

  <p>CM: {resultado.cm}</p>

  <p>
    Seguimiento configurado:{' '}
    {describirPeriodo(
      resultado.periodo_seguimiento.cantidad,
      resultado.periodo_seguimiento.unidad
    )}
  </p>

  <p>
    Período consultado:{' '}
    {formatearFecha(resultado.desde)}
    {' — '}
    {formatearFecha(resultado.hasta)}
  </p>

  <p>
    Fecha límite del seguimiento:{' '}
    {formatearFecha(resultado.fecha_limite)}
  </p>

</div>

          {resultado.estado === 'PAGO_POSTERIOR' && (
            <div className="flex items-start gap-2
                            text-sm text-emerald-500">
              <CheckCircle size={20} className="shrink-0" />
              <span>
                Se registró un pago después de la gestión.
              </span>
            </div>
          )}

          {resultado.estado === 'SIN_COBROS' && (
            <div className="flex items-start gap-2 text-sm
                            text-muted-foreground">
              <Info size={20} className="shrink-0" />
              <span>
                No se encontraron cobros en el período
                consultado.
              </span>
            </div>
          )}

          {resultado.estado === 'HORARIO_INDETERMINADO' && (
            <div className="flex items-start gap-2
                            text-sm text-amber-500">
              <WarningCircle
                size={20}
                className="shrink-0"
              />
              <span>
                Se encontró un pago el mismo día de la
                gestión, pero no se puede determinar
                si fue posterior.
              </span>
            </div>
          )}

          {resultado.estado === 'COBRO_INFORMADO' && (
            <div className="flex items-start gap-2
                            text-sm text-amber-500">
              <WarningCircle
                size={20}
                className="shrink-0"
              />
              <span>
                Existe un cobro informado, pero no permite
                confirmar un pago posterior a la gestión.
              </span>
            </div>
          )}

          {resultado.cobros.length > 0 && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              aria-expanded={mostrarDetalle}
              onClick={() => setMostrarDetalle(v => !v)}
            >
              <Money aria-hidden />

              {mostrarDetalle
                ? 'Ocultar detalle'
                : 'Ver detalle del cobro'}
            </Button>
          )}

          {mostrarDetalle && (
            <div className="space-y-3">
              {resultado.cobros.map(cobro => (
                <div
                  key={`${cobro.numero_cobro}-${cobro.fecha_cobro}`}
                  className="space-y-2 rounded-md border p-3
                             text-sm"
                >
                  <p className="font-medium">
                    Factura N.º {cobro.numero_cobro}
                  </p>

                  <p>
                    Fecha: {formatearFecha(cobro.fecha_cobro)}
                  </p>

                  <p>
                    Hora: {cobro.hora_cobro ?? 'No informada'}
                  </p>

                  <p>
                    Importe:{' '}
                    {cobro.importe_informado === null
                      ? 'No informado'
                      : formatearImporteInformado(
                          cobro.importe_informado
                        )}
                  </p>

                  <p>
                    Motivo:{' '}
                    {cobro.motivo_anulacion ?? 'No informado'}
                  </p>
                </div>
              ))}
            </div>
          )}

          <p className="text-xs text-muted-foreground">
  El seguimiento se calcula desde la fecha de la gestión
  según el período configurado, sin superar el día actual.
  La consulta informa el último cobro del padrón dentro
  del período consultado. Un pago posterior no implica
  necesariamente que sea consecuencia de la gestión.
</p>
        </div>
      )}

      <Button
        type="button"
        variant="outline"
        size="sm"
        disabled={cargando}
        onClick={consultar}
      >
        {cargando ? (
          <CircleNotch
            className="animate-spin"
            aria-hidden
          />
        ) : resultado || error ? (
          <ArrowClockwise aria-hidden />
        ) : (
          <MagnifyingGlass aria-hidden />
        )}

        {cargando
          ? 'Consultando cobros...'
          : error
            ? 'Reintentar consulta'
            : resultado
              ? 'Volver a consultar'
              : 'Ver cobros'}
      </Button>
    </section>
  )
}
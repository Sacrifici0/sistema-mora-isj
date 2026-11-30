import {
  ArrowClockwise,
  DownloadSimple,
  FileXls,
  SpinnerGap,
} from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'

import { useAuth } from '@/shared/auth/useAuth'

import {
  formatearEntero,
} from '@/shared/lib/formato'

import { useReportes } from '../api/useReportes'

import type {
  ParametrosReporte,
  TipoReporte,
} from '../types/reporte'

type Props = {
  tipo: TipoReporte
  parametros: ParametrosReporte
  deshabilitado?: boolean
}

const TITULOS: Record<TipoReporte, string> = {
  cartera: 'cartera',
  gestiones: 'gestiones realizadas',
  seguimiento: 'seguimiento de cartera',
}

export function BotonExportarReporte(props: Props) {
  const { usuario, puede } = useAuth()

  const autorizado =
    usuario?.estado === 'activo' &&
    !usuario.debe_cambiar_password &&
    (
      props.tipo === 'cartera'
        ? puede('ver_cartera')
        : props.tipo === 'gestiones'
          ? puede('ver_cartera') &&
            puede('exportar')
          : puede('ver_seguimiento') &&
            puede('exportar')
    )

  if (!autorizado || !usuario) return null

  return (
    <Exportador
      key={`${usuario.id}:${props.tipo}`}
      {...props}
    />
  )
}

function Exportador({
  tipo,
  parametros,
  deshabilitado = false,
}: Props) {
  const {
    reporte,
    cargando,
    solicitando,
    descargando,
    enCurso,
    disponible,
    error,
    errorConsulta,
    generar,
    descargar,
    actualizar,
  } = useReportes(tipo)

  const generando = solicitando || enCurso

  const ocupado =
    cargando ||
    generando ||
    descargando

  const expirado =
    reporte?.estado === 'expirado' ||
    (
      reporte?.estado === 'completado' &&
      !disponible
    )

  return (
    <div className="flex flex-col items-end gap-2">
      <div className="flex flex-wrap items-center justify-end gap-2">
        {disponible && (
          <Button
            type="button"
            variant="outline"
            className="h-10 gap-2"
            disabled={ocupado || deshabilitado}
            onClick={() => void generar(parametros)}
          >
            <ArrowClockwise aria-hidden />
            Generar nuevo
          </Button>
        )}

        <Button
          type="button"
          className="h-10 gap-2 font-semibold"
          disabled={
            ocupado ||
            (!disponible && deshabilitado) ||
            (!reporte && !!errorConsulta)
          }
          onClick={() => {
            if (disponible) {
              void descargar()
            } else {
              void generar(parametros)
            }
          }}
          aria-label={
            disponible
              ? `Descargar reporte de ${TITULOS[tipo]}`
              : `Exportar reporte de ${TITULOS[tipo]}`
          }
        >
          {ocupado ? (
            <SpinnerGap
              className="animate-spin motion-reduce:animate-none"
              aria-hidden
            />
          ) : disponible ? (
            <DownloadSimple aria-hidden />
          ) : (
            <FileXls aria-hidden />
          )}

          {cargando
            ? 'Cargando...'
            : generando
              ? 'Generando Excel...'
              : descargando
                ? 'Descargando...'
                : disponible
                  ? 'Descargar Excel'
                  : reporte?.estado === 'fallido'
                    ? 'Reintentar exportación'
                    : 'Exportar Excel'}
        </Button>
      </div>

      <div
        role="status"
        className="max-w-md text-right text-xs text-muted-foreground"
      >
        {generando && (
          <p>
            Podés continuar trabajando mientras
            se genera el reporte.
          </p>
        )}

        {disponible && (
          <p>
            Último reporte generado
            {reporte?.cantidad_registros != null &&
              ` · ${formatearEntero(
                reporte.cantidad_registros
              )} registros`}
            . Generá uno nuevo para aplicar
            los filtros actuales.
          </p>
        )}

        {expirado && (
          <p>
            El reporte anterior expiró.
            Podés generar uno nuevo.
          </p>
        )}
      </div>

      {reporte?.estado === 'fallido' && (
        <p
          role="alert"
          className="max-w-md text-right text-xs text-destructive"
        >
          {reporte.error ??
            'No se pudo generar el reporte.'}
        </p>
      )}

      {error && (
        <p
          role="alert"
          className="max-w-md text-right text-xs text-destructive"
        >
          {error}
        </p>
      )}

      {errorConsulta && (
        <div className="flex items-center justify-end gap-2">
          <p className="text-xs text-destructive">
            {errorConsulta}
          </p>

          <Button
            type="button"
            variant="outline"
            size="sm"
            disabled={solicitando || descargando}
            onClick={actualizar}
          >
            <ArrowClockwise aria-hidden />
            Actualizar
          </Button>
        </div>
      )}
    </div>
  )
}
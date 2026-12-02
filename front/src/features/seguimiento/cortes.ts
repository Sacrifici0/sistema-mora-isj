import type { Corte } from './types/seguimiento'

export type VistaCortes = 'mensual' | 'cuatrimestral'

type CorteBase = {
  id: number
  fecha_corte: string
  fecha_programada?: string | null
  tipo: string
}

export function esCierreCuatrimestre(
  corte: CorteBase
): boolean {
  const fechaPeriodo =
    corte.fecha_programada ?? corte.fecha_corte

  return corte.tipo === 'automatico'
    && ['04', '08', '12'].includes(
      fechaPeriodo.slice(5, 7)
    )
}

export function esCorteRecuperado(
  corte: Corte
): boolean {
  return corte.tipo === 'automatico'
    && corte.fecha_programada !== null
    && corte.fecha_programada < corte.fecha_corte
}


export function cortesDeVista<T extends CorteBase>(
  cortes: T[],
  vista: VistaCortes
): T[] {
  return vista === 'cuatrimestral'
    ? cortes.filter(esCierreCuatrimestre)
    : cortes
}

export function formatearFechaHora(
  fecha: string
): string {
  return new Intl.DateTimeFormat('es-UY', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'America/Montevideo',
  }).format(new Date(fecha))
}

export function etiquetaCorte(corte: Corte): string {
  const tipo = corte.tipo === 'automatico'
    ? 'Automático'
    : 'Manual'

  const fecha = formatearFechaHora(
    corte.generado_en
  )

  if (
    esCorteRecuperado(corte)
    && corte.fecha_programada
  ) {
    const [anio, mes, dia] =
      corte.fecha_programada.split('-')

    return `${fecha} · Automático recuperado · Cierre ${dia}/${mes}/${anio} · #${corte.id}`
  }

  return `${fecha} · ${tipo} · #${corte.id}`
}

export function fechaReferenciaCorte(
  corte: Corte
): string {
  const fechas = corte.importaciones
    .map(i => i.fecha_inicio)
    .filter(fecha => Number.isFinite(Date.parse(fecha)))
    .map(fecha =>
      new Intl.DateTimeFormat('es-UY', {
        dateStyle: 'short',
        timeZone: 'America/Montevideo',
      }).format(new Date(fecha))
    )

  const unicas = [...new Set(fechas)]

  return unicas.length > 0
    ? unicas.join(' / ')
    : 'Sin referencia institucional'
}
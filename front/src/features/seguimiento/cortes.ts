export type VistaCortes = 'mensual' | 'cuatrimestral'

type CorteBase = { id: number; fecha_corte: string; tipo: string }

/** Los cuatrimestres no se guardan aparte: son los cierres de abril, agosto y diciembre. */
export function esCierreCuatrimestre(corte: CorteBase): boolean {
  return corte.tipo === 'automatico' && ['04', '08', '12'].includes(corte.fecha_corte.slice(5, 7))
}

export function cortesDeVista<T extends CorteBase>(cortes: T[], vista: VistaCortes): T[] {
  return vista === 'cuatrimestral' ? cortes.filter(esCierreCuatrimestre) : cortes
}

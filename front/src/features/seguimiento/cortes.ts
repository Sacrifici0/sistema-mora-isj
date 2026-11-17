export type VistaCortes = 'mensual' | 'cuatrimestral'

type CorteBase = { id: number; fecha_corte: string; tipo: string }

/** Los cuatrimestres no se guardan aparte: son los cierres de abril, agosto y diciembre. */
export function esCierreCuatrimestre(corte: CorteBase): boolean {
  return corte.tipo === 'automatico' && ['04', '08', '12'].includes(corte.fecha_corte.slice(5, 7))
}

export function cortesDeVista<T extends CorteBase>(cortes: T[], vista: VistaCortes): T[] {
  return vista === 'cuatrimestral' ? cortes.filter(esCierreCuatrimestre) : cortes
}

/** La API ordena del más nuevo al más viejo: los anteriores son los que siguen en la lista. */
export function cortesAnteriores<T extends CorteBase>(cortes: T[], hasta: number): T[] {
  const posicion = cortes.findIndex(corte => corte.id === hasta)
  return posicion === -1 ? [] : cortes.slice(posicion + 1)
}

export function parPorDefecto(cortes: CorteBase[]): { desde?: number; hasta?: number } {
  const [hasta, desde] = cortes
  return hasta && desde ? { hasta: hasta.id, desde: desde.id } : {}
}

/** Porcentaje entero; 0 si no hay base, para no dividir por cero. */
export const porcentaje = (valor: number, total: number) => total === 0 ? 0 : Math.round(valor / total * 100)

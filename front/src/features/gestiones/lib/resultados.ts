
export const RESULTADOS_GESTION = [
  { valor: 'PENDIENTE', etiqueta: 'Pendiente' },
  { valor: 'PAGO_REALIZADO', etiqueta: 'Pago realizado' },
  { valor: 'COMPROMISO_CUMPLIDO', etiqueta: 'Compromiso cumplido' },
  { valor: 'COMPROMISO_INCUMPLIDO', etiqueta: 'Compromiso incumplido' },
  { valor: 'SIN_RESULTADO', etiqueta: 'Sin resultado' },
  { valor: 'REQUIERE_SEGUIMIENTO', etiqueta: 'Requiere seguimiento' },
  { valor: 'DERIVADO', etiqueta: 'Derivado' },
] as const

export function etiquetaResultado(
  resultado: string | null | undefined
): string {
  if (!resultado) return 'Sin definir'

  return (
    RESULTADOS_GESTION.find(
      (opcion) => opcion.valor === resultado
    )?.etiqueta ?? resultado
  )
}

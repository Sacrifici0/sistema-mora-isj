const moneda = new Intl.NumberFormat('es-UY', {
  style: 'currency',
  currency: 'UYU',
  maximumFractionDigits: 0,
})

const entero = new Intl.NumberFormat('es-UY')

const fechaCorta = new Intl.DateTimeFormat('es-UY', { day: '2-digit', month: '2-digit', year: '2-digit' })

export const formatearImporte = (valor: number) => moneda.format(valor)
export const formatearEntero = (valor: number) => entero.format(valor)
/** Marcador para celdas sin dato (la skill prohibe el guion largo). */
export const SIN_DATO = 'n/d'

export const formatearFecha = (valor: string | null) =>
  valor ? fechaCorta.format(new Date(valor)) : SIN_DATO

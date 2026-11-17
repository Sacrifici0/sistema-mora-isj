const moneda = new Intl.NumberFormat('es-UY', {
  style: 'currency',
  currency: 'UYU',
  maximumFractionDigits: 0,
})

const entero = new Intl.NumberFormat('es-UY')

const fechaCorta = new Intl.DateTimeFormat('es-UY', { day: '2-digit', month: '2-digit', year: 'numeric' })
const fechaHora = new Intl.DateTimeFormat('es-UY', {
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
})

export const formatearImporte = (valor: number) => moneda.format(valor)
export const formatearEntero = (valor: number) => entero.format(valor)
/** Marcador para celdas sin dato (la skill prohibe el guion largo). */
export const SIN_DATO = 'n/d'

export const formatearFecha = (valor: string | null) =>
  valor ? fechaCorta.format(new Date(/^\d{4}-\d{2}-\d{2}$/.test(valor) ? `${valor}T12:00:00` : valor)) : SIN_DATO

/** Instante de la API (ISO en UTC) en hora local: "21/10/2026, 14:05". */
export const formatearFechaHora = (valor: string | null) =>
  valor ? fechaHora.format(new Date(valor)) : SIN_DATO

const anios = new Intl.NumberFormat('es-UY', { maximumFractionDigits: 1 })

/** Días de mora; más de 365 se muestran en años con un decimal ("1,5 años"). */
export const formatearDiasMora = (dias: number | null) => {
  if (dias === null) return 'Sin calcular'
  if (dias <= 365) return dias === 1 ? '1 día' : `${formatearEntero(dias)} días`
  const texto = anios.format(dias / 365)
  return texto === '1' ? '1 año' : `${texto} años`
}

const hora = new Intl.DateTimeFormat('es-UY', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })

/** Hora local de un instante de la API: "14:05". */
export const formatearHora = (valor: string | null) => (valor ? hora.format(new Date(valor)) : SIN_DATO)

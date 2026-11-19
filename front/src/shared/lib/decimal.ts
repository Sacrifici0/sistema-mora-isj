/** Presentación monetaria exacta del decimal recibido, sin conversión a punto flotante. */
function presentarDecimal(valor: string | null | undefined, prefijo: string): string {
  if (valor == null || !/^-?\d+(\.\d+)?$/.test(valor)) return '-'
  const negativo = valor.startsWith('-')
  const [entero = '', decimales = ''] = valor.replace(/^-/, '').split('.')
  const agrupado = entero.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')
  return `${negativo ? '-' : ''}${prefijo}${agrupado},${decimales.padEnd(2, '0')}`
}

export const formatearImporteInformado = (valor: string | null | undefined) => presentarDecimal(valor, '$ ')
export const formatearSinMoneda = (valor: string | null | undefined) => presentarDecimal(valor, '')

/** Suma de importes conocidos en centésimos, sin redondeo binario. */
export function sumarImportes(valores: (string | null)[]): string | null {
  const conocidos = valores.filter((valor): valor is string => valor !== null)
  if (!conocidos.length) return null
  let total = 0n
  for (const valor of conocidos) {
    if (!/^-?\d+(\.\d{1,2})?$/.test(valor)) return null
    const [entero = '', decimal = ''] = valor.replace(/^-/, '').split('.')
    const centesimos = BigInt(entero) * 100n + BigInt(decimal.padEnd(2, '0'))
    total += valor.startsWith('-') ? -centesimos : centesimos
  }
  const absoluto = total < 0n ? -total : total
  return `${total < 0n ? '-' : ''}${absoluto / 100n}.${String(absoluto % 100n).padStart(2, '0')}`
}

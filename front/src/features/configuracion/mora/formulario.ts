export function normalizarCodigos(texto: string): string[] {
  const valores = texto.trim().split(/[,;\s]+/).filter(Boolean)
  if (valores.length === 0 || valores.some(valor => !/^[0-9]{1,20}$/.test(valor))) {
    throw new Error('Ingresá códigos de 1 a 20 dígitos, separados por comas, espacios o punto y coma.')
  }
  const codigos = [...new Set(valores.map(valor => valor.replace(/^0+/, '') || '0'))].sort((a, b) => (a < b ? -1 : a > b ? 1 : 0))
  if (codigos.length > 50) throw new Error('Podés ingresar hasta 50 códigos diferentes.')
  return codigos
}

export function limitesValidos(temprana: string, inicial: string) {
  if (!/^\d+$/.test(temprana) || !/^\d+$/.test(inicial)) return false
  const t = Number(temprana)
  const i = Number(inicial)
  return Number.isSafeInteger(t) && Number.isSafeInteger(i) && t >= 0 && i > t && i <= 2147483646
}

export function etiquetasRangos(limites: { temprana_hasta: number; inicial_hasta: number }) {
  return [`0–${limites.temprana_hasta}`, `${limites.temprana_hasta + 1}–${limites.inicial_hasta}`, `Desde ${limites.inicial_hasta + 1}`]
}

/** Conserva todos los decimales recibidos, sin convertir cadenas a punto flotante. */
export function importeInstitucional(valor: string | number): string {
  const texto = String(valor)
  if (!/^-?\d+(\.\d+)?$/.test(texto)) return texto
  const [entero = '', decimales] = texto.split('.')
  return entero.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (decimales === undefined ? '' : `,${decimales}`)
}

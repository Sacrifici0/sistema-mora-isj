import { format, isValid, parse } from 'date-fns'

/** Fechas de calendario locales: no convertir a UTC ni usar toISOString(). */
export function fechaDesdeApi(valor: string): Date | undefined {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(valor)) return undefined
  const fecha = parse(valor, 'yyyy-MM-dd', new Date())
  return isValid(fecha) && fechaParaApi(fecha) === valor ? fecha : undefined
}

export function fechaParaApi(fecha: Date): string {
  return format(fecha, 'yyyy-MM-dd')
}

export function fechaVisible(valor: string): string {
  const fecha = fechaDesdeApi(valor)
  return fecha ? format(fecha, 'dd/MM/yyyy') : ''
}

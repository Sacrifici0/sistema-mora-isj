/** Valores que admite el estado en la URL: el tipo de cada clave sale de su valor por defecto. */
export type ValorUrl = string | number | string[]
export type EstadoUrl = Record<string, ValorUrl>

/** Lee cada clave de `defectos` desde la URL; lo ausente o inválido toma el valor por defecto. */
export function leerEstadoUrl<T extends EstadoUrl>(params: URLSearchParams, defectos: T): T {
  const estado: EstadoUrl = {}
  for (const [clave, defecto] of Object.entries(defectos)) {
    if (Array.isArray(defecto)) {
      const valores = params.getAll(clave).filter(Boolean)
      estado[clave] = valores.length ? valores : defecto
    } else {
      const crudo = params.get(clave)
      if (crudo === null || crudo === '') estado[clave] = defecto
      else if (typeof defecto === 'number') estado[clave] = Number.isFinite(Number(crudo)) ? Number(crudo) : defecto
      else estado[clave] = crudo
    }
  }
  return estado as T
}

/** Escribe el estado sobre los parámetros actuales, sin tocar las claves ajenas y omitiendo los valores por defecto. */
export function escribirEstadoUrl<T extends EstadoUrl>(params: URLSearchParams, estado: T, defectos: T): URLSearchParams {
  const siguiente = new URLSearchParams(params)
  for (const clave of Object.keys(defectos)) {
    siguiente.delete(clave)
    const valor = estado[clave]
    if (valor === undefined || esIgual(valor, defectos[clave] as ValorUrl)) continue
    for (const item of Array.isArray(valor) ? valor : [valor]) {
      if (String(item) !== '') siguiente.append(clave, String(item))
    }
  }
  return siguiente
}

function esIgual(a: ValorUrl, b: ValorUrl) {
  if (Array.isArray(a) || Array.isArray(b)) {
    return Array.isArray(a) && Array.isArray(b) && a.length === b.length && a.every((v, i) => v === b[i])
  }
  return a === b
}

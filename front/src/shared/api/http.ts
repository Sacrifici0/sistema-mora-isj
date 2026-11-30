/**
 * Cliente HTTP contra la API Laravel. Sanctum en modo SPA: la sesion viaja en
 * cookie del mismo origen (Nginx sirve SPA y API), no hay token en el navegador.
 */
/** Prefijo de publicación ("/" en desarrollo). Los tests corren sin Vite. */
export const RAIZ: string = import.meta.env?.BASE_URL ?? '/'
const BASE = `${RAIZ}api`

class ApiError extends Error {
  status: number
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
}

/**
 * Laravel responde algunos errores con su mensaje por defecto en inglés. Esos
 * se reemplazan por uno en español; los mensajes propios del backend se respetan.
 */
const mensajesPorDefecto: Record<string, string> = {
  'This action is unauthorized.': 'No tenés permiso para realizar esta acción.',
  'Unauthenticated.': 'Tu sesión terminó. Volvé a ingresar.',
  'CSRF token mismatch.': 'La sesión expiró. Recargá la página e intentá de nuevo.',
  'Too Many Attempts.': 'Hiciste demasiados intentos. Esperá un momento antes de reintentar.',
  'Server Error': 'Ocurrió un error en el servidor. Intentá de nuevo más tarde.',
  'Not Found': 'No se encontró lo que buscabas.',
}

function mensajeVisible(status: number, mensaje: unknown): string {
  if (typeof mensaje === 'string' && mensaje !== '') return mensajesPorDefecto[mensaje] ?? mensaje
  if (status === 403) return 'No tenés permiso para realizar esta acción.'
  if (status >= 500) return 'Ocurrió un error en el servidor. Intentá de nuevo más tarde.'
  return 'No se pudo completar la solicitud.'
}

function leerCookie(nombre: string): string | undefined {
  return document.cookie
    .split('; ')
    .find((c) => c.startsWith(`${nombre}=`))
    ?.split('=')[1]
}

/** Laravel exige el XSRF-TOKEN en cada request que modifica estado. */
async function asegurarCsrf(): Promise<void> {
  if (leerCookie('XSRF-TOKEN')) return
  await fetch(`${RAIZ}sanctum/csrf-cookie`, { credentials: 'same-origin' })
}

async function pedir<T>(ruta: string, init: RequestInit = {}): Promise<T> {
  const metodo = (init.method ?? 'GET').toUpperCase()
  if (metodo !== 'GET') await asegurarCsrf()

  const xsrf = leerCookie('XSRF-TOKEN')
  const res = await fetch(`${BASE}${ruta}`, {
    ...init,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
      ...init.headers,
    },
  })

  if (res.status === 204) return undefined as T

  const cuerpo = await res.json().catch(() => ({}))
  if (!res.ok) {
    if (res.status === 401 || cuerpo.codigo === 'SESION_REVOCADA') window.dispatchEvent(new Event('sesion-expirada'))
    else if (res.status === 403 && ruta !== '/me') window.dispatchEvent(new Event('permisos-desactualizados'))
    throw new ApiError(res.status, mensajeVisible(res.status, cuerpo.message), cuerpo.errors ?? {})
  }

  return cuerpo as T
}

type LecturaPendiente = {
  promesa: Promise<unknown>
  controlador: AbortController
  consumidores: number
}

// Solo solicitudes en curso: no se guardan respuestas ni errores como caché.
const lecturas = new Map<string, LecturaPendiente>()

function obtener<T>(ruta: string, opciones: { signal?: AbortSignal } = {}): Promise<T> {
  const { signal } = opciones
  if (signal?.aborted) return Promise.reject(new DOMException('Solicitud cancelada.', 'AbortError'))

  let lectura = lecturas.get(ruta)
  if (!lectura || lectura.controlador.signal.aborted) {
    const controlador = new AbortController()
    const nueva: LecturaPendiente = {
      controlador,
      consumidores: 0,
      promesa: pedir<T>(ruta, { signal: controlador.signal }),
    }
    lectura = nueva
    lecturas.set(ruta, nueva)
    const retirar = () => {
      if (lecturas.get(ruta) === nueva) lecturas.delete(ruta)
    }
    void nueva.promesa.then(retirar, retirar)
  }

  const compartida = lectura
  compartida.consumidores++
  return new Promise<T>((resolve, reject) => {
    let terminado = false
    const liberar = () => {
      if (terminado) return false
      terminado = true
      signal?.removeEventListener('abort', cancelar)
      compartida.consumidores--
      // StrictMode vuelve a suscribirse antes de esta microtarea.
      queueMicrotask(() => {
        if (compartida.consumidores === 0) compartida.controlador.abort()
      })
      return true
    }
    const cancelar = () => {
      if (liberar()) reject(new DOMException('Solicitud cancelada.', 'AbortError'))
    }
    signal?.addEventListener('abort', cancelar, { once: true })
    void compartida.promesa.then(
      (valor) => {
        if (liberar()) resolve(valor as T)
      },
      (error: unknown) => {
        if (liberar()) reject(error)
      },
    )
  })
}


/** Una mutación (incluido login/logout) no debe reutilizar lecturas anteriores. */
async function mutar<T>(
  metodo: 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  ruta: string,
  cuerpo?: unknown,
): Promise<T> {
  lecturas.clear()

  try {
    return await pedir<T>(ruta, {
      method: metodo,
      body: cuerpo !== undefined ? JSON.stringify(cuerpo) : undefined,
    })
  } finally {
    lecturas.clear()
  }
}
async function descargarArchivo(
  ruta: string,
  opciones: { signal?: AbortSignal } = {},
): Promise<Blob> {
  const res = await fetch(`${BASE}${ruta}`, {
    method: 'GET',
    credentials: 'same-origin',
    signal: opciones.signal,
    headers: {
      Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json',
    },
  })

  if (!res.ok) {
    const cuerpo = await res.json().catch(() => ({}))

    if (
      res.status === 401 ||
      cuerpo.codigo === 'SESION_REVOCADA'
    ) {
      window.dispatchEvent(new Event('sesion-expirada'))
    } else if (res.status === 403) {
      window.dispatchEvent(
        new Event('permisos-desactualizados')
      )
    }

    throw new ApiError(
      res.status,
      mensajeVisible(res.status, cuerpo.message),
      cuerpo.errors ?? {},
    )
  }

  const tipo = res.headers.get('Content-Type') ?? ''

  if (
    !tipo.includes(
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
    )
  ) {
    throw new Error(
      'El servidor no devolvió un archivo Excel válido.'
    )
  }

  return res.blob()
}
export const api = {
  get: obtener,

  post: <T>(ruta: string, cuerpo?: unknown) =>
    mutar<T>('POST', ruta, cuerpo),

  put: <T>(ruta: string, cuerpo?: unknown) =>
    mutar<T>('PUT', ruta, cuerpo),

  patch: <T>(ruta: string, cuerpo?: unknown) =>
    mutar<T>('PATCH', ruta, cuerpo),

  delete: <T>(ruta: string, datos?: unknown) =>
    mutar<T>('DELETE', ruta, datos),

  descargar: descargarArchivo,
}

export { ApiError }

/**
 * Cliente HTTP contra la API Laravel. Sanctum en modo SPA: la sesion viaja en
 * cookie del mismo origen (Nginx sirve SPA y API), no hay token en el navegador.
 */
const BASE = '/api'

class ApiError extends Error {
  status: number
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.status = status
    this.errors = errors
  }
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
  await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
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
    throw new ApiError(res.status, cuerpo.message ?? 'Error en la solicitud.', cuerpo.errors ?? {})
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

export const api = {
  get: obtener,
  post: async <T>(ruta: string, cuerpo?: unknown): Promise<T> => {
    // Una mutación (incluido login/logout) no debe reutilizar lecturas anteriores.
    lecturas.clear()
    try {
      return await pedir<T>(ruta, { method: 'POST', body: cuerpo ? JSON.stringify(cuerpo) : undefined })
    } finally {
      lecturas.clear()
    }
  },
}

export { ApiError }

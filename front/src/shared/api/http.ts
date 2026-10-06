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

export const api = {
  get: <T>(ruta: string) => pedir<T>(ruta),
  post: <T>(ruta: string, cuerpo?: unknown) =>
    pedir<T>(ruta, { method: 'POST', body: cuerpo ? JSON.stringify(cuerpo) : undefined }),
}

export { ApiError }

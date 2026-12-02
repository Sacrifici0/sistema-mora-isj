// Prueba de rendimiento de cartera (PERF-01). Corre contra el entorno aislado mora-e2e
// sembrado con SEED_DEUDAS=20000; ver README, «Entorno aislado para E2E y rendimiento».
// Los umbrales son una propuesta a validar con el equipo: el plan de testing no fija valores.
import http from 'k6/http'
import { check } from 'k6'

const BASE = __ENV.BASE_URL || 'http://localhost:8090'
// Sanctum solo mantiene la sesión si el Referer coincide con APP_URL del entorno aislado.
const ORIGEN = __ENV.ORIGEN || 'http://localhost:8090'

export const options = {
  vus: 10,
  duration: '1m',
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{name:cartera}': ['p(95)<1000'],
    'http_req_duration{name:resumen}': ['p(95)<1500'],
    'http_req_duration{name:gestiones}': ['p(95)<1000'],
  },
}

const encabezados = { Accept: 'application/json', Referer: `${ORIGEN}/`, Origin: ORIGEN }

// Un solo login (el endpoint limita a 10 por minuto); cada VU reutiliza las cookies de la sesión.
export function setup() {
  http.get(`${BASE}/sanctum/csrf-cookie`, { headers: encabezados })
  const xsrf = decodeURIComponent(http.cookieJar().cookiesForURL(BASE)['XSRF-TOKEN'][0])
  const login = http.post(`${BASE}/api/login`,
    JSON.stringify({ email: 'silvana.pereyra@imsj.gub.uy', password: 'password' }),
    { headers: { ...encabezados, 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf } })
  if (login.status !== 200) throw new Error(`El login falló con ${login.status}`)
  return http.cookieJar().cookiesForURL(BASE)
}

const consultas = [
  'per_page=25&page=1',
  'per_page=25&page=40',
  'orden=importe&direccion=desc',
  'orden=contribuyente&direccion=asc&page=3',
  'q=48-1',
  'importe_min=100000',
]

export default function (cookies) {
  const jar = http.cookieJar()
  for (const [nombre, valores] of Object.entries(cookies)) jar.set(BASE, nombre, valores[0])

  const consulta = consultas[Math.floor(Math.random() * consultas.length)]
  const cartera = http.get(`${BASE}/api/cartera?${consulta}`, { headers: encabezados, tags: { name: 'cartera' } })
  check(cartera, { 'cartera 200': (r) => r.status === 200 })

  const resumen = http.get(`${BASE}/api/cartera/resumen`, { headers: encabezados, tags: { name: 'resumen' } })
  check(resumen, { 'resumen 200': (r) => r.status === 200 })

  const gestiones = http.get(`${BASE}/api/gestiones`, { headers: encabezados, tags: { name: 'gestiones' } })
  check(gestiones, { 'gestiones 200': (r) => r.status === 200 })
}

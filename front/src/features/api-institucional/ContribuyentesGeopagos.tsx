import { useEffect, useRef, useState } from 'react'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api, ApiError } from '@/shared/api/http'
import { formatearEntero } from '@/shared/lib/formato'

type Registro = Record<string, string | number | boolean | null>
type Pagina = {
  data: Registro[]
  meta: { total: number; current_page: number; per_page: number; last_page: number; has_more: boolean }
  fecha: string
  origen: string
}

const columnas = [
  ['CM', 'CM'], ['NUMERO_PADRON', 'Número de padrón'], ['NOMBRE_PERSONAS', 'Titular informado'],
  ['LOCALIDAD', 'Localidad'], ['TIPO_PADRON', 'Tipo de padrón'],
] as const

const etiquetas: Record<string, string> = {
  ...Object.fromEntries(columnas), BLOCK: 'Bloque', UNIDAD: 'Unidad',
  TELEFONO_PERSONAS: 'Teléfono de Personas', EMAIL_PERSONAS: 'Correo de Personas',
  NOMBRE_GEOPAGOS: 'Nombre en GeoPagos', TELEFONO_GEOPAGOS: 'Teléfono de GeoPagos',
  EMAIL_GEOPAGOS: 'Correo de GeoPagos', FECHA_ULTIMO_GEOPAGO: 'Fecha del último GeoPago',
}

function valorVisible(valor: Registro[string] | undefined): string {
  if (valor === null) return 'Sin dato (nulo)'
  if (valor === undefined) return 'Campo ausente'
  if (valor === '') return 'Vacío'
  if (typeof valor === 'boolean') return valor ? 'Sí' : 'No'
  return String(valor)
}

export function ContribuyentesGeopagos() {
  const [cantidad, setCantidad] = useState('25')
  const [pagina, setPagina] = useState<Pagina>()
  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState<string>()
  const solicitud = useRef<AbortController | null>(null)

  useEffect(() => () => solicitud.current?.abort(), [])

  async function consultar(numero: number) {
    solicitud.current?.abort()
    const controlador = new AbortController()
    solicitud.current = controlador
    setCargando(true)
    setError(undefined)
    try {
      const datos = await api.get<Pagina>(`/pruebas-api/contribuyentes-geopagos?page=${numero}&per_page=${cantidad}`, { signal: controlador.signal })
      if (!controlador.signal.aborted) setPagina(datos)
    } catch (e: unknown) {
      if (controlador.signal.aborted) return
      setError(e instanceof ApiError && e.status === 429
        ? 'Alcanzaste el límite de seis consultas por minuto. Esperá un momento y volvé a consultar.'
        : e instanceof Error ? e.message : 'No se pudo consultar GeoPagos.')
    } finally {
      if (!controlador.signal.aborted) setCargando(false)
    }
  }

  return (
    <section aria-labelledby="listado-geopagos" className="space-y-4 rounded-sm border border-border bg-card p-5">
      <div>
        <h3 id="listado-geopagos" className="font-semibold">Contribuyentes GeoPagos: datos del servicio</h3>
        <p className="mt-1 text-sm text-muted-foreground">Cada fila representa un padrón con los datos del titular informado. Consulta directa de solo lectura; no se guarda en la cartera.</p>
      </div>
      <div className="flex flex-wrap items-end gap-3">
        <div className="space-y-2">
          <Label htmlFor="cantidad-geopagos">Registros por página</Label>
          <Select value={cantidad} disabled={cargando} onValueChange={(valor) => { setCantidad(valor); setPagina(undefined); setError(undefined) }}>
            <SelectTrigger id="cantidad-geopagos"><SelectValue /></SelectTrigger>
            <SelectContent>
              {['10', '25', '50', '100'].map((valor) => <SelectItem key={valor} value={valor}>{valor}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        <Button disabled={cargando} onClick={() => void consultar(1)}>{cargando ? 'Consultando…' : 'Consultar registros'}</Button>
      </div>
      <p className="text-xs text-muted-foreground">Máximo seis consultas por minuto. Los cambios de página realizan una nueva consulta al servicio.</p>
      {cargando && <p role="status" className="text-sm">Consultando GeoPagos… La respuesta puede demorar.</p>}
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      {pagina && (
        <div className="space-y-3" aria-busy={cargando}>
          <p className="text-sm" role="status">{formatearEntero(pagina.meta.total)} registros informados · Página {pagina.meta.current_page} de {Math.max(1, pagina.meta.last_page)}</p>
          <p className="text-xs text-muted-foreground">Origen: {pagina.origen} · Consulta: {new Date(pagina.fecha).toLocaleString('es-UY')}{error && ' · Se conserva el último resultado recibido.'}</p>
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left text-sm">
              <caption className="sr-only">Padrones y titulares informados por GeoPagos</caption>
              <thead><tr className="border-b border-border">{columnas.map(([campo, etiqueta]) => <th key={campo} scope="col" className="px-3 py-2 font-medium">{etiqueta}</th>)}<th scope="col" className="px-3 py-2 font-medium">Detalle</th></tr></thead>
              <tbody>
                {pagina.data.length === 0 && <tr><td colSpan={6} className="px-3 py-8 text-center text-muted-foreground">No se encontraron registros en esta página.</td></tr>}
                {pagina.data.map((fila, indice) => (
                  <tr key={`${pagina.meta.current_page}-${indice}`} className="border-b border-border align-top">
                    {columnas.map(([campo]) => <td key={campo} className="px-3 py-3">{valorVisible(fila[campo])}</td>)}
                    <td className="min-w-64 px-3 py-3">
                      <details key={`${pagina.fecha}-${indice}`}>
                        <summary className="cursor-pointer rounded-sm text-primary focus-visible:outline-2 focus-visible:outline-ring">Ver todos los campos<span className="sr-only"> del CM {String(fila.CM)}</span></summary>
                        <dl className="mt-3 space-y-2">
                          {Object.entries(fila).map(([campo, valor]) => <div key={campo}><dt className="text-xs text-muted-foreground">{etiquetas[campo] ?? campo} <span className="font-mono">({campo})</span></dt><dd className="break-words whitespace-pre-wrap">{valorVisible(valor)}</dd></div>)}
                        </dl>
                      </details>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <nav aria-label="Páginas de contribuyentes GeoPagos" className="flex justify-end gap-2">
            <Button variant="outline" disabled={cargando || pagina.meta.current_page <= 1} onClick={() => void consultar(pagina.meta.current_page - 1)}>Anterior</Button>
            <Button variant="outline" disabled={cargando || !pagina.meta.has_more} onClick={() => void consultar(pagina.meta.current_page + 1)}>Siguiente</Button>
          </nav>
        </div>
      )}
    </section>
  )
}

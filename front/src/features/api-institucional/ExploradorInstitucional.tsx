import { useEffect, useRef, useState } from 'react'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Input } from '@/components/ui/input'
import { DatePicker } from '@/components/ui/date-picker'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api, ApiError } from '@/shared/api/http'
import { formatearEntero } from '@/shared/lib/formato'
import { fechaParaApi, fechaVisible } from '@/shared/lib/fecha'
import { importeInstitucional } from './valores'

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

const columnasPendientes = [
  ['CM', 'CM'], ['NUMERO_PADRON', 'Número de padrón'], ['PERSONA', 'Titular informado'],
  ['DOCUMENTO', 'Documento'], ['IMPORTE_DEUDA', 'Deuda vencida'],
  ['DEUDA_DESDE', 'Primer vencimiento'], ['ULTIMO_VENCIMIENTO', 'Último vencimiento'],
  ['TRIBUTOS_DEUDA', 'Tributos'], ['ANIOS_DEUDA', 'Años'], ['CONVENIO', 'Convenio'],
] as const

const columnasCanceladas = [
  ['CM', 'CM'], ['NUMERO_PADRON', 'Número de padrón'], ['PERSONA', 'Titular informado'],
  ['DOCUMENTO', 'Documento'], ['NUMERO_COBRO', 'Número de cobro'],
  ['FECHA_COBRO', 'Fecha del cobro'], ['IMPORTE_TOTAL', 'Importe del cobro'],
] as const

const etiquetas: Record<string, string> = {
  ...Object.fromEntries(columnas), ...Object.fromEntries(columnasPendientes), ...Object.fromEntries(columnasCanceladas), BLOCK: 'Bloque', UNIDAD: 'Unidad',
  PADTIPO: 'Tipo de padrón', TELEFONO: 'Teléfono', EMAIL: 'Correo', DIRECCION: 'Dirección', NUMERO_PUERTA: 'Número de puerta',
  TELEFONO_PERSONAS: 'Teléfono de Personas', EMAIL_PERSONAS: 'Correo de Personas',
  NOMBRE_GEOPAGOS: 'Nombre en GeoPagos', TELEFONO_GEOPAGOS: 'Teléfono de GeoPagos',
  EMAIL_GEOPAGOS: 'Correo de GeoPagos', FECHA_ULTIMO_GEOPAGO: 'Fecha del último GeoPago',
  MATRICULA: 'Matrícula', ORIGEN_DATOS_PERSONALES: 'Origen de los datos personales',
  CM_CONVENIO_DATOS_PERSONALES: 'CM del convenio de los datos personales',
}

const camposFiltro = [
  ['cm', 'CM exacto'], ['numero_padron', 'Número de padrón'], ['nombre', 'Nombre'],
  ['localidad', 'Localidad'], ['tipo_padron', 'Tipo de padrón'], ['matricula', 'Matrícula'],
  ['documento', 'Documento'], ['numero_cobro', 'Número de cobro'],
] as const
type CampoFiltro = typeof camposFiltro[number][0]
const filtrosVacios: Record<CampoFiltro, string> = { cm: '', numero_padron: '', nombre: '', localidad: '', tipo_padron: '', matricula: '', documento: '', numero_cobro: '' }

function fechaLocal(dias: number): string {
  const fecha = new Date()
  fecha.setDate(fecha.getDate() + dias)
  return fechaParaApi(fecha)
}

function valorVisible(valor: Registro[string] | undefined): string {
  if (valor === null) return 'Sin dato (nulo)'
  if (valor === undefined) return 'Campo ausente'
  if (valor === '') return 'Vacío'
  if (typeof valor === 'boolean') return valor ? 'Sí' : 'No'
  return String(valor)
}

function valorCelda(campo: string, valor: Registro[string] | undefined): string {
  if ((campo === 'IMPORTE_DEUDA' || campo === 'IMPORTE_TOTAL') && (typeof valor === 'string' || typeof valor === 'number')) return importeInstitucional(valor)
  if (campo === 'FECHA_COBRO' && typeof valor === 'string' && /^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/.test(valor)) return fechaVisible(valor.slice(0, 10)) + valor.slice(10)
  if ((campo === 'DEUDA_DESDE' || campo === 'ULTIMO_VENCIMIENTO') && typeof valor === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(valor)) return fechaVisible(valor)
  if (campo === 'CONVENIO' && valor === 'SI') return 'Sí'
  if (campo === 'CONVENIO' && valor === 'NO') return 'No'
  return valorVisible(valor)
}

export function ExploradorInstitucional() {
  const [origen, setOrigen] = useState('GeoPagos')
  const [consulta, setConsulta] = useState('contribuyentes')
  const [convenio, setConvenio] = useState('todos')
  const [desde, setDesde] = useState(() => fechaLocal(-1))
  const [hasta, setHasta] = useState(() => fechaLocal(0))
  const [filtros, setFiltros] = useState(filtrosVacios)
  const [cantidad, setCantidad] = useState('25')
  const [pagina, setPagina] = useState<Pagina>()
  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState<string>()
  const solicitud = useRef<AbortController | null>(null)

  useEffect(() => () => solicitud.current?.abort(), [])

  function reiniciar() {
    solicitud.current?.abort()
    setCargando(false)
    setPagina(undefined)
    setError(undefined)
  }

  const pendientes = consulta === 'pendientes'
  const canceladas = consulta === 'canceladas'
  const fechasInvalidas = canceladas && (!desde || !hasta || hasta <= desde)
  const columnasBase = pendientes ? columnasPendientes : canceladas ? columnasCanceladas : columnas
  const columnasVisibles: ReadonlyArray<readonly [string, string]> = origen === 'SUCIVE'
    ? [...columnasBase, ['MATRICULA', 'Matrícula']]
    : columnasBase

  async function consultar(numero: number) {
    if (fechasInvalidas) return
    solicitud.current?.abort()
    const controlador = new AbortController()
    solicitud.current = controlador
    setCargando(true)
    setError(undefined)
    try {
      const parametros = new URLSearchParams({ page: String(numero), per_page: cantidad })
      for (const [campo, valor] of Object.entries(filtros)) {
        if (valor.trim() && filtroAdmitido(campo)) parametros.set(campo, valor.trim())
      }
      if (pendientes && convenio !== 'todos') parametros.set('convenio', convenio)
      if (canceladas) {
        parametros.set('fecha_desde', desde)
        parametros.set('fecha_hasta', hasta)
      }
      const ruta = `${consulta}-${origen === 'SUCIVE' ? 'sucive' : 'geopagos'}`
      const datos = await api.get<Pagina>(`/pruebas-api/${ruta}?${parametros}`, { signal: controlador.signal })
      if (!controlador.signal.aborted) setPagina(datos)
    } catch (e: unknown) {
      if (controlador.signal.aborted) return
      setError(e instanceof ApiError && e.status === 429
        ? 'Alcanzaste el límite de seis consultas por minuto. Esperá un momento y volvé a consultar.'
        : e instanceof Error ? e.message : 'No se pudo consultar el servicio institucional.')
    } finally {
      if (!controlador.signal.aborted) setCargando(false)
    }
  }

  function filtroAdmitido(campo: string): boolean {
    return (campo !== 'matricula' || origen === 'SUCIVE')
      && (campo !== 'documento' || pendientes || canceladas)
      && (campo !== 'numero_cobro' || canceladas)
  }

  return (
    <section aria-labelledby="listado-contribuyentes" className="space-y-4 rounded-sm border border-border bg-card p-5">
      <div>
        <h3 id="listado-contribuyentes" className="font-semibold">Explorar datos institucionales</h3>
        <p className="mt-1 text-sm text-muted-foreground">Cada fila representa un padrón con los datos del titular informado. Consulta directa de solo lectura; no se guarda en la cartera.</p>
        {pendientes && <p className="mt-2 rounded-sm bg-muted px-3 py-2 text-sm">El importe es la deuda vencida agregada del padrón, no el detalle de sus facturas ni un importe por tributo. Puede incluir deuda de convenios compartida con otros padrones; no representa un total consolidado de cartera.</p>}
        {canceladas && <p className="mt-2 rounded-sm bg-muted px-3 py-2 text-sm">La consulta de facturas canceladas devuelve el último cobro de cada padrón dentro del período, no todos sus pagos. Un cobro registrado no implica que el padrón haya quedado sin deuda. Los importes pueden corresponder a cobros compartidos; no se suman como recaudación total.</p>}
      </div>
      <form onSubmit={(evento) => { evento.preventDefault(); void consultar(1) }} className="space-y-4">
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div className="space-y-2">
          <Label htmlFor="origen-contribuyentes">Origen</Label>
          <Select value={origen} onValueChange={(valor) => { reiniciar(); setOrigen(valor); setFiltros(filtrosVacios); setConvenio('todos') }}>
            <SelectTrigger id="origen-contribuyentes"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="GeoPagos">GeoPagos</SelectItem><SelectItem value="SUCIVE">SUCIVE</SelectItem></SelectContent>
          </Select>
        </div>
        <div className="space-y-2">
          <Label htmlFor="tipo-consulta">Consulta</Label>
          <Select value={consulta} onValueChange={(valor) => { reiniciar(); setConsulta(valor); setFiltros((anteriores) => ({ ...anteriores, documento: valor === 'contribuyentes' ? '' : anteriores.documento, numero_cobro: '' })); setConvenio('todos') }}>
            <SelectTrigger id="tipo-consulta"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="contribuyentes">Contribuyentes</SelectItem><SelectItem value="pendientes">Deudas pendientes</SelectItem><SelectItem value="canceladas">Cobros / facturas canceladas</SelectItem></SelectContent>
          </Select>
        </div>
        <div className="space-y-2">
          <Label htmlFor="cantidad-geopagos">Registros por página</Label>
          <Select value={cantidad} onValueChange={(valor) => { reiniciar(); setCantidad(valor) }}>
            <SelectTrigger id="cantidad-geopagos"><SelectValue /></SelectTrigger>
            <SelectContent>
              {['10', '25', '50', '100'].map((valor) => <SelectItem key={valor} value={valor}>{valor}</SelectItem>)}
            </SelectContent>
          </Select>
        </div>
        {camposFiltro.filter(([campo]) => filtroAdmitido(campo)).map(([campo, etiqueta]) => (
          <div key={campo} className="space-y-2">
            <Label htmlFor={`filtro-${campo}`}>{etiqueta}</Label>
            <Input id={`filtro-${campo}`} value={filtros[campo]} maxLength={255}
              inputMode={campo === 'cm' ? 'numeric' : 'text'} pattern={campo === 'cm' ? '[0-9]+' : undefined}
              onChange={(evento) => { reiniciar(); setFiltros((anteriores) => ({ ...anteriores, [campo]: evento.target.value })) }} />
          </div>
        ))}
        {pendientes && <div className="space-y-2">
          <Label htmlFor="filtro-convenio">Convenio activo</Label>
          <Select value={convenio} onValueChange={(valor) => { reiniciar(); setConvenio(valor) }}>
            <SelectTrigger id="filtro-convenio"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="todos">Todos</SelectItem><SelectItem value="SI">Sí</SelectItem><SelectItem value="NO">No</SelectItem></SelectContent>
          </Select>
        </div>}
        {canceladas && <>
          <div className="space-y-2">
            <Label htmlFor="cobros-desde">Fecha inicial (incluida)</Label>
            <DatePicker id="cobros-desde" etiqueta="Inicio del período de cobros" value={desde}
              onChange={(valor) => { reiniciar(); setDesde(valor) }} aria-describedby="ayuda-periodo-cobros" />
          </div>
          <div className="space-y-2">
            <Label htmlFor="cobros-hasta">Fecha final (excluida)</Label>
            <DatePicker id="cobros-hasta" etiqueta="Fin del período de cobros" value={hasta} despuesDe={desde}
              onChange={(valor) => { reiniciar(); setHasta(valor) }} aria-describedby="ayuda-periodo-cobros" aria-invalid={Boolean(fechasInvalidas)} />
          </div>
        </>}
      </div>
      {canceladas && <p id="ayuda-periodo-cobros" className={`text-sm ${fechasInvalidas ? 'text-destructive' : 'text-muted-foreground'}`}>
        {fechasInvalidas ? 'Seleccioná ambas fechas; la fecha final debe ser posterior a la inicial.' : `Desde ${fechaVisible(desde)} (incluida) hasta ${fechaVisible(hasta)} (excluida). Las fechas son obligatorias.`}
      </p>}
      <p className="text-xs text-muted-foreground">Nombre y localidad permiten buscar por una parte del texto. El CM se consulta únicamente dentro del origen seleccionado.</p>
      <div className="flex gap-2">
        <Button type="submit" disabled={cargando || Boolean(fechasInvalidas)}>{cargando ? 'Consultando…' : 'Consultar registros'}</Button>
        <Button type="button" variant="outline" onClick={() => { reiniciar(); setFiltros(filtrosVacios); setConvenio('todos') }}>Limpiar filtros</Button>
      </div>
      </form>
      <p className="text-xs text-muted-foreground">Máximo seis consultas por minuto. Los cambios de página realizan una nueva consulta al servicio.</p>
      {cargando && <p role="status" className="text-sm">Consultando {origen}… La respuesta puede demorar.</p>}
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      {pagina && (
        <div className="space-y-3" aria-busy={cargando}>
          <p className="text-sm" role="status">{formatearEntero(pagina.meta.total)} registros informados · Página {pagina.meta.current_page} de {Math.max(1, pagina.meta.last_page)}</p>
          <p className="text-xs text-muted-foreground">Origen: {pagina.origen} · Consulta: {new Date(pagina.fecha).toLocaleString('es-UY')}{error && ' · Se conserva el último resultado recibido.'}</p>
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-left text-sm">
              <caption className="sr-only">Padrones y titulares informados por {pagina.origen}</caption>
              <thead><tr className="border-b border-border">{columnasVisibles.map(([campo, etiqueta]) => <th key={campo} scope="col" className="px-3 py-2 font-medium">{etiqueta}</th>)}<th scope="col" className="px-3 py-2 font-medium">Detalle</th></tr></thead>
              <tbody>
                {pagina.data.length === 0 && <tr><td colSpan={columnasVisibles.length + 1} className="px-3 py-8 text-center text-muted-foreground">No se encontraron registros en esta página.</td></tr>}
                {pagina.data.map((fila, indice) => (
                  <tr key={`${pagina.meta.current_page}-${indice}`} className="border-b border-border align-top">
                    {columnasVisibles.map(([campo]) => <td key={campo} className="px-3 py-3">{valorCelda(campo, fila[campo])}</td>)}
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
          <nav aria-label={`Páginas de ${pendientes ? 'deudas pendientes' : canceladas ? 'cobros' : 'contribuyentes'} ${pagina.origen}`} className="flex justify-end gap-2">
            <Button variant="outline" disabled={cargando || pagina.meta.current_page <= 1} onClick={() => void consultar(pagina.meta.current_page - 1)}>Anterior</Button>
            <Button variant="outline" disabled={cargando || !pagina.meta.has_more} onClick={() => void consultar(pagina.meta.current_page + 1)}>Siguiente</Button>
          </nav>
        </div>
      )}
    </section>
  )
}

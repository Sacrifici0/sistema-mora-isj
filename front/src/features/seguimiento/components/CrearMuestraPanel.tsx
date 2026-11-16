import { useEffect, useState, type FormEvent } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { DatePicker } from '@/components/ui/date-picker'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero } from '@/shared/lib/formato'
import { ErrorPanel, PanelLateral } from '@/shared/ui/PanelLateral'
import { buscarPadrones, crearMuestra, previsualizarRango } from '../api/seguimiento'
import type { Muestra, NuevaMuestra, PadronBusqueda, Periodicidad } from '../types/seguimiento'

const MAXIMO_INDIVIDUAL = 1000

const mensajeDeError = (e: unknown) => e instanceof Error ? e.message : 'No se pudo completar la operación.'

export function CrearMuestraPanel({ abierto, onCerrar, onCreada }: { abierto: boolean; onCerrar: () => void; onCreada: (muestra: Muestra) => void }) {
  const { puede } = useAuth()
  // La búsqueda de padrones usa la API de cartera: sin ese permiso solo queda el rango.
  const puedeBuscar = puede('ver_cartera')
  const [nombre, setNombre] = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [periodicidad, setPeriodicidad] = useState<Periodicidad>(1)
  const [tipo, setTipo] = useState<NuevaMuestra['tipo']>(puedeBuscar ? 'individual' : 'rango')
  const [desde, setDesde] = useState('')
  const [hasta, setHasta] = useState('')
  const [cantidadRango, setCantidadRango] = useState<number | null>(null)
  const [busqueda, setBusqueda] = useState('')
  const [resultados, setResultados] = useState<PadronBusqueda[]>([])
  const [seleccion, setSeleccion] = useState<PadronBusqueda[]>([])
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState<string>()

  useEffect(() => {
    setCantidadRango(null)
    if (tipo !== 'rango' || !desde || !hasta || hasta < desde) return
    let vigente = true
    previsualizarRango(desde, hasta).then(
      cantidad => { if (vigente) setCantidadRango(cantidad) },
      (e: unknown) => { if (vigente) setError(mensajeDeError(e)) },
    )
    return () => { vigente = false }
  }, [tipo, desde, hasta])

  useEffect(() => {
    const texto = busqueda.trim()
    if (tipo !== 'individual' || texto.length < 2) {
      setResultados([])
      return
    }
    let vigente = true
    const espera = setTimeout(() => {
      buscarPadrones(texto).then(
        filas => { if (vigente) setResultados(filas) },
        (e: unknown) => { if (vigente) setError(mensajeDeError(e)) },
      )
    }, 300)
    return () => {
      vigente = false
      clearTimeout(espera)
    }
  }, [tipo, busqueda])

  const alternar = (padron: PadronBusqueda) => setSeleccion(previa => previa.some(p => p.id === padron.id)
    ? previa.filter(p => p.id !== padron.id)
    : [...previa, padron])

  const completa = nombre.trim() !== '' && (tipo === 'individual'
    ? seleccion.length > 0 && seleccion.length <= MAXIMO_INDIVIDUAL
    : Boolean(cantidadRango))

  const enviar = async (evento: FormEvent) => {
    evento.preventDefault()
    setGuardando(true)
    setError(undefined)
    const comunes = { nombre: nombre.trim(), descripcion: descripcion.trim() || undefined, periodicidad_meses: periodicidad }
    try {
      const muestra = await crearMuestra(tipo === 'individual'
        ? { ...comunes, tipo, padron_ids: seleccion.map(p => p.id) }
        : { ...comunes, tipo, desde, hasta })
      toast.success('Muestra creada con su corte inicial.')
      onCreada(muestra)
    } catch (e) {
      setError(mensajeDeError(e))
    } finally {
      setGuardando(false)
    }
  }

  return (
    <PanelLateral abierto={abierto} idTitulo="titulo-nueva-muestra" titulo="Nueva muestra" etiquetaCerrar="Cerrar nueva muestra" onCerrar={onCerrar}>
      <form onSubmit={enviar} className="space-y-5">
        {error && <ErrorPanel mensaje={error} />}
        <div className="space-y-1.5">
          <Label htmlFor="muestra-nombre">Nombre</Label>
          <Input id="muestra-nombre" value={nombre} maxLength={120} onChange={e => setNombre(e.target.value)} required />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="muestra-descripcion">Descripción o medida a evaluar (opcional)</Label>
          <Input id="muestra-descripcion" value={descripcion} maxLength={1000} onChange={e => setDescripcion(e.target.value)} />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="muestra-periodicidad">Corte automático</Label>
          <SelectorPeriodicidad id="muestra-periodicidad" valor={periodicidad} onCambiar={setPeriodicidad} />
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="muestra-tipo">Cómo elegir los padrones</Label>
          <Select value={tipo} onValueChange={valor => setTipo(valor as NuevaMuestra['tipo'])}>
            <SelectTrigger id="muestra-tipo" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              {puedeBuscar && <SelectItem value="individual">Selección individual</SelectItem>}
              <SelectItem value="rango">Rango de fechas de inicio de la mora</SelectItem>
            </SelectContent>
          </Select>
        </div>

        {tipo === 'rango' && (
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1.5">
                <Label htmlFor="muestra-desde">Desde</Label>
                <DatePicker id="muestra-desde" etiqueta="Desde" value={desde} onChange={setDesde} hasta={hasta || undefined} />
              </div>
              <div className="space-y-1.5">
                <Label htmlFor="muestra-hasta">Hasta</Label>
                <DatePicker id="muestra-hasta" etiqueta="Hasta" value={hasta} onChange={setHasta} despuesDe={desde || undefined} />
              </div>
            </div>
            <p className="text-xs text-muted-foreground" aria-live="polite">
              {cantidadRango !== null && (cantidadRango === 0
                ? 'No hay padrones con deudas vencidas en ese rango.'
                : `La muestra tendrá ${formatearEntero(cantidadRango)} padrones.`)}
            </p>
          </div>
        )}

        {tipo === 'individual' && (
          <div className="space-y-3">
            <div className="space-y-1.5">
              <Label htmlFor="muestra-busqueda">Buscar padrón</Label>
              <Input id="muestra-busqueda" type="search" placeholder="CM o contribuyente" value={busqueda} onChange={e => setBusqueda(e.target.value)} />
            </div>
            {resultados.length > 0 && <ListaPadrones titulo="Resultados" padrones={resultados} seleccion={seleccion} onAlternar={alternar} />}
            <ListaPadrones titulo={`Seleccionados (${formatearEntero(seleccion.length)})`} padrones={seleccion} seleccion={seleccion} onAlternar={alternar} />
            {seleccion.length > MAXIMO_INDIVIDUAL && <ErrorPanel mensaje={`Podés seleccionar hasta ${formatearEntero(MAXIMO_INDIVIDUAL)} padrones.`} />}
          </div>
        )}

        <Button type="submit" className="w-full" disabled={!completa || guardando}>
          {guardando ? 'Creando…' : 'Crear muestra'}
        </Button>
      </form>
    </PanelLateral>
  )
}

export function SelectorPeriodicidad({ id, valor, onCambiar, deshabilitado }: { id: string; valor: Periodicidad; onCambiar: (valor: Periodicidad) => void; deshabilitado?: boolean }) {
  return (
    <Select value={String(valor)} onValueChange={v => onCambiar(Number(v) as Periodicidad)} disabled={deshabilitado}>
      <SelectTrigger id={id} className="w-full"><SelectValue /></SelectTrigger>
      <SelectContent>
        <SelectItem value="1">Cada mes (último día)</SelectItem>
        <SelectItem value="4">Cada 4 meses (abril, agosto y diciembre)</SelectItem>
      </SelectContent>
    </Select>
  )
}

function ListaPadrones({ titulo, padrones, seleccion, onAlternar }: { titulo: string; padrones: PadronBusqueda[]; seleccion: PadronBusqueda[]; onAlternar: (padron: PadronBusqueda) => void }) {
  return (
    <div>
      <h3 className="mb-1 text-xs font-medium text-muted-foreground">{titulo}</h3>
      {padrones.length > 0 && (
        <ul className="divide-y divide-border border-y border-border">
          {padrones.map(padron => {
            const elegido = seleccion.some(p => p.id === padron.id)
            return (
              <li key={padron.id} className="flex items-center justify-between gap-3 py-1.5 text-sm">
                <span className="min-w-0 truncate"><span className="font-mono text-xs">{padron.cm}</span> {padron.contribuyente?.nombre ?? 'Persona pendiente de vinculación'}</span>
                <Button type="button" size="sm" variant="ghost" className="h-7 rounded-sm" aria-label={`${elegido ? 'Quitar' : 'Agregar'} padrón ${padron.cm}`} onClick={() => onAlternar(padron)}>
                  {elegido ? 'Quitar' : 'Agregar'}
                </Button>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}

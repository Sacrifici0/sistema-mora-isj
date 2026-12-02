import { useEffect, useRef, useState, type FormEvent } from 'react'
import { ArrowClockwise, CircleNotch, Minus, Plus } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { formatearImporteInformado } from '@/shared/lib/decimal'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero } from '@/shared/lib/formato'
import { ErrorPanel, PanelLateral } from '@/shared/ui/PanelLateral'
import { Paginacion } from '@/shared/ui/Paginacion'
import {
  buscarPadrones,
  crearMuestra,
  previsualizarCartera,
} from '../api/seguimiento'

import type {
  Muestra,
  NuevaMuestra,
  PadronBusqueda,
  Periodicidad,
  PrevisualizacionCartera,
} from '../types/seguimiento'
const MAXIMO_INDIVIDUAL = 1000

const mensajeDeError = (e: unknown) => e instanceof Error ? e.message : 'No se pudo completar la operación.'

export function CrearMuestraPanel({ abierto, onCerrar, onCreada }: { abierto: boolean; onCerrar: () => void; onCreada: (muestra: Muestra) => void }) {
  const { puede } = useAuth()
  // La búsqueda individual requiere el permiso ver_cartera.
// Sin ese permiso se ofrece la selección de toda la cartera.
  const puedeBuscar = puede('ver_cartera')
  const [nombre, setNombre] = useState('')
  const [descripcion, setDescripcion] = useState('')
  const [periodicidad, setPeriodicidad] = useState<Periodicidad>(1)
  const [tipo, setTipo] = useState<NuevaMuestra['tipo'] | ''>('')
  const [busqueda, setBusqueda] = useState('')
  const [resumenCartera, setResumenCartera] =
  useState<PrevisualizacionCartera | null>(null)
  const [cargandoCartera, setCargandoCartera] =useState(false)
  const [intentoCartera, setIntentoCartera] =useState(0)
  const [gestiones, setGestiones] = useState('todos')
  const [pagina, setPagina] = useState(1)
  const [intentoBusqueda, setIntentoBusqueda] = useState(0)
  const listaResultados = useRef<HTMLDivElement>(null)
  const [alturaResultados, setAlturaResultados] = useState(0)
  const [resultados, setResultados] = useState<Awaited<ReturnType<typeof buscarPadrones>>>()
  const [errorBusqueda, setErrorBusqueda] = useState<string>()
  const [seleccion, setSeleccion] = useState<PadronBusqueda[]>([])
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState<string>()

  useEffect(() => {
  setResumenCartera(null)

  if (tipo !== 'cartera') {
    setCargandoCartera(false)
    return
  }

  let vigente = true

  setCargandoCartera(true)
  setError(undefined)

  previsualizarCartera()
    .then(resumen => {
      if (vigente) {
        setResumenCartera(resumen)
      }
    })
    .catch((e: unknown) => {
      if (vigente) {
        setError(mensajeDeError(e))
      }
    })
    .finally(() => {
      if (vigente) {
        setCargandoCartera(false)
      }
    })

  return () => {
    vigente = false
  }
}, [tipo, intentoCartera])

  useEffect(() => {
    setResultados(undefined)
    setAlturaResultados(0)
  }, [abierto, tipo, busqueda, gestiones])

  useEffect(() => {
    const texto = busqueda.trim()
    setErrorBusqueda(undefined)
    if (!abierto || tipo !== 'individual') return
    const controlador = new AbortController()
    const espera = setTimeout(() => {
      buscarPadrones(texto, gestiones === 'todos' ? undefined : gestiones === 'con', pagina, controlador.signal).then(
        respuesta => { if (!controlador.signal.aborted) setResultados(respuesta) },
        (e: unknown) => { if (!controlador.signal.aborted) setErrorBusqueda(mensajeDeError(e)) },
      )
    }, 300)
    return () => {
      controlador.abort()
      clearTimeout(espera)
    }
  }, [abierto, tipo, busqueda, gestiones, pagina, intentoBusqueda])

  const cargandoPadrones = !errorBusqueda && resultados?.meta.current_page !== pagina
  const alternar = (padron: PadronBusqueda) => setSeleccion(previa => previa.some(p => p.id === padron.id)
    ? previa.filter(p => p.id !== padron.id)
    : [...previa, padron])

 const completa = nombre.trim() !== '' && (
  tipo === 'individual'
    ? puedeBuscar &&
      seleccion.length > 0 &&
      seleccion.length <= MAXIMO_INDIVIDUAL
    : tipo === 'cartera' && !cargandoCartera &&
      (resumenCartera?.padrones ?? 0) > 0
)

  const enviar = async (evento: FormEvent) => {
  evento.preventDefault()

  if (!completa || guardando) return

  setGuardando(true)
  setError(undefined)

  const comunes = {
    nombre: nombre.trim(),
    descripcion: descripcion.trim() || undefined,
    periodicidad_meses: periodicidad,
  }

  try {
    const muestra = await crearMuestra(
      tipo === 'individual'
        ? {
            ...comunes,
            tipo: 'individual',
            padron_ids: seleccion.map(p => p.id),
          }
        : {
            ...comunes,
            tipo: 'cartera',
          }
    )

    if (muestra.estado_generacion === 'completada') {
  toast.success('Muestra creada con su corte inicial.')
} else if (muestra.estado_generacion === 'fallida') {
  toast.error('No se pudo completar la generación de la muestra.')
} else {
  toast.success(
    'Solicitud recibida. La muestra se generará en segundo plano.'
  )
}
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
        <div className={`grid items-end transition-[grid-template-columns] duration-200 motion-reduce:transition-none ${tipo === 'individual' ? 'grid-cols-[1fr_1fr]' : 'grid-cols-[1fr_0fr]'}`}>
          <div className={`min-w-0 space-y-1.5 transition-[padding] duration-200 motion-reduce:transition-none ${tipo === 'individual' ? 'pr-2' : ''}`}>
            <Label htmlFor="muestra-tipo">Cómo elegir los padrones</Label>
            <Select value={tipo} onValueChange={valor => setTipo(valor as NuevaMuestra['tipo'])}>
              <SelectTrigger id="muestra-tipo" className="w-full"><SelectValue placeholder="Seleccioná una opción" /></SelectTrigger>
              <SelectContent>
                {puedeBuscar && <SelectItem value="individual">Selección individual</SelectItem>}
                <SelectItem value="cartera">Toda la cartera pendiente</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div inert={tipo !== 'individual'} className={`min-w-0 overflow-hidden transition-opacity duration-200 motion-reduce:transition-none ${tipo === 'individual' ? 'opacity-100' : 'opacity-0'}`}>
            <div className="space-y-1.5 pl-2">
              <Label htmlFor="muestra-gestiones">Gestiones</Label>
              <Select value={gestiones} disabled={tipo !== 'individual'} onValueChange={v => { setGestiones(v); setPagina(1) }}>
                <SelectTrigger id="muestra-gestiones" className="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="todos">Todos</SelectItem>
                  <SelectItem value="con">Con gestión</SelectItem>
                  <SelectItem value="sin">Sin gestión</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </div>

        {tipo === 'cartera' && (
  <div className="space-y-3">

    <div className="rounded-lg border border-border bg-secondary/30 p-4 space-y-3">

      <h3 className="text-sm font-semibold">
        Cartera pendiente institucional
      </h3>

      {cargandoCartera && (
        <p
          role="status"
          className="text-sm text-muted-foreground"
        >
          Consultando cartera pendiente…
        </p>
      )}

      {resumenCartera && (
        <>
          <div>
            <p className="text-xs text-muted-foreground">
              Padrones pendientes
            </p>

            <p className="text-2xl font-semibold tabular-nums">
              {formatearEntero(resumenCartera.padrones)}
            </p>
          </div>

          <div>
            <p className="text-xs text-muted-foreground">
              Importe vencido inicial estimado
            </p>

            <p className="text-lg font-semibold tabular-nums">
              {formatearImporteInformado(
                resumenCartera.importe_vencido
              )}
            </p>
          </div>

          {resumenCartera.padrones === 0 && (
            <p className="text-sm text-muted-foreground">
              No hay padrones pendientes para crear la muestra.
            </p>
          )}
        </>
      )}

      <Button
        type="button"
        variant="outline"
        size="sm"
        disabled={cargandoCartera || guardando}
        onClick={() => setIntentoCartera(v => v + 1)}
      >
        Actualizar cartera
      </Button>

    </div>

    <p className="text-xs text-muted-foreground">
      Se incluirán los padrones pendientes al momento
      en que el sistema procese la solicitud, según las
      últimas importaciones institucionales completas.
      La cantidad definitiva puede variar respecto
      a esta previsualización.
    </p>

    <p className="text-xs text-muted-foreground">
      Los integrantes y los importes del corte inicial
      quedarán registrados. Las sincronizaciones posteriores
      no modificarán ese registro histórico.
    </p>

    <p className="text-xs text-muted-foreground">
      La generación se realizará en segundo plano.
      Podés continuar utilizando el sistema mientras
      se registra la cartera y su corte inicial.
    </p>

  </div>
)}

        {tipo === 'individual' && (
          <div className="space-y-3">
            <div className="space-y-1.5">
              <Label htmlFor="muestra-busqueda">Buscar padrón</Label>
              <Input id="muestra-busqueda" type="search" maxLength={120} placeholder="CM o contribuyente" value={busqueda} onChange={e => { setBusqueda(e.target.value); setPagina(1) }} />
            </div>
            {errorBusqueda && <div>
              <ErrorPanel mensaje={errorBusqueda} />
              <Button type="button" size="sm" variant="outline" onClick={() => setIntentoBusqueda(i => i + 1)}><ArrowClockwise aria-hidden />Reintentar búsqueda</Button>
            </div>}
            {resultados ? (
              resultados.data.length ? <>
                <div ref={listaResultados} style={{ minHeight: alturaResultados }} className="relative" aria-busy={cargandoPadrones}>
                  <ListaPadrones titulo="Resultados" padrones={resultados.data} seleccion={seleccion} onAlternar={alternar} />
                  {cargandoPadrones && <div className="pointer-events-none absolute inset-0 grid place-items-center bg-background/65"><CargaPadrones /></div>}
                </div>
                {resultados.meta.last_page > 1 && <Paginacion meta={resultados.meta} sustantivo="padrones"
                  cargando={cargandoPadrones}
                  onCambiar={nuevaPagina => {
                    setAlturaResultados(listaResultados.current?.offsetHeight ?? 0)
                    setPagina(nuevaPagina)
                  }} />}
              </> : <p role="status">No se encontraron padrones.</p>
            ) : cargandoPadrones && <CargaPadrones />}
            <ListaPadrones titulo={`Seleccionados (${formatearEntero(seleccion.length)})`} padrones={seleccion} seleccion={seleccion} onAlternar={alternar} />
            {seleccion.length > MAXIMO_INDIVIDUAL && <ErrorPanel mensaje={`Podés seleccionar hasta ${formatearEntero(MAXIMO_INDIVIDUAL)} padrones.`} />}
          </div>
        )}

        <Button
  type="submit"
  className="w-full"
  disabled={!completa || guardando}
>
  {guardando
    ? 'Enviando solicitud…'
    : 'Crear muestra'}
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

function CargaPadrones() {
  return <p role="status" className="flex items-center gap-2 rounded-md bg-background px-3 py-2 text-sm">
    <CircleNotch aria-hidden className="size-4 text-primary motion-safe:animate-spin" />Cargando padrones…
  </p>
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
                <Button
                  type="button"
                  size="sm"
                  variant={elegido ? 'destructive' : 'ghost'}
                  className={elegido ? 'border-destructive/30' : 'border-exito/30 bg-exito/10 text-exito-texto hover:bg-exito/20 hover:text-exito-texto dark:hover:bg-exito/20'}
                  aria-label={`${elegido ? 'Quitar' : 'Agregar'} padrón ${padron.cm}`}
                  onClick={() => onAlternar(padron)}
                >
                  {elegido ? <Minus aria-hidden /> : <Plus aria-hidden />}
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

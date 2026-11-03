import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { toast } from 'sonner'
import { CircleNotch } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet'
import { ApiError } from '@/shared/api/http'
import { actualizar, crear, guardarGeneral, obtener, obtenerGeneral, type Clasificacion, type DatosClasificacion, type General } from './api'
import { etiquetasRangos, limitesValidos, normalizarCodigos } from './formulario'

export type SeleccionEditor = 'nuevo' | 'general' | number
type Props = { seleccion: SeleccionEditor; onCerrar: () => void; onGuardado: () => void }
type DatosEditor = { clase: Clasificacion | null; general: General }
const mensaje = (error: unknown) => error instanceof Error ? error.message : 'No se pudo completar la operación.'

export function EditorClasificacion({ seleccion, onCerrar, onGuardado }: Props) {
  const [datos, setDatos] = useState<DatosEditor | null>(null)
  const [error, setError] = useState<string>()
  const [intento, setIntento] = useState(0)
  const ocupado = useRef(false)
  const [focoAnterior] = useState(() => document.activeElement as HTMLElement | null)
  useEffect(() => {
    const controlador = new AbortController()
    Promise.all([obtenerGeneral(controlador.signal), typeof seleccion === 'number' ? obtener(seleccion, controlador.signal) : Promise.resolve(null)])
      .then(([general, clase]) => { if (!controlador.signal.aborted) setDatos({ general, clase }) })
      .catch(e => { if (!controlador.signal.aborted) setError(mensaje(e)) })
    return () => controlador.abort()
  }, [seleccion, intento])
  const recargar = () => {
    setDatos(null)
    setError(undefined)
    setIntento(n => n + 1)
  }
  const cerrar = () => { if (!ocupado.current) onCerrar() }
  return <Sheet open onOpenChange={abierto => { if (!abierto) cerrar() }}>
    <SheetContent
      onEscapeKeyDown={evento => { if (ocupado.current) evento.preventDefault() }}
      onInteractOutside={evento => evento.preventDefault()}
      onCloseAutoFocus={evento => {
        evento.preventDefault()
        if (focoAnterior?.isConnected) focoAnterior.focus()
        else document.getElementById('nueva-clasificacion')?.focus()
      }}
    >
      <header className="space-y-2 border-b border-border px-6 py-4">
        <SheetTitle>{seleccion === 'general' ? 'Configuración general de mora' : seleccion === 'nuevo' ? 'Nueva clasificación' : 'Editar clasificación'}</SheetTitle>
        <SheetDescription>{seleccion === 'general'
          ? 'Estos rangos se aplican cuando una clasificación no tiene límites propios o no hay una regla coincidente.'
          : 'Definí la combinación de PADTIPO y códigos, y los límites de los tres segmentos.'}</SheetDescription>
      </header>
      {datos ? <Formulario key={intento} datos={datos} esGeneral={seleccion === 'general'}
        onCerrar={cerrar} onGuardado={onGuardado} onRecargar={recargar} onOcupado={valor => { ocupado.current = valor }} />
        : <div className="flex min-h-0 flex-1 flex-col">
          <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
            {error ? <p role="alert">{error}</p> : <>
              <p role="status" className="flex items-center gap-2 text-sm text-muted-foreground">
                <CircleNotch className="size-4 shrink-0 animate-spin motion-reduce:animate-none" aria-hidden />
                Cargando configuración…
              </p>
              <div aria-hidden="true" className="space-y-6">
                {seleccion !== 'general' && <>
                  {[0, 1, 2].map(campo => <div key={campo} className="space-y-2">
                    <Skeleton className="h-4 w-28 motion-reduce:animate-none" />
                    <Skeleton className={`${campo === 1 ? 'h-20' : 'h-9'} w-full motion-reduce:animate-none`} />
                  </div>)}
                </>}
                <div className="space-y-3">
                  <Skeleton className="h-4 w-40 motion-reduce:animate-none" />
                  <div className="grid grid-cols-2 gap-4">
                    {[0, 1].map(limite => <div key={limite} className="space-y-2">
                      <Skeleton className="h-3 w-24 motion-reduce:animate-none" />
                      <Skeleton className="h-9 w-full motion-reduce:animate-none" />
                    </div>)}
                  </div>
                  <Skeleton className="h-16 w-full motion-reduce:animate-none" />
                </div>
              </div>
            </>}
          </div>
          <footer className="flex justify-end gap-2 border-t border-border px-6 py-4">
            {error && <Button variant="outline" onClick={recargar}>Reintentar</Button>}
            <Button variant="ghost" onClick={cerrar}>Cerrar</Button>
          </footer>
        </div>}
    </SheetContent>
  </Sheet>
}

function Formulario({ datos, esGeneral, onCerrar, onGuardado, onRecargar, onOcupado }: {
  datos: DatosEditor; esGeneral: boolean; onCerrar: () => void; onGuardado: () => void; onRecargar: () => void; onOcupado: (valor: boolean) => void
}) {
  const { clase, general } = datos
  const [nombre, setNombre] = useState(clase?.nombre ?? '')
  const [descripcion, setDescripcion] = useState(clase?.descripcion ?? '')
  const [padTipo, setPadTipo] = useState(clase?.pad_tipo ?? '')
  const [modo, setModo] = useState<'incluye' | 'excluye'>(clase?.modo_codigos ?? 'incluye')
  const [codigos, setCodigos] = useState(clase?.codigos?.join(', ') ?? '')
  const [heredar, setHeredar] = useState(clase ? clase.configuracion === null : true)
  const limites = clase?.configuracion ?? general
  const [temprana, setTemprana] = useState(String(limites.temprana_hasta))
  const [inicial, setInicial] = useState(String(limites.inicial_hasta))
  const [guardando, setGuardando] = useState(false)
  const envio = useRef(false)
  const formularioRef = useRef<HTMLFormElement>(null)
  useEffect(() => { formularioRef.current?.querySelector('input')?.focus() }, [])
  const [errores, setErrores] = useState<Record<string, string[]>>({})
  const [error, setError] = useState<string>()
  const [conflicto, setConflicto] = useState(false)
  const propios = esGeneral || !heredar
  const rangoValido = limitesValidos(temprana, inicial)
  const vista = propios
    ? (rangoValido ? etiquetasRangos({ temprana_hasta: Number(temprana), inicial_hasta: Number(inicial) }) : null)
    : etiquetasRangos(general)

  const guardar = async (evento: FormEvent) => {
    evento.preventDefault()
    if (envio.current || conflicto) return
    const validacion: Record<string, string[]> = {}
    if (propios && !rangoValido) validacion.limites = ['Ingresá límites enteros: temprana desde cero e inicial mayor que temprana, hasta 2147483646 días.']
    let normalizados: string[] = []
    if (!esGeneral) {
      try { normalizados = normalizarCodigos(codigos) } catch (e) { validacion.codigos = [mensaje(e)] }
      if (!nombre.trim()) validacion.nombre = ['Ingresá el nombre de la clasificación.']
      if (!padTipo.trim()) validacion.pad_tipo = ['Ingresá el PADTIPO.']
    }
    setErrores(validacion)
    setError(undefined)
    if (Object.keys(validacion).length) return
    envio.current = true
    onOcupado(true)
    setGuardando(true)
    try {
      const configuracion = { temprana_hasta: Number(temprana), inicial_hasta: Number(inicial) }
      if (esGeneral) await guardarGeneral(configuracion, general.version)
      else {
        const entrada: DatosClasificacion = {
          nombre: nombre.trim(), descripcion: descripcion.trim() || null, pad_tipo: padTipo.trim().toUpperCase(),
          modo_codigos: modo, codigos: normalizados, estado: clase?.estado ?? 'activo', configuracion: propios ? configuracion : null,
        }
        if (clase) await actualizar(clase.id, entrada, clase.version)
        else await crear(entrada)
      }
      toast.success(esGeneral ? 'Configuración general actualizada.' : 'Clasificación guardada.')
      onGuardado()
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrores(e.errors)
        setError('Revisá los campos indicados antes de guardar.')
      } else {
        setError(mensaje(e))
        if (e instanceof ApiError && e.status === 409) setConflicto(true)
      }
    } finally {
      envio.current = false
      onOcupado(false)
      setGuardando(false)
    }
  }
  const errorCampo = (campo: string) => Object.entries(errores).filter(([clave]) => clave === campo || clave.startsWith(`${campo}.`)).flatMap(([, mensajes]) => mensajes)
  const campo = (clave: string, etiqueta: string, control: ReactNode) => <div className="grid gap-1.5">
    <Label htmlFor={`mora-${clave}`}>{etiqueta}</Label>{control}
    {errorCampo(clave).length > 0 && <p id={`error-${clave}`} role="alert" className="text-sm text-destructive">{errorCampo(clave).join(' ')}</p>}
  </div>
  const accesibilidad = (clave: string) => ({ id: `mora-${clave}`, 'aria-invalid': errorCampo(clave).length > 0, 'aria-describedby': errorCampo(clave).length ? `error-${clave}` : undefined })
  return <form ref={formularioRef} onSubmit={guardar} className="flex min-h-0 flex-1 flex-col">
    <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
      {error && <div role="alert" className="space-y-2 border-l-2 border-destructive bg-destructive/10 p-3 text-sm">
        <p>{error}</p>
        {conflicto && <><p>Tu edición se conserva. Para volver a editar, cargá la versión guardada; eso descartará los cambios de este formulario.</p><Button type="button" variant="outline" onClick={onRecargar}>Cargar versión guardada</Button></>}
      </div>}
      <fieldset disabled={guardando || conflicto} className="space-y-5">
        {!esGeneral && <>
          {campo('nombre', 'Nombre', <Input {...accesibilidad('nombre')} value={nombre} onChange={e => setNombre(e.target.value)} maxLength={120} required />)}
          {campo('descripcion', 'Descripción (opcional)', <Input {...accesibilidad('descripcion')} value={descripcion} onChange={e => setDescripcion(e.target.value)} maxLength={1000} />)}
          {campo('pad_tipo', 'PADTIPO', <Input {...accesibilidad('pad_tipo')} value={padTipo} onChange={e => setPadTipo(e.target.value)} maxLength={30} required />)}
          {campo('modo_codigos', 'Regla de códigos', <Select value={modo} onValueChange={valor => setModo(valor as 'incluye' | 'excluye')} disabled={guardando || conflicto}>
            <SelectTrigger {...accesibilidad('modo_codigos')} className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="incluye">Incluye estos códigos</SelectItem><SelectItem value="excluye">Todos excepto estos códigos</SelectItem></SelectContent>
          </Select>)}
          {campo('codigos', modo === 'incluye' ? 'Códigos incluidos' : 'Códigos excluidos', <Input {...accesibilidad('codigos')} value={codigos} onChange={e => setCodigos(e.target.value)} required />)}
          <p className="text-xs text-muted-foreground">Hasta 50 códigos, separados por comas, espacios o punto y coma. Se quitan ceros iniciales y duplicados. Una deuda puede coincidir con varias clasificaciones.</p>
          {campo('perfil', 'Rangos de mora', <Select value={heredar ? 'general' : 'propio'} onValueChange={valor => setHeredar(valor === 'general')} disabled={guardando || conflicto}>
            <SelectTrigger id="mora-perfil" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent><SelectItem value="general">Usar configuración general</SelectItem><SelectItem value="propio">Definir rangos propios</SelectItem></SelectContent>
          </Select>)}
        </>}
        {propios && <div className="grid gap-4 sm:grid-cols-2">
          {campo(esGeneral ? 'temprana_hasta' : 'configuracion.temprana_hasta', 'Temprana: último día', <Input {...accesibilidad(esGeneral ? 'temprana_hasta' : 'configuracion.temprana_hasta')} type="number" min={0} max={2147483645} step={1} value={temprana} onChange={e => setTemprana(e.target.value)} required />)}
          {campo(esGeneral ? 'inicial_hasta' : 'configuracion.inicial_hasta', 'Inicial: último día', <Input {...accesibilidad(esGeneral ? 'inicial_hasta' : 'configuracion.inicial_hasta')} type="number" min={Number(temprana) + 1} max={2147483646} step={1} value={inicial} onChange={e => setInicial(e.target.value)} required />)}
        </div>}
        {errores.limites && <p role="alert" className="text-sm text-destructive">{errores.limites[0]}</p>}
        {errores.configuracion && <p role="alert" className="text-sm text-destructive">{errores.configuracion.join(' ')}</p>}
        <div className="rounded-sm border border-border bg-muted/40 p-3 text-sm" aria-live="polite">
          <p className="mb-2 font-medium">Rangos resultantes (días)</p>
          {vista ? <dl className="grid grid-cols-2 gap-2">{['Temprana', 'Inicial', 'Tardía'].map((nombre, indice) => <div key={nombre} className="contents"><dt>{nombre}</dt><dd>{vista[indice]}</dd></div>)}</dl>
            : <p>Completá límites válidos para ver los rangos.</p>}
          <p className="mt-3 text-xs text-muted-foreground">Los inicios se calculan automáticamente, sin huecos ni superposiciones. Los cambios se aplican en la próxima consulta de Cartera.</p>
        </div>
      </fieldset>
    </div>
    <footer className="flex justify-end gap-2 border-t border-border p-4">
      <Button type="button" variant="outline" onClick={onCerrar} disabled={guardando}>Cancelar</Button>
      <Button type="submit" disabled={guardando || conflicto}>{guardando ? 'Guardando…' : 'Guardar'}</Button>
    </footer>
  </form>
}

import { useEffect, useMemo, useRef, useState } from 'react'
import { useParams } from 'react-router'
import { BotonVolver } from '@/shared/ui/BotonVolver'
import { CargandoConsulta } from '@/shared/ui/CargandoConsulta'
import { ArrowClockwise, Receipt, MapPin, Handshake, MagnifyingGlass, CircleNotch, X, NotePencil, Money } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { DatePicker } from '@/components/ui/date-picker'
import { Label } from '@/components/ui/label'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { ConveniosPerfil, PendientesContribuyente, usePendientesPerfil, type Fila } from './PendientesContribuyente'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearDiasMora, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { GestionesFicha as GestionesPadron } from '@/features/gestiones/components/GestionesFicha'
import { api } from '@/shared/api/http'
import type { Gestion, RespuestaGestiones } from '@/features/gestiones/types/gestiones'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import { DatosPendientes } from '@/features/cartera/components/DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
import { DetalleGestionPanel } from '@/features/gestiones/components/DetalleGestionPanel'
import { formatearImporteInformado as formatearImporte, sumarImportes } from '@/shared/lib/decimal'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import { obtenerContribuyente } from './api/contribuyentes'
import type { ContribuyenteDetalle, PadronDetalle } from './types/contribuyente'

const pestanas = [
  ['padrones', 'Padrones', MapPin], ['gestiones', 'Gestiones', NotePencil], ['cobros', 'Cobros', Money], ['facturas', 'Facturas pendientes', Receipt],
  ['convenios', 'Convenios pendientes', Handshake],
] as const

const fechaValidaMora = (fecha?: string | null): fecha is string => !!fecha && fecha !== '1000-01-01'
const sinPadrones: PadronDetalle[] = []
const clavePadron = (fuente: string | null, cm?: string) => `${fuente}:${String(cm ?? '').replace(/^0+(?=\d)/, '')}`

export function ContribuyentePage() {
  const { id } = useParams<{ id: string }>()
  return <Perfil key={id} id={id} />
}

function Perfil({ id }: { id?: string }) {
  const [tab, setTab] = useState('padrones')
  const [pendientesVisitados, setPendientesVisitados] = useState({ facturas: false, convenios: false })
  const [contribuyente, setContribuyente] = useState<ContribuyenteDetalle | null>(null)
  const padrones = contribuyente?.padrones ?? sinPadrones
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const pendientes = usePendientesPerfil(contribuyente?.documento?.trim() ? contribuyente.id : undefined, 'facturas')

  useEffect(() => {
    const controlador = new AbortController()
    const { signal } = controlador

    async function cargar() {
      setCargando(true)
      setError(null)
      setContribuyente(null)

      const contribuyenteId = Number(id)
      if (!Number.isSafeInteger(contribuyenteId) || contribuyenteId <= 0) {
        setError('El identificador del contribuyente no es válido.')
        setCargando(false)
        return
      }

      try {
        const datos = await obtenerContribuyente(contribuyenteId, signal)
        if (signal.aborted) return
        setContribuyente(datos)
      } catch {
        if (!signal.aborted) setError('No se pudo cargar la ficha del contribuyente.')
      } finally {
        if (!signal.aborted) setCargando(false)
      }
    }

    void cargar()
    return () => controlador.abort()
  }, [id])

  const resumen = useMemo(() => {
    const deudas = padrones.flatMap((padron) => padron.deudas ?? [])
    return {
      vencida: sumarImportes(deudas.map(deuda => deuda.importe_vencido)),
      origenes: [...new Set(deudas.map(d => d.fuente).filter(f => f === 'SUCIVE' || f === 'Geo Tributo'))].join(' y '),
    }
  }, [padrones])

  const respuesta = pendientes.resultado
  const consultandoPendientes = !!contribuyente?.documento?.trim() && !respuesta
  const informados = useMemo(() => new Map((respuesta?.filas ?? []).map(f => [clavePadron(f.origen, f.CM), f])), [respuesta])
  const locales = new Set(padrones.flatMap(p => p.deudas.map(d => clavePadron(d.fuente, p.cm))))
  const completo = !!respuesta?.filas && !respuesta.sinOrigen && !respuesta.filas.some(f => !f.CM || f.IMPORTE_DEUDA == null)
  const total = completo ? (informados.size ? sumarImportes([...informados.values()].map(f => f.IMPORTE_DEUDA ?? null)) : '0.00') : null
  const primerVencimiento = [...informados.values()].map(f => f.DEUDA_DESDE).concat(padrones.flatMap(p => p.deudas.map(d => d.fecha_primera_vencida ?? undefined))).filter(fechaValidaMora).sort()[0] ?? ''

  return (
    <div className="space-y-6">
      <BotonVolver destinoDirecto="/cartera" />

      {cargando && (
        <div role="status" aria-label="Cargando la ficha" className="space-y-4">
          <Skeleton className="h-8 w-72" />
          <Skeleton className="h-4 w-96" />
          <Skeleton className="h-24 w-full" />
          <Skeleton className="h-64 w-full" />
        </div>
      )}

      {!cargando && error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}

      {!cargando && contribuyente && (
        <>
          <header className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
            <div>
            <h2 className="text-2xl font-semibold tracking-tight">{contribuyente.nombre ?? 'Nombre no informado'}</h2>
            <dl className="mt-3 flex flex-wrap gap-x-8 gap-y-3 text-sm">
              <Dato etiqueta="Documento" valor={contribuyente.documento ?? SIN_DATO} mono />
              <Dato etiqueta="Estado" valor={etiquetaEstado(contribuyente.estado)} />
              {contribuyente.codigo && <Dato etiqueta="Código" valor={contribuyente.codigo} mono />}
              {contribuyente.tipo_persona?.trim() && <Dato etiqueta="Tipo de persona" valor={etiquetaTipoPersona(contribuyente.tipo_persona)} />}
            </dl>
            </div>
          <section
            aria-label="Deuda y contactos del contribuyente"
            className="grid items-start gap-4 rounded-sm border border-border bg-card px-5 py-4 sm:grid-cols-[auto_minmax(0,1fr)]"
          >
              <div aria-live="polite">
                {consultandoPendientes && (
                  <p className="mb-2 flex items-center gap-2 rounded-sm bg-primary/5 px-2 py-1.5 text-sm font-medium">
                    <CircleNotch aria-hidden className="size-4 shrink-0 text-primary motion-safe:animate-spin" />
                    Consultando la deuda actualizada{resumen.origenes && ` en ${resumen.origenes}`}…
                  </p>
                )}
                {respuesta && total === null && (
                  <div className="mb-2 space-y-1 text-sm">
                    <p>No se pudo actualizar la deuda. Se muestran los datos de cartera.</p>
                    <Button size="sm" variant="outline" onClick={pendientes.reintentar}><ArrowClockwise aria-hidden />Reintentar</Button>
                  </div>
                )}
                <p className="text-sm text-muted-foreground">{total !== null ? `Deuda informada por ${respuesta?.origenes?.join(' y ')}` : 'Deuda registrada en cartera'}</p>
               <p className="mt-1 font-heading text-3xl font-semibold tracking-tight tabular-nums">{formatearImporte(total ?? resumen.vencida)}</p>
                <p className="text-sm text-muted-foreground">{total !== null
                  ? `${informados.size} ${informados.size === 1 ? 'padrón' : 'padrones'} con pendientes`
                  : `${padrones.length} ${padrones.length === 1 ? 'padrón registrado' : 'padrones registrados'}`}</p>
              </div>
             <div className="min-w-0 border-t pt-3 sm:border-t-0 sm:border-l sm:pt-0 sm:pl-4">
               <ContactosPanel ambito="contribuyentes" entidadId={contribuyente.id} compacto incluirPadrones />
            </div>
          </section>
          </header>
          <Tabs value={tab} onValueChange={valor => {
            setTab(valor)
            if (valor === 'facturas' || valor === 'convenios') {
              setPendientesVisitados(prev => prev[valor] ? prev : { ...prev, [valor]: true })
            }
          }} className="ficha-cuenta" activationMode="manual">
            <TabsList aria-label="Perfil del contribuyente" className="flex w-full justify-start rounded-none border-0 border-b bg-transparent p-0">
              {pestanas.map(([valor, texto, Icono]) => <TabsTrigger key={valor} value={valor} className="flex items-center gap-2 rounded-none border-b-2 border-transparent data-[state=active]:border-primary data-[state=active]:bg-transparent data-[state=active]:text-primary data-[state=active]:shadow-none focus-visible:-outline-offset-2"><Icono className="size-4" aria-hidden />{texto}</TabsTrigger>)}
            </TabsList>
          <TabsContent value="padrones" forceMount hidden={tab !== 'padrones'}>
            <div className="space-y-4">{padrones.map(p => <FichaPadron key={p.id} padron={p} informados={informados} />)}
              {[...informados].filter(([clave]) => !locales.has(clave)).map(([clave, f]) => <article key={clave} className="space-y-3 rounded-md border bg-card px-5 py-4">
                <h4 className="font-heading text-xl font-semibold">Padrón {f.NUMERO_PADRON ?? `CM ${f.CM}`}</h4>
                <p className="text-sm text-muted-foreground">{[f.origen, `CM ${f.CM}`, f.MATRICULA && `Matrícula ${f.MATRICULA}`, 'Informado por documento'].filter(Boolean).join(' · ')}</p>
                <div className="flex flex-wrap gap-x-8 gap-y-3"><Cifra etiqueta="Importe informado" valor={formatearImporte(f.IMPORTE_DEUDA)} /><Cifra etiqueta="Facturas vencidas" valor={f.CANT_FACT_VENC ?? SIN_DATO} />
                  {f.DEUDA_DESDE && <Cifra etiqueta="Primer vencimiento" valor={fechaValidaMora(f.DEUDA_DESDE) ? formatearFecha(f.DEUDA_DESDE) : 'Fecha a verificar'} />}</div>
              </article>)}
              {consultandoPendientes
                ? <CargandoConsulta icono={MapPin} mensaje="Consultando padrones en la API…" />
                : respuesta && !respuesta.filas
                  ? <div className="flex flex-wrap items-center gap-3">
                      <p role="alert">No se pudieron consultar los padrones en la API.</p>
                      <Button variant="outline" size="sm" onClick={pendientes.reintentar}><ArrowClockwise aria-hidden />Reintentar</Button>
                    </div>
                  : !padrones.length && !informados.size && <p>El contribuyente no tiene padrones registrados en cartera.</p>}
            </div>
          </TabsContent>
          <TabsContent value="gestiones"><GestionesPerfil persona={contribuyente} padrones={padrones} /></TabsContent>
          <TabsContent value="cobros" forceMount hidden={tab !== 'cobros'}>
            <CobrosPerfil persona={contribuyente} padrones={padrones} primerVencimiento={primerVencimiento} />
          </TabsContent>
          {(['facturas', 'convenios'] as const).map(tipo => <TabsContent key={tipo} value={tipo}
            forceMount={pendientesVisitados[tipo] ? true : undefined} hidden={tab !== tipo}>
            {contribuyente.documento?.trim()
               ? tipo === 'facturas' ? <PendientesContribuyente tipo={tipo} consulta={pendientes} /> : <ConveniosPerfil id={contribuyente.id} />
              : <p className="text-sm text-muted-foreground">El contribuyente no tiene documento asociado.</p>}
          </TabsContent>)}
          </Tabs>
        </>
      )}
    </div>
  )
}

type CobroConsultado = { numero_cobro: string; fecha_cobro: string; importe_informado: string | null; motivo_anulacion: string | null }
type ConsultaCobros = { padrones: Record<string, CobroConsultado[]>; consultado_en: string; desde: string; hasta: string }

type PropsPerfil = { persona: ContribuyenteDetalle; padrones: PadronDetalle[] }

function GestionesPerfil({ persona, padrones }: PropsPerfil) {
  const [gestiones, setGestiones] = useState<Gestion[]>()
  const [errorGestiones, setErrorGestiones] = useState(false)
  const [revision, setRevision] = useState(0)
  const [seleccion, setSeleccion] = useState<number | null>(null)
  useEffect(() => {
    const abort = new AbortController()
    async function cargar() {
      const lista: Gestion[] = []
      for (let page = 1; ; page++) {
        const r = await api.get<RespuestaGestiones>(`/gestiones?contribuyente_id=${persona.id}&per_page=100&page=${page}`, { signal: abort.signal })
        lista.push(...r.data)
        if (page >= r.meta.last_page || !r.data.length) break
      }
      if (!abort.signal.aborted) { setGestiones(lista); setErrorGestiones(false) }
    }
    cargar().catch(() => { if (!abort.signal.aborted) setErrorGestiones(true) })
    return () => abort.abort()
  }, [persona.id, revision])
  const deudas = new Set(padrones.flatMap(p => p.deudas.map(d => d.id)))
  const generales = gestiones?.filter(g => !deudas.has(g.deuda?.id))
  return <section className="space-y-4">
    {errorGestiones ? <p role="alert">No se pudieron cargar las gestiones. <Button variant="outline" onClick={() => setRevision(r => r + 1)}><ArrowClockwise aria-hidden />Reintentar</Button></p> : !gestiones && <p role="status">Cargando gestiones…</p>}
    {gestiones?.length === 0 && <p>Sin gestiones realizadas.</p>}
    {padrones.map(p => {
      const filas = gestiones?.filter(g => p.deudas.some(d => d.id === g.deuda?.id))
      return filas?.length ? <div key={p.id} className="rounded-md border bg-card"><GestionesPadron titulo={`Padrón ${p.numero_padron ?? `CM ${p.cm}`}`} gestiones={filas} seleccionar={setSeleccion} /></div> : null
    })}
    {!!generales?.length && <GestionesPadron titulo="Gestiones generales del contribuyente" gestiones={generales} seleccionar={setSeleccion} />}
    <DetalleGestionPanel gestionId={seleccion} onCerrar={() => setSeleccion(null)} onActualizada={() => setRevision(r => r + 1)} />
  </section>
}

function CobrosPerfil({ persona, padrones, primerVencimiento }: PropsPerfil & { primerVencimiento: string }) {
  const [consulta, setConsulta] = useState<ConsultaCobros>()
  const [procesando, setProcesando] = useState(false)
  const peticionCobros = useRef<AbortController | null>(null)
  const [cancelada, setCancelada] = useState(false)
  useEffect(() => () => peticionCobros.current?.abort(), [])
  const [error, setError] = useState('')
  const [desdeElegido, setDesde] = useState<string>()
  const desde = desdeElegido ?? primerVencimiento
  const hoy = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Montevideo' }).format(new Date())
  const [hasta, setHasta] = useState(hoy)
  const motivo = !persona.documento?.trim() ? 'El contribuyente no tiene documento asociado.' : ''
  const errorPeriodo = !desde || !hasta ? 'Seleccioná ambas fechas para consultar cobros.' : desde > hasta ? 'Desde no puede ser posterior a Hasta.' : hasta > hoy ? 'Hasta no puede ser posterior a hoy.' : ''
  async function consultar() {
    if (peticionCobros.current || motivo || errorPeriodo) return
    const controlador = new AbortController()
    peticionCobros.current = controlador
    setProcesando(true); setError(''); setCancelada(false)
    try {
      const datos = await api.get<ConsultaCobros>(`/contribuyentes/${persona.id}/consulta-cobros?${new URLSearchParams({ desde, hasta })}`, { signal: controlador.signal })
      if (!controlador.signal.aborted) setConsulta(datos)
    } catch (e) {
      if (!controlador.signal.aborted) setError(e instanceof Error ? e.message : 'No se pudieron consultar los cobros.')
    } finally {
      if (peticionCobros.current === controlador) { peticionCobros.current = null; setProcesando(false) }
    }
  }
  const cantidad = consulta ? Object.values(consulta.padrones).flat().length : 0
  const accionCobros = <div className="space-y-3">
    {motivo ? <p className="text-sm text-muted-foreground">{motivo}</p> : <fieldset className="space-y-2"><legend className="text-sm font-medium">Último cobro por padrón</legend>
      <div className="flex flex-wrap items-end gap-3">
        <div className="grid gap-1"><Label htmlFor="cobros-desde">Desde</Label><DatePicker id="cobros-desde" etiqueta="Desde" value={desde} onChange={setDesde} hasta={hoy} disabled={procesando} /></div>
        <div className="grid gap-1"><Label htmlFor="cobros-hasta">Hasta</Label><DatePicker id="cobros-hasta" etiqueta="Hasta" value={hasta} onChange={setHasta} hasta={hoy} disabled={procesando} /></div>
        <Button variant="outline" className="h-10" disabled={procesando || !!errorPeriodo} onClick={consultar}>{procesando ? <CircleNotch className="motion-safe:animate-spin" aria-hidden /> : error ? <ArrowClockwise aria-hidden /> : <MagnifyingGlass aria-hidden />}{procesando ? 'Consultando…' : error ? 'Reintentar consulta de cobros' : padrones.length > 1 ? 'Consultar cobros de todos los padrones' : 'Consultar cobros'}</Button>
        {procesando && <Button type="button" variant="outline" className="h-10" onClick={() => { peticionCobros.current?.abort(); setCancelada(true) }}><X aria-hidden />Cancelar consulta</Button>}
      </div>{errorPeriodo && <p role="status" className="text-sm text-muted-foreground">{errorPeriodo}</p>}</fieldset>}
    {cancelada && <p role="status" className="text-sm text-muted-foreground">Consulta cancelada.{consulta && ' Se conserva el resultado anterior.'}</p>}
    {error && <p role="alert" className="border-l-2 border-destructive px-3 py-2 text-sm">No se pudo completar la consulta. {error}</p>}
    <div role="status" className="empty:hidden">{consulta && !procesando && !error && <p className="rounded-sm bg-muted px-3 py-2 text-sm font-medium">{cantidad === 0 ? 'No se encontraron cobros' : cantidad === 1 ? 'Se encontró 1 cobro' : `Se encontraron ${cantidad} cobros`} del {formatearFecha(consulta.desde)} al {formatearFecha(consulta.hasta)}.</p>}</div>
  </div>
  if (!padrones.length) return <p>El contribuyente no tiene padrones asociados.</p>
  return <section aria-labelledby="titulo-cobros-perfil" className="space-y-4 rounded-md border bg-card px-4 py-5 sm:px-6">
      <h3 id="titulo-cobros-perfil" className="font-heading text-lg font-semibold">Cobros</h3>
      {accionCobros}
      {padrones.map(p => {
        const cobros = consulta?.padrones[p.id]
        return cobros?.length ? <section key={p.id} className="space-y-2 border-t pt-4 text-sm">
          <h4 className="font-semibold">Padrón {p.numero_padron ?? `CM ${p.cm}`}</h4>
          <ul className="divide-y">{cobros.map(c => <li className="flex flex-wrap items-baseline gap-x-5 gap-y-1 py-2" key={`${c.numero_cobro}/${c.fecha_cobro}`}><span>{formatearFecha(c.fecha_cobro)}</span><span>Cobro n.º {c.numero_cobro}</span><strong className="tabular-nums">{formatearSinMoneda(c.importe_informado)}</strong>{c.motivo_anulacion && <span>{c.motivo_anulacion}</span>}</li>)}</ul>
        </section> : null
      })}
  </section>
}

function FichaPadron({ padron, informados }: { padron: PadronDetalle; informados: Map<string, Fila> }) {
  const institucional = padron.deudas.some(d => d.institucional)
  return <article className="space-y-4" aria-labelledby={`padron-${padron.id}`}><div className="divide-y divide-border rounded-md border bg-card">
    <header className="space-y-1 px-4 py-4 sm:px-6">
      <div className="flex flex-wrap items-baseline gap-3"><h4 id={`padron-${padron.id}`} className="font-heading text-xl font-semibold">Padrón {padron.numero_padron ?? `CM ${padron.cm}`}</h4>
        {padron.estado && <span className="text-sm text-muted-foreground">{etiquetaEstado(padron.estado)}</span>}</div>
       <p className="text-sm text-muted-foreground">{[padron.numero_padron && `CM ${padron.cm}`, padron.pad_tipo && `Tipo de padrón: ${institucional ? padron.pad_tipo : etiquetaTipoPadron(padron.pad_tipo)}`, padron.matricula && `Matrícula ${padron.matricula}`].filter(Boolean).join(' · ')}</p>
      <dl className="flex flex-wrap gap-x-8 gap-y-2 pt-2 empty:hidden">
        {(padron.direccion || padron.numero_puerta) && <Dato etiqueta="Dirección" valor={[padron.direccion, padron.numero_puerta].filter(Boolean).join(' ')} />}
      </dl>
    </header>
    {padron.deudas.length === 0 && <p className="p-4 text-sm text-muted-foreground">Sin deudas registradas en este padrón.</p>}
    {padron.deudas.map((d, i) => <section key={d.id} className="space-y-4 px-4 py-5 sm:px-6">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
        <h5 className="font-semibold">Deuda registrada{padron.deudas.length > 1 && ` ${i + 1}`}</h5>
        <p className="inline-flex items-baseline gap-2 rounded-sm bg-marca/10 px-3 py-1 text-marca-texto">
          <span className="text-sm">Origen:</span>
          <strong className="font-heading text-lg font-semibold">{d.fuente?.trim() || 'No informado'}</strong>
        </p>
      </div>
      <div className="grid gap-5 lg:grid-cols-2">
        <div className="space-y-4">
          <div className="flex flex-wrap items-end gap-x-8 gap-y-3">
            <Cifra etiqueta="Deuda registrada en cartera" valor={formatearImporte(d.importe_vencido)} />
            {informados.has(clavePadron(d.fuente, padron.cm)) && <Cifra etiqueta="Importe informado por documento" valor={formatearImporte(informados.get(clavePadron(d.fuente, padron.cm))?.IMPORTE_DEUDA)} />}
            {d.fecha_primera_vencida && <Cifra etiqueta="Primer vencimiento" valor={fechaValidaMora(d.fecha_primera_vencida) ? formatearFecha(d.fecha_primera_vencida) : 'Fecha a verificar'} />}
            {d.dias_mora != null && <Cifra etiqueta="Antigüedad de la mora" valor={formatearDiasMora(d.dias_mora)} />}
          </div>
          <dl className="flex flex-wrap gap-x-6 gap-y-3 text-sm">
            <Dato etiqueta="Tributos" valor={d.tributo ?? d.tributos_informados} />
            <Dato etiqueta="Clasificación del deudor" valor={d.clasificaciones_deudor.map(c => c.nombre).join(' · ') || 'Sin clasificación'} />
            <Dato etiqueta="Segmento" valor={(d.clasificaciones_deudor.length ? d.clasificaciones_deudor.map(c => (d.clasificaciones_deudor.length > 1 ? `${c.nombre}: ` : '') + (c.segmento?.nombre ?? 'Sin segmento')) : d.segmentos_mora.map(s => s.nombre)).join(' · ') || 'Sin segmento'} />
            {d.importe_total != null && <Dato etiqueta="Deuda total" valor={formatearImporte(d.importe_total)} />}
          </dl>
          {d.actualizado_institucional_en && <p className="text-xs text-muted-foreground">Consulta: {formatearFechaHora(d.actualizado_institucional_en)}</p>}
        </div>
        <DatosPendientes datos={d} soloInformados />
      </div>
    </section>)}
    </div>
  </article>
}

function Dato({ etiqueta, valor, mono }: { etiqueta: string; valor: string | null; mono?: boolean }) {
  return (
    <div>
      <dt className="text-xs text-muted-foreground">{etiqueta}</dt>
      <dd className={mono ? 'mt-0.5 font-mono text-[13px]' : 'mt-0.5'}>{valor ?? SIN_DATO}</dd>
    </div>
  )
}

function Cifra({ etiqueta, valor }: { etiqueta: string; valor: string }) {
  return (
    <div>
      <p className="text-sm text-muted-foreground">{etiqueta}</p>
      <p className="mt-1 text-lg font-medium tabular-nums">{valor}</p>
    </div>
  )
}

import { type ReactNode, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowClockwise, ArrowLeft, Eye, NotePencil, Receipt, MapPin, Handshake, MagnifyingGlass, CircleNotch } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { PendientesContribuyente } from './PendientesContribuyente'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearDiasMora, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { FechaHora } from '@/shared/ui/FechaHora'
import { api } from '@/shared/api/http'
import { EstadoGestion } from '@/features/gestiones/components/TablaGestiones'
import type { Gestion, RespuestaGestiones } from '@/features/gestiones/types/gestiones'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import { DatosPendientes, DireccionPadron } from '@/features/cartera/components/DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
import { DetalleGestionPanel } from '@/features/gestiones/components/DetalleGestionPanel'
import { formatearImporteInformado as formatearImporte, sumarImportes } from '@/shared/lib/decimal'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import { obtenerContribuyente, obtenerPadronDetalle } from './api/contribuyentes'
import type { ContribuyenteDetalle, PadronDetalle } from './types/contribuyente'

const pestanas = [
  ['padrones', 'Padrones', MapPin], ['facturas', 'Facturas pendientes', Receipt],
  ['convenios', 'Convenios pendientes', Handshake],
] as const

export function ContribuyentePage() {
  const { id } = useParams<{ id: string }>()
  return <Perfil key={id} id={id} />
}

function Perfil({ id }: { id?: string }) {
  const [tab, setTab] = useState('padrones')
  const [facturasVisitadas, setFacturasVisitadas] = useState(false)
  const [contribuyente, setContribuyente] = useState<ContribuyenteDetalle | null>(null)
  const [padrones, setPadrones] = useState<PadronDetalle[]>([])
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    const controlador = new AbortController()
    const { signal } = controlador

    async function cargar() {
      setCargando(true)
      setError(null)
      setContribuyente(null)
      setPadrones([])

      const contribuyenteId = Number(id)
      if (!Number.isSafeInteger(contribuyenteId) || contribuyenteId <= 0) {
        setError('El identificador del contribuyente no es válido.')
        setCargando(false)
        return
      }

      try {
        const datos = await obtenerContribuyente(contribuyenteId, signal)
        const detalles = await Promise.all(
          (datos.padrones ?? []).map((padron) => obtenerPadronDetalle(padron.id, signal)),
        )
        if (signal.aborted) return
        setContribuyente(datos)
        setPadrones(detalles)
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
    }
  }, [padrones])

  return (
    <div className="space-y-6">
      <Link
        to="/cartera"
        className="inline-flex items-center gap-1.5 rounded-sm text-sm text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring"
      >
        <ArrowLeft className="size-4" aria-hidden />
        Volver a la cartera
      </Link>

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
            <div>
              <p className="text-sm text-muted-foreground">Deuda vencida</p>
              <p className="mt-1 font-heading text-3xl font-semibold tracking-tight tabular-nums">{formatearImporte(resumen.vencida)}</p>
            </div>
            <div className="min-w-0 border-t pt-3 sm:border-t-0 sm:border-l sm:pt-0 sm:pl-4">
              <ContactosPanel ambito="contribuyentes" entidadId={contribuyente.id} compacto />
            </div>
          </section>
          </header>
          <Tabs value={tab} onValueChange={valor => { setTab(valor); if (valor === 'facturas') setFacturasVisitadas(true) }} className="ficha-cuenta" activationMode="manual">
            <TabsList aria-label="Perfil del contribuyente" className="flex w-full justify-start rounded-none border-0 border-b bg-transparent p-0">
              {pestanas.map(([valor, texto, Icono]) => <TabsTrigger key={valor} value={valor} className="flex items-center gap-2 rounded-none border-b-2 border-transparent data-[state=active]:border-primary data-[state=active]:bg-transparent data-[state=active]:text-primary data-[state=active]:shadow-none focus-visible:-outline-offset-2"><Icono className="size-4" aria-hidden />{texto}</TabsTrigger>)}
            </TabsList>
          <TabsContent value="padrones" forceMount hidden={tab !== 'padrones'}>
            <PadronesPerfil persona={contribuyente} padrones={padrones} />
          </TabsContent>
          {(['facturas', 'convenios'] as const).map(tipo => <TabsContent key={tipo} value={tipo}
            forceMount={tipo === 'facturas' && facturasVisitadas ? true : undefined} hidden={tab !== tipo}>
            {contribuyente.documento?.trim()
              ? <PendientesContribuyente id={contribuyente.id} tipo={tipo} />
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

function PadronesPerfil({ persona, padrones }: { persona: ContribuyenteDetalle; padrones: PadronDetalle[] }) {
  const [consulta, setConsulta] = useState<ConsultaCobros>()
  const [procesando, setProcesando] = useState(false)
  const [error, setError] = useState('')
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
  const desde = padrones.flatMap(p => p.deudas.map(d => d.fecha_primera_vencida)).filter((v): v is string => !!v).sort()[0]
  const hoy = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Montevideo' }).format(new Date())
  const motivo = !persona.documento?.trim() ? 'El contribuyente no tiene documento asociado.' : !desde || desde > hoy ? 'No hay un primer vencimiento válido para consultar cobros.' : ''
  async function consultar() {
    if (procesando || motivo) return
    setProcesando(true); setError('')
    try { setConsulta(await api.get<ConsultaCobros>(`/contribuyentes/${persona.id}/consulta-cobros`)) }
    catch (e) { setError(e instanceof Error ? e.message : 'No se pudieron consultar los cobros.') }
    finally { setProcesando(false) }
  }
  const deudas = new Set(padrones.flatMap(p => p.deudas.map(d => d.id)))
  const generales = gestiones?.filter(g => !deudas.has(g.deuda?.id))
  const cantidad = consulta ? Object.values(consulta.padrones).flat().length : 0
  const accionCobros = <div className="space-y-2 px-4 py-4 sm:px-6">
    {motivo ? <p className="text-sm text-muted-foreground">{motivo}</p> : <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
      <Button variant="outline" disabled={procesando} onClick={consultar}>{procesando ? <CircleNotch className="motion-safe:animate-spin" aria-hidden /> : error ? <ArrowClockwise aria-hidden /> : <MagnifyingGlass aria-hidden />}{procesando ? 'Consultando…' : error ? 'Reintentar consulta de cobros' : padrones.length > 1 ? 'Consultar cobros de todos los padrones' : 'Consultar cobros'}</Button>
      <span className="text-sm text-muted-foreground">Último cobro por padrón · {formatearFecha(desde ?? null)} al {formatearFecha(hoy)}</span>
    </div>}
    {error && <p role="alert" className="border-l-2 border-destructive px-3 py-2 text-sm">No se pudo completar la consulta. {error}</p>}
    <div role="status" className="empty:hidden">{consulta && !procesando && !error && <p className="rounded-sm bg-muted px-3 py-2 text-sm font-medium">{cantidad === 0 ? 'No se encontraron cobros' : cantidad === 1 ? 'Se encontró 1 cobro' : `Se encontraron ${cantidad} cobros`} del {formatearFecha(consulta.desde)} al {formatearFecha(consulta.hasta)}.</p>}</div>
  </div>
  return <section className="space-y-4">
    {errorGestiones ? <p role="alert">No se pudieron cargar las gestiones. <button className="underline" onClick={() => setRevision(r => r + 1)}>Reintentar</button></p> : !gestiones && <p role="status">Cargando gestiones…</p>}
    {!padrones.length && <p>El contribuyente no tiene padrones asociados.</p>}
    {padrones.map(p => <FichaPadron key={p.id} padron={p} accionCobros={padrones.length === 1 ? accionCobros : null} cobros={consulta?.padrones[p.id]} gestiones={gestiones?.filter(g => p.deudas.some(d => d.id === g.deuda?.id))} seleccionar={setSeleccion} />)}
    {!!generales?.length && <GestionesPadron titulo="Gestiones generales del contribuyente" gestiones={generales} seleccionar={setSeleccion} />}
    {padrones.length > 1 && accionCobros}
    <DetalleGestionPanel gestionId={seleccion} onCerrar={() => setSeleccion(null)} onActualizada={() => setRevision(r => r + 1)} />
  </section>
}

function GestionesPadron({ titulo, gestiones, seleccionar }: { titulo: string; gestiones: Gestion[]; seleccionar: (id: number) => void }) {
  return <section className="space-y-3 px-4 py-5 sm:px-6"><h4 className="font-heading text-lg font-semibold">{titulo}</h4>
    {!gestiones.length && <p className="text-sm text-muted-foreground">Sin gestiones realizadas.</p>}
    <ul className="divide-y divide-border">{gestiones.map(g => <li key={g.id} className="grid grid-cols-2 items-start gap-x-4 gap-y-3 py-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,.8fr)_auto] lg:items-center">
      <div className="col-span-2 flex min-w-0 items-center gap-3 lg:col-span-1">
        <NotePencil aria-hidden className="size-5 shrink-0 text-primary" />
        <div className="min-w-0"><p className="break-words font-heading text-base font-semibold">{g.tipo_accion?.nombre ?? g.canal?.nombre ?? 'Gestión'}</p>
          {g.canal?.nombre && g.tipo_accion?.nombre && g.canal.nombre !== g.tipo_accion.nombre && <p className="text-sm text-muted-foreground">Canal: {g.canal.nombre}</p>}
        </div>
      </div>
      <div className="space-y-1 text-sm"><p className="text-xs text-muted-foreground">Fecha y hora</p><FechaHora valor={g.fecha_hora} /></div>
      <div className="min-w-0 space-y-1 text-sm"><p className="text-xs text-muted-foreground">Responsable</p><p className="break-words font-medium">{g.usuario?.nombre ?? 'No informado'}</p></div>
      <div className="space-y-1"><p className="text-xs text-muted-foreground">Estado</p><EstadoGestion estado={g.estado} /></div>
      <Button size="sm" variant="outline" className="self-end justify-self-end lg:self-center" aria-label={`Ver detalle de la gestión del ${formatearFechaHora(g.fecha_hora)}`} onClick={() => seleccionar(g.id)}><Eye aria-hidden />Ver detalle</Button>
    </li>)}</ul></section>
}

function FichaPadron({ padron, gestiones, cobros, seleccionar, accionCobros }: { padron: PadronDetalle; gestiones?: Gestion[]; cobros?: CobroConsultado[]; seleccionar: (id: number) => void; accionCobros: ReactNode }) {
  const institucional = padron.deudas.some(d => d.institucional)
  return <article className="divide-y divide-border rounded-md border bg-card" aria-labelledby={`padron-${padron.id}`}>
    <header className="space-y-1 px-4 py-4 sm:px-6">
      <div className="flex flex-wrap items-baseline gap-3"><h4 id={`padron-${padron.id}`} className="font-heading text-xl font-semibold">Padrón {padron.numero_padron ?? `CM ${padron.cm}`}</h4>
        {padron.estado && <span className="text-sm text-muted-foreground">{etiquetaEstado(padron.estado)}</span>}</div>
      <p className="text-sm text-muted-foreground">{[padron.numero_padron && `CM ${padron.cm}`, padron.pad_tipo && `Tipo de padrón: ${institucional ? padron.pad_tipo : etiquetaTipoPadron(padron.pad_tipo)}`, padron.matricula && `Matrícula ${padron.matricula}`].filter(Boolean).join(' · ')}</p>
    </header>
    {padron.deudas.length === 0 && <p className="p-4 text-sm text-muted-foreground">Sin deudas registradas en este padrón.</p>}
    {padron.deudas.map((d, i) => <section key={d.id} className="space-y-4 px-4 py-5 sm:px-6">
      <h5 className="font-semibold">Deuda registrada{padron.deudas.length > 1 && ` ${i + 1}`}</h5>
      <div className="grid gap-5 lg:grid-cols-2">
        <div className="space-y-4">
          <div className="flex flex-wrap items-end gap-x-8 gap-y-3">
            <Cifra etiqueta="Deuda vencida" valor={formatearImporte(d.importe_vencido)} />
            {d.fecha_primera_vencida && <Cifra etiqueta="Primer vencimiento" valor={formatearFecha(d.fecha_primera_vencida)} />}
            {d.dias_mora != null && <Cifra etiqueta="Días de mora" valor={formatearDiasMora(d.dias_mora)} />}
          </div>
          <dl className="flex flex-wrap gap-x-6 gap-y-3 text-sm">
            <Dato etiqueta="Tributos" valor={d.tributo ?? d.tributos_informados} />
            <Dato etiqueta="Clasificación del deudor" valor={d.clasificaciones_deudor.map(c => c.nombre).join(' · ') || 'Sin clasificación'} />
            <Dato etiqueta="Segmento" valor={(d.clasificaciones_deudor.length ? d.clasificaciones_deudor.map(c => (d.clasificaciones_deudor.length > 1 ? `${c.nombre}: ` : '') + (c.segmento?.nombre ?? 'Sin segmento')) : d.segmentos_mora.map(s => s.nombre)).join(' · ') || 'Sin segmento'} />
            {d.importe_total != null && <Dato etiqueta="Deuda total" valor={formatearImporte(d.importe_total)} />}
          </dl>
          <p className="text-xs text-muted-foreground">{[d.fuente, d.actualizado_institucional_en && `Consulta: ${formatearFechaHora(d.actualizado_institucional_en)}`].filter(Boolean).join(' · ')}</p>
        </div>
        <DatosPendientes datos={d} soloInformados />
      </div>
    </section>)}
    {gestiones && <GestionesPadron titulo="Gestiones realizadas" gestiones={gestiones} seleccionar={seleccionar} />}
    {accionCobros}
    {!!cobros?.length && <section className="space-y-2 px-4 py-4 text-sm sm:px-6">
      <h3 className="font-semibold">Cobros informados</h3>
      <ul>{cobros.map(c => <li key={`${c.numero_cobro}/${c.fecha_cobro}`}>{formatearFecha(c.fecha_cobro)} · Cobro n.º {c.numero_cobro} · {formatearSinMoneda(c.importe_informado)}{c.motivo_anulacion && ` · ${c.motivo_anulacion}`}</li>)}</ul>
    </section>}
    <div className="space-y-3 px-4 py-4 empty:hidden sm:px-6">
      {(padron.direccion || padron.numero_puerta) && <DireccionPadron datos={padron} />}
      <ContactosPanel ambito="padrones" entidadId={padron.id} soloLectura ocultarVacio />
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

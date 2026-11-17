import { Fragment, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft, NotePencil, Receipt } from '@phosphor-icons/react'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearDiasMora, formatearEntero, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { Ayuda } from '@/shared/ui/Ayuda'
import { FechaHora } from '@/shared/ui/FechaHora'
import { api } from '@/shared/api/http'
import { EstadoGestion } from '@/features/gestiones/components/TablaGestiones'
import type { RespuestaGestiones } from '@/features/gestiones/types/gestiones'
import { CobrosInformados } from '@/features/cartera/components/CobrosInformados'
import { DatosPendientes, DireccionPadron } from '@/features/cartera/components/DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
import { DetalleGestionPanel } from '@/features/gestiones/components/DetalleGestionPanel'
import { formatearImporteInformado as formatearImporte, sumarImportes } from '@/shared/lib/decimal'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import { obtenerContribuyente, obtenerPadronDetalle } from './api/contribuyentes'
import type { ContribuyenteDetalle, PadronDetalle } from './types/contribuyente'

const COLUMNAS = ['Tributo', 'Clasificación del deudor', 'Segmento', 'Primer vencimiento', 'Deuda total', 'Deuda vencida']

export function ContribuyentePage() {
  const { id } = useParams<{ id: string }>()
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
      deudas: deudas.length,
      total: deudas.some(deuda => deuda.importe_total === null) ? null : sumarImportes(deudas.map(deuda => deuda.importe_total)),
      vencida: sumarImportes(deudas.map(deuda => deuda.importe_vencido)),
      institucional: deudas.some(deuda => deuda.institucional),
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
          <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(20rem,26rem)]">
          <header>
            <h2 className="text-2xl font-semibold tracking-tight">{contribuyente.nombre ?? 'Nombre no informado'}</h2>
            <dl className="mt-3 flex flex-wrap gap-x-8 gap-y-3 text-sm">
              <Dato etiqueta="Código" valor={contribuyente.codigo} mono />
              <Dato etiqueta="Documento" valor={contribuyente.documento ?? SIN_DATO} mono />
              <Dato etiqueta="Tipo de persona" valor={etiquetaTipoPersona(contribuyente.tipo_persona)} />
              <Dato etiqueta="Estado" valor={etiquetaEstado(contribuyente.estado)} />
            </dl>
          </header>
          <aside aria-label="Contactos del contribuyente" className="rounded-md border border-border bg-card p-5">
            <ContactosPanel key={contribuyente.id} ambito="contribuyentes" entidadId={contribuyente.id} />
          </aside>
          </div>

          <section
            aria-label="Resumen de deuda"
            className="flex flex-wrap items-end gap-x-10 gap-y-4 rounded-sm border border-border bg-card px-5 py-4"
          >
            <div>
              <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                Deuda vencida
                {resumen.institucional && <Ayuda etiqueta="Sobre la deuda vencida"><p>Muestra parcial, sin moneda informada. Puede incluir deuda compartida por convenios.</p></Ayuda>}
              </p>
              <p className="mt-1 font-heading text-3xl font-semibold tracking-tight tabular-nums">{formatearImporte(resumen.vencida)}</p>
            </div>
            <Cifra etiqueta="Deuda total" valor={formatearImporte(resumen.total)} />
            <Cifra etiqueta="Padrones" valor={formatearEntero(padrones.length)} />
            <Cifra etiqueta="Deudas" valor={formatearEntero(resumen.deudas)} />
          </section>

          <section className="space-y-3">
            <h3 className="text-base font-semibold">Deudas por padrón</h3>

            {padrones.length === 0 ? (
              <p className="rounded-sm border border-border bg-card px-4 py-10 text-center text-sm text-muted-foreground">
                El contribuyente no tiene padrones asociados.
              </p>
            ) : (
              <div className="overflow-x-auto border-y border-border bg-card">
                <table className="w-full min-w-[44rem] border-collapse text-sm">
                  <thead className="tabla-encabezado">
                    <tr>
                      {COLUMNAS.map((columna, i) => (
                        <th
                          key={columna}
                          scope="col"
                          className={cn('px-4 py-2.5', i >= 4 ? 'text-right' : 'text-left')}
                        >
                          {columna}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {padrones.map((padron) => (
                      <Fragment key={padron.id}>
                        <tr className="border-b border-border bg-secondary/60">
                          <th scope="rowgroup" colSpan={COLUMNAS.length} className="px-4 py-2 text-left font-normal">
                            <span className="font-mono text-xs font-medium">CM {padron.cm} · Padrón {padron.numero_padron ?? SIN_DATO} · Matrícula {padron.matricula ?? SIN_DATO}</span>
                            <span className="ml-3 text-xs text-muted-foreground">
                              {padron.deudas.some(deuda => deuda.institucional) ? padron.pad_tipo ?? SIN_DATO : etiquetaTipoPadron(padron.pad_tipo)}, {etiquetaEstado(padron.estado).toLowerCase()}
                            </span>
                          </th>
                        </tr>

                        {(padron.deudas ?? []).length === 0 && (
                          <tr className="border-b border-border last:border-b-0">
                            <td colSpan={COLUMNAS.length} className="px-4 py-3 text-muted-foreground">
                              Sin deudas registradas en este padrón.
                            </td>
                          </tr>
                        )}

                        {(padron.deudas ?? []).map((deuda) => (
                          <tr key={deuda.id} className="border-b border-border last:border-b-0">
                            <td className="px-4 py-2.5">
                              <span className="block">{deuda.tributo ?? (deuda.tributos_informados ? `Códigos: ${deuda.tributos_informados}` : SIN_DATO)}</span>
                              <span className="block text-xs text-muted-foreground">{deuda.fuente ?? SIN_DATO}</span>
                            </td>
                            <td className="px-4 py-2.5">
                              {deuda.clasificaciones_deudor.length > 0
                                ? <ul className="space-y-1">{deuda.clasificaciones_deudor.map(clase => <li key={clase.codigo} className="font-medium">{clase.nombre}</li>)}</ul>
                                : <span className="text-muted-foreground">Sin clasificación</span>}
                            </td>
                            <td className="px-4 py-2.5">
                              <span className="block">{deuda.clasificaciones_deudor.length > 0
                                ? deuda.clasificaciones_deudor.map(clase => `${clase.nombre}: ${clase.segmento?.nombre ?? 'Sin segmento'}`).join(' · ')
                                : deuda.segmentos_mora.map(segmento => segmento.nombre).join(' · ') || SIN_DATO}</span>
                              <span className="block text-xs text-muted-foreground tabular-nums">
                                {deuda.dias_mora === null ? SIN_DATO : formatearDiasMora(deuda.dias_mora)}
                              </span>
                            </td>
                            <td className="px-4 py-2.5 tabular-nums text-muted-foreground">
                              {formatearFecha(deuda.fecha_primera_vencida)}
                            </td>
                            <td className="px-4 py-2.5 text-right tabular-nums text-muted-foreground">
                              {formatearImporte(deuda.importe_total)}
                            </td>
                            <td className="px-4 py-2.5 text-right font-medium tabular-nums">
                              {formatearImporte(deuda.importe_vencido)}
                              {deuda.institucional && <span className="mt-1 block text-xs font-normal text-muted-foreground">Pendientes consultados: {formatearFechaHora(deuda.actualizado_institucional_en)}</span>}
                            </td>
                          </tr>
                        ))}
                        <tr className="border-b border-border last:border-b-0">
                          <td colSpan={COLUMNAS.length} className="px-4 py-3">
                            <details className="mb-4">
                              <summary className="cursor-pointer font-medium">Ver datos de pendientes y contactos del padrón</summary>
                              <div className="mt-4 max-w-3xl space-y-6">
                                <DireccionPadron datos={padron} />
                                <ContactosPanel ambito="padrones" entidadId={padron.id} soloLectura />
                                {padron.deudas.map(deuda => <DatosPendientes key={deuda.id} datos={deuda} />)}
                              </div>
                            </details>
                            <CobrosPadronDesplegable padronId={padron.id} />
                          </td>
                        </tr>
                      </Fragment>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          <LineaTiempo key={contribuyente.id} contribuyenteId={contribuyente.id} padronIds={padrones.map(p => p.id)} />
        </>
      )}
    </div>
  )
}

type Evento =
  | { tipo: 'gestion'; clave: string; orden: string; id: number; fecha: string; titulo: string; responsable: string; estado: string }
  | { tipo: 'cobro'; clave: string; orden: string; fecha: string | null; dia: string; titulo: string; importe: string | null }

type RespuestaCobros = { data: { id: number; fecha_cobro: string; hora_cobro: string | null; importe_informado: string | null }[]; fuente: { nombre: string } | null }

/** Clave ordenable en hora local; las gestiones vienen en UTC y los cobros en fecha y hora local. */
const claveLocal = (fecha: Date) => new Date(fecha.getTime() - fecha.getTimezoneOffset() * 60000).toISOString().slice(0, 19)

// ponytail: primera página de gestiones (100) y de cobros por padrón (10); paginar si una ficha llega a tener más.
function LineaTiempo({ contribuyenteId, padronIds }: { contribuyenteId: number; padronIds: number[] }) {
  const [gestionSeleccionada, setGestionSeleccionada] = useState<number | null>(null)
  const [revision, setRevision] = useState(0)
  const [eventos, setEventos] = useState<Evento[] | null>(null)
  const [error, setError] = useState(false)
  const padrones = padronIds.join(',')

  useEffect(() => {
    const controlador = new AbortController()
    setError(false)
    const { signal } = controlador
    const cargar = async () => {
      const [gestiones, ...cobros] = await Promise.all([
        api.get<RespuestaGestiones>(`/gestiones?contribuyente_id=${contribuyenteId}&per_page=100`, { signal }),
        ...(padrones ? padrones.split(',') : []).map(id => api.get<RespuestaCobros>(`/padrones/${id}/cobros`, { signal })),
      ])
      const lista: Evento[] = [
        ...gestiones.data.map((g): Evento => ({
          tipo: 'gestion', clave: `g${g.id}`, orden: claveLocal(new Date(g.fecha_hora)), id: g.id, fecha: g.fecha_hora,
          titulo: [g.tipo_accion?.nombre ?? 'Gestión', g.canal?.nombre].filter(Boolean).join(' · '),
          responsable: g.usuario?.nombre ?? SIN_DATO, estado: g.estado,
        })),
        ...cobros.flatMap(r => r.data.map((c): Evento => ({
          tipo: 'cobro', clave: `c${c.id}`, orden: `${c.fecha_cobro}T${c.hora_cobro ?? '00:00:00'}`,
          fecha: c.hora_cobro ? `${c.fecha_cobro}T${c.hora_cobro}` : null, dia: c.fecha_cobro,
          titulo: `Cobro informado${r.fuente ? ` · ${r.fuente.nombre}` : ''}`, importe: c.importe_informado,
        }))),
      ]
      // Un mismo cobro puede venir en varios padrones.
      const unicos = [...new Map(lista.map(e => [e.clave, e])).values()]
      unicos.sort((a, b) => b.orden.localeCompare(a.orden))
      if (!signal.aborted) setEventos(unicos)
    }
    cargar().catch(() => { if (!signal.aborted) setError(true) })
    return () => controlador.abort()
  }, [contribuyenteId, padrones, revision])

  return (
    <div className="space-y-6">
      {(['gestion', 'cobro'] as const).map(tipo => <section key={tipo} className="space-y-3" aria-label={tipo === 'gestion' ? 'Gestiones realizadas' : 'Cobros informados'}>
      <h3 className="text-base font-semibold">{tipo === 'gestion' ? 'Gestiones realizadas' : 'Cobros informados'}</h3>
      {error && <p role="alert" className="text-sm text-destructive">No se pudieron cargar las gestiones y los cobros.</p>}
      {!error && !eventos && <Skeleton role="status" aria-label={tipo === 'gestion' ? 'Cargando gestiones' : 'Cargando cobros'} className="h-24 w-full" />}
      {eventos && !eventos.some(evento => evento.tipo === tipo) && <p className="text-sm text-muted-foreground">{tipo === 'gestion' ? 'Sin gestiones realizadas.' : 'Sin cobros informados.'}</p>}
      {eventos && eventos.some(evento => evento.tipo === tipo) && (
        <ol className="divide-y divide-border border-y border-border bg-card text-sm">
          {eventos.filter(evento => evento.tipo === tipo).map(evento => {
            const contenido = <>
              <div className="w-24 shrink-0">{evento.tipo === 'cobro' && !evento.fecha ? <span className="tabular-nums">{formatearFecha(evento.dia)}</span> : <FechaHora valor={evento.fecha} />}</div>
              {evento.tipo === 'gestion'
                ? <NotePencil className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-label="Gestión" />
                : <Receipt className="mt-0.5 size-4 shrink-0 text-muted-foreground" aria-label="Cobro" />}
              <div className="min-w-0 flex-1">
                <p className="font-medium">{evento.titulo}</p>
                {evento.tipo === 'gestion' && <p className="text-xs text-muted-foreground">{evento.responsable}</p>}
              </div>
              {evento.tipo === 'gestion'
                ? <EstadoGestion estado={evento.estado} />
                : <span className="font-mono tabular-nums">{formatearImporte(evento.importe)}</span>}
            </>
            return (
              <li key={evento.clave}>
                {evento.tipo === 'gestion'
                  ? <button type="button" onClick={() => setGestionSeleccionada(evento.id)} aria-label={`Ver detalle: ${evento.titulo}`} className="flex w-full items-start gap-4 px-4 py-2.5 text-left hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-ring">{contenido}</button>
                  : <div className="flex items-start gap-4 px-4 py-2.5">{contenido}</div>}
              </li>
            )
          })}
        </ol>
      )}
      </section>)}
      <DetalleGestionPanel gestionId={gestionSeleccionada} onCerrar={() => setGestionSeleccionada(null)} onActualizada={() => setRevision(valor => valor + 1)} />
    </div>
  )
}

function CobrosPadronDesplegable({ padronId }: { padronId: number }) {
  const [abierto, setAbierto] = useState(false)
  return <details onToggle={e => setAbierto(e.currentTarget.open)}>
    <summary className="cursor-pointer font-medium">Ver cobros informados de este padrón</summary>
    {abierto && <div className="mt-4 max-w-3xl"><CobrosInformados key={padronId} padronId={padronId} /></div>}
  </details>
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

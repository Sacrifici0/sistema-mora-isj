import { Fragment, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from '@phosphor-icons/react'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/shared/lib/utils'
import { SIN_DATO, formatearDiasMora, formatearEntero, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { Ayuda } from '@/shared/ui/Ayuda'
import { CobrosInformados } from '@/features/cartera/components/CobrosInformados'
import { DatosPendientes, DireccionPadron } from '@/features/cartera/components/DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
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
          <header>
            <h2 className="text-2xl font-semibold tracking-tight">{contribuyente.nombre ?? 'Nombre no informado'}</h2>
            <dl className="mt-3 flex flex-wrap gap-x-8 gap-y-3 text-sm">
              <Dato etiqueta="Código" valor={contribuyente.codigo} mono />
              <Dato etiqueta="Documento" valor={contribuyente.documento ?? SIN_DATO} mono />
              <Dato etiqueta="Tipo de persona" valor={etiquetaTipoPersona(contribuyente.tipo_persona)} />
              <Dato etiqueta="Estado" valor={etiquetaEstado(contribuyente.estado)} />
            </dl>
          </header>
          <ContactosPanel key={contribuyente.id} ambito="contribuyentes" entidadId={contribuyente.id} />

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
                                <ContactosPanel ambito="padrones" entidadId={padron.id} />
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
        </>
      )}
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

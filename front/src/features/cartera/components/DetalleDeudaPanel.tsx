import { useEffect, useRef, useState, type ReactNode } from 'react'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import { obtenerDetalleDeuda } from '../api/cartera'
import type { DetalleDeuda } from '../types/cartera'
import { CobrosInformados } from './CobrosInformados'

type Props = {
  deudaId: number | null
  onCerrar: () => void
}

export function DetalleDeudaPanel({ deudaId, onCerrar }: Props) {
  const [resultado, setResultado] = useState<{ id: number; detalle?: DetalleDeuda; error?: string } | null>(null)
  const cargando = deudaId !== null && resultado?.id !== deudaId
  const botonCerrarRef = useRef<HTMLButtonElement>(null)
  const focoOriginalRef = useRef<HTMLElement | null>(null)
  // El padre pasa una función nueva en cada render: con la ref, el foco solo se mueve al abrir o cambiar de deuda.
  const cerrarRef = useRef(onCerrar)

  useEffect(() => {
    cerrarRef.current = onCerrar
  })

  useEffect(() => {
    if (deudaId === null) return

    let vigente = true

    obtenerDetalleDeuda(deudaId).then(
      (datos) => {
        if (vigente) setResultado({ id: deudaId, detalle: datos })
      },
      (e) => {
        if (vigente)
          setResultado({
            id: deudaId,
            error: e instanceof Error ? e.message : 'No se pudo cargar el detalle de la deuda.'
          })
      }
    )

    return () => {
      vigente = false
    }
  }, [deudaId])

  useEffect(() => {
    if (deudaId === null) return

    focoOriginalRef.current = document.activeElement as HTMLElement | null
    botonCerrarRef.current?.focus()

    const manejadorTecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') cerrarRef.current()
    }

    document.addEventListener('keydown', manejadorTecla)

    return () => {
      document.removeEventListener('keydown', manejadorTecla)
      focoOriginalRef.current?.focus()
    }
  }, [deudaId])

  const detalle = resultado?.id === deudaId ? resultado.detalle : undefined
  const error = resultado?.id === deudaId ? resultado.error : undefined
  const persona = detalle?.padron.contribuyente
  const observacion = detalle?.observacion_institucional

  if (deudaId === null) return null

  return (
    <div className="fixed inset-0 z-50 flex justify-end">
      <div aria-hidden className="absolute inset-0 bg-[oklch(0.215_0.014_258/0.35)] dark:bg-[oklch(0.10_0.014_258/0.6)]" onClick={onCerrar} />
      <aside
        role="dialog"
        aria-modal="true"
        aria-labelledby="titulo-detalle-deuda"
        className="relative flex h-full w-full max-w-lg flex-col border-l border-border bg-card text-card-foreground shadow-xl"
      >
        <header className="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
          <div>
            <h2 id="titulo-detalle-deuda" className="text-base font-semibold">
              Detalle de deuda
            </h2>
            {detalle && (
              <p className="mt-0.5 text-sm text-muted-foreground">
                {persona?.nombre ?? 'Persona pendiente de identificación'} · CM <span className="font-mono">{detalle.padron.cm}</span> · {detalle.fuente?.nombre ?? SIN_DATO}
              </p>
            )}
          </div>
          <Button ref={botonCerrarRef} variant="ghost" size="icon" onClick={onCerrar} aria-label="Cerrar detalle">
            <X className="size-4" aria-hidden />
          </Button>
        </header>
        <div className="flex-1 overflow-y-auto px-6 py-5">
          {cargando ? (
            <div role="status" aria-label="Cargando detalle" className="space-y-6">
              {Array.from({ length: 3 }).map((_, i) => (
                <div key={i} className="space-y-2.5">
                  <Skeleton className="h-4 w-32" />
                  {Array.from({ length: 4 }).map((_, j) => (
                    <Skeleton key={j} className="h-3.5 w-full" />
                  ))}
                </div>
              ))}
            </div>
          ) : error ? (
            <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
              {error}
            </p>
          ) : detalle ? (
            <div className="space-y-7">
              <Seccion titulo="Deuda">
                <Datos>
                  <Dato etiqueta="Estado local" valor={etiquetaEstado(detalle.estado)} />
                  <Dato etiqueta="Clasificación del deudor" valor={detalle.clasificaciones_deudor.map(clase => clase.nombre).join(' · ') || 'Sin clasificación'} />
                  <Dato etiqueta="Tributo" valor={detalle.tributo?.nombre} />
                  <Dato etiqueta="Códigos informados" valor={detalle.tributos_informados} />
                  <Dato etiqueta="Años informados" valor={detalle.anios_informados} />
                  <Dato etiqueta="Fuente" valor={detalle.fuente?.nombre} />
                  <Dato etiqueta="Segmentos actuales" valor={detalle.segmentos_mora.map(segmento => segmento.nombre).join(' · ') || 'Sin segmento'} />
                  <Dato etiqueta="Días de mora" valor={detalle.dias_mora === null ? 'Sin calcular' : `${detalle.dias_mora} días`} />
                  <Dato etiqueta="Primer vencimiento" valor={formatearFecha(detalle.fecha_primera_vencida)} />
                  <Dato etiqueta="Último vencimiento" valor={formatearFecha(detalle.fecha_ultimo_vencimiento)} />
                  <Dato etiqueta="Importe total" valor={formatearImporte(detalle.importe_total)} numerico />
                  <Dato etiqueta="Importe vencido" valor={formatearImporte(detalle.importe_vencido)} numerico />
                  <Dato etiqueta="Convenio informado" valor={detalle.convenio_informado === 'SI' ? 'Sí' : detalle.convenio_informado === 'NO' ? 'No' : SIN_DATO} />
                  <Dato etiqueta="Última consulta de pendientes" valor={formatearFechaHora(detalle.actualizado_institucional_en)} />
                </Datos>
                {detalle.actualizado_institucional_en && <p className="mt-3 text-xs text-muted-foreground">Deuda agregada de una muestra parcial. La fuente no informa moneda, facturas ni condiciones del convenio en este registro.</p>}
              </Seccion>

              <Seccion titulo="Clasificación y mora actual">
                <p className="text-xs text-muted-foreground">El importe es conjunto; no hay desglose del saldo por clasificación. La mora se calcula al consultar desde el primer vencimiento informado.</p>
                {detalle.clasificacion_explicacion.motivo && <p className="mt-2 text-sm">{detalle.clasificacion_explicacion.motivo}</p>}
                {detalle.mora_explicacion.motivo && <p className="mt-2 text-sm">{detalle.mora_explicacion.motivo}</p>}
                {detalle.mora_explicacion.usa_general_sin_clase && <p className="mt-2 text-xs text-muted-foreground">Se utiliza la configuración general de mora cuando está disponible.</p>}
                <ul className="mt-3 space-y-3">
                  {detalle.clasificaciones_deudor.map(clase => (
                    <li key={clase.codigo} className="text-sm">
                      <p className="font-medium">{clase.nombre} · {clase.segmento?.nombre ?? 'Sin segmento'}</p>
                      <p>PADTIPO {clase.pad_tipo} · Códigos coincidentes: {clase.codigos_coincidentes.join(', ')}.</p>
                      {clase.modo_codigos === 'excluye' && <p className="text-xs text-muted-foreground">Estos códigos no están en la lista de exclusiones de la regla.</p>}
                      {clase.segmento && <p className="text-xs text-muted-foreground">{clase.segmento.dia_hasta === null ? `Desde ${clase.segmento.dia_desde} días` : `${clase.segmento.dia_desde}–${clase.segmento.dia_hasta} días`} · Configuración {clase.origen_configuracion === 'general' ? 'general' : 'específica'}.</p>}
                      {clase.motivo_sin_segmento && <p>{clase.motivo_sin_segmento}</p>}
                    </li>
                  ))}
                </ul>
              </Seccion>

              <CobrosInformados key={detalle.padron.id} padronId={detalle.padron.id} />

              <Seccion titulo={`Historial de mora (${detalle.historial_mora.length})`}>
                <Lista
                  items={detalle.historial_mora}
                  vacio="Sin cambios de rango registrados."
                  render={(item) => (
                    <>
                      <div>
                        <div className="font-medium">
                          {item.rango_mora?.nombre ?? SIN_DATO}
                        </div>

                        <div className="text-xs text-muted-foreground">
                          Desde {formatearFecha(item.fecha_desde)}
                          {' · '}
                          {item.fecha_hasta
                            ? `Hasta ${formatearFecha(item.fecha_hasta)}`
                            : 'Registro sin fecha de cierre'}
                        </div>

                        {item.motivo && (
                          <div className="mt-1 text-xs text-muted-foreground">
                            {item.motivo}
                          </div>
                        )}
                      </div>

                      <div className="shrink-0 text-right text-sm tabular-nums">
                        {item.dias_mora} días
                      </div>
                    </>
                  )}
                />
              </Seccion>

              <Seccion titulo="Contribuyente">
                <Datos>
                  <Dato etiqueta="Vinculación" valor={persona ? 'Persona vinculada' : 'Pendiente de vinculación'} />
                  <Dato etiqueta="Nombre" valor={persona?.nombre} />
                  <Dato etiqueta="Código" valor={persona?.codigo_contribuyente} mono />
                  <Dato etiqueta="Documento" valor={persona?.documento} mono />
                  <Dato etiqueta="Tipo de persona" valor={etiquetaTipoPersona(persona?.tipo_persona)} />
                  <Dato etiqueta="Estado" valor={etiquetaEstado(persona?.estado)} />
                </Datos>
              </Seccion>

              <Seccion titulo="Padrón">
                <Datos>
                  <Dato etiqueta="CM" valor={detalle.padron.cm} mono />
                  <Dato etiqueta="Número de padrón" valor={detalle.padron.numero_padron} mono />
                  <Dato etiqueta="Matrícula" valor={detalle.padron.matricula} mono />
                  <Dato etiqueta="Bloque" valor={detalle.padron.bloque} />
                  <Dato etiqueta="Unidad" valor={detalle.padron.unidad} />
                  <Dato etiqueta="Localidad" valor={detalle.padron.localidad} />
                  <Dato etiqueta="Tipo" valor={detalle.actualizado_institucional_en ? detalle.padron.pad_tipo : etiquetaTipoPadron(detalle.padron.pad_tipo)} />
                  <Dato etiqueta="Estado" valor={etiquetaEstado(detalle.padron.estado)} />
                </Datos>
              </Seccion>

              {observacion && <Seccion titulo="Última información institucional">
                <p className="mb-3 text-xs text-muted-foreground">{detalle.fuente?.nombre} · {formatearFechaHora(observacion.fecha)} · {observacion.endpoint}</p>
                {observacion.documentos_ficticios && <p className="mb-3 text-sm">Modo de documentos ficticios: no se exige el dígito verificador para vincular una persona.</p>}
                <p className="mb-3 text-xs text-muted-foreground">Datos recibidos para este CM. Los contactos informados no están verificados ni sustituyen los contactos operativos. Una observación pendiente puede diferir de los datos guardados.</p>
                <Datos>
                  <Dato etiqueta="Resultado" valor={observacion.resultado === 'pendiente' ? 'Pendiente de guardar' : 'Datos guardados'} />
                  {([
                    ['Persona informada', 'PERSONA'], ['Documento informado', 'DOCUMENTO'],
                    ['Teléfono informado', 'TELEFONO'], ['Correo informado', 'EMAIL'],
                    ['Dirección informada', 'DIRECCION'], ['Número de puerta', 'NUMERO_PUERTA'],
                    ['Origen de los datos', 'ORIGEN_DATOS_PERSONALES'], ['CM del convenio', 'CM_CONVENIO_DATOS_PERSONALES'],
                  ] as const).map(([etiqueta, campo]) => <Dato key={campo} etiqueta={etiqueta} valor={Object.hasOwn(observacion.datos, campo) ? observacion.datos[campo] === null ? 'Nulo informado' : observacion.datos[campo] === '' ? 'Vacío informado' : String(observacion.datos[campo]) : 'No informado'} />)}
                </Datos>
                <h4 className="mb-2 mt-4 text-sm font-medium">Incidencias de la última consulta</h4>
                {observacion.incidencias.length ? <ul className="list-disc space-y-1 pl-5 text-sm">{observacion.incidencias.map((texto, i) => <li key={i}>{texto}</li>)}</ul> : <p className="text-sm text-muted-foreground">Sin incidencias.</p>}
              </Seccion>}

              <Seccion titulo={`Facturas (${detalle.facturas.length})`}>
                <Lista
                  items={detalle.facturas}
                  vacio={detalle.actualizado_institucional_en ? 'La fuente informa una deuda agregada sin desglose de facturas.' : 'Sin facturas registradas.'}
                  render={(item) => (
                    <>
                      <div>
                        <div className="font-mono">{item.numero_factura}</div>
                        <div className="text-xs text-muted-foreground">
                          Vence {formatearFecha(item.fecha_vencimiento)} · {etiquetaEstado(item.estado)}
                        </div>
                      </div>
                      <div className="text-right tabular-nums">{formatearImporte(item.saldo)}</div>
                    </>
                  )}
                />
              </Seccion>

              <Seccion titulo={`Contactos operativos (${persona?.contactos.length ?? 0})`}>
                <Lista
                  items={persona?.contactos ?? []}
                  vacio="Sin contactos registrados."
                  render={(item) => (
                    <>
                      <div>
                        <div>{item.valor}</div>
                        <div className="text-xs text-muted-foreground">
                          {etiquetaEstado(item.tipo)}{item.principal ? ' · Principal' : ''}
                        </div>
                      </div>
                      <div className="text-xs text-muted-foreground">{etiquetaEstado(item.estado)}</div>
                    </>
                  )}
                />
              </Seccion>

              <Seccion titulo={`Gestiones (${detalle.acciones.length})`}>
                <Lista
                  items={detalle.acciones}
                  vacio="Sin gestiones registradas."
                  render={(item) => (
                    <>
                      <div>
                        <div>{item.tipo_accion?.nombre ?? SIN_DATO}</div>
                        <div className="text-xs text-muted-foreground">{formatearFecha(item.fecha_hora ?? null)}</div>
                      </div>
                      <div className="text-xs text-muted-foreground">{etiquetaEstado(item.estado)}</div>
                    </>
                  )}
                />
              </Seccion>

              <Seccion titulo={`Convenios locales (${persona?.convenios.length ?? 0})`}>
                <Lista
                  items={persona?.convenios ?? []}
                  vacio="Sin convenios registrados."
                  render={(item) => (
                    <>
                      <div>Convenio {item.id}</div>
                      <div className="text-xs text-muted-foreground">{etiquetaEstado(item.estado)}</div>
                    </>
                  )}
                />
              </Seccion>
            </div>
          ) : null}
        </div>
      </aside>
    </div>
  )
}

function Seccion({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section>
      <h3 className="mb-3 text-sm font-semibold">{titulo}</h3>
      {children}
    </section>
  )
}

function Datos({ children }: { children: ReactNode }) {
  return <dl className="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">{children}</dl>
}

function Dato({ etiqueta, valor, mono, numerico }: { etiqueta: string; valor?: string | null; mono?: boolean; numerico?: boolean }) {
  return (
    <>
      <dt className="text-muted-foreground">{etiqueta}</dt>
      <dd className={cn('min-w-0 break-words', mono && 'font-mono text-xs leading-5', numerico && 'tabular-nums')}>{valor || SIN_DATO}</dd>
    </>
  )
}

function Lista<T extends { id: number }>({ items, vacio, render }: { items: T[]; vacio: string; render: (item: T) => ReactNode }) {
  if (items.length === 0) return <p className="text-sm text-muted-foreground">{vacio}</p>
  return (
    <ul className="divide-y divide-border border-y border-border">
      {items.map((item) => (
        <li key={item.id} className="flex items-start justify-between gap-4 py-2.5 text-sm">
          {render(item)}
        </li>
      ))}
    </ul>
  )
}

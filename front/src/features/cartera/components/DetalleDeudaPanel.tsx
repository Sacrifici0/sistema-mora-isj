import { useEffect, useRef, useState, type ReactNode } from 'react'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { SIN_DATO, formatearDiasMora, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { Ayuda } from '@/shared/ui/Ayuda'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import { obtenerDetalleDeuda } from '../api/cartera'
import type { DetalleDeuda } from '../types/cartera'
import { CobrosInformados } from './CobrosInformados'
import { HistorialPendientes } from './HistorialPendientes'
import { DatosPendientes, DireccionPadron } from './DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { RevisionPagoPanel } from './RevisionPagoPanel'

type Props = {
  deudaId: number | null
  onCerrar: () => void
  onActualizada?: () => void
}

export function DetalleDeudaPanel(props: Props) {
  return <PresenciaPanel>{props.deudaId !== null && <ContenidoDetalleDeuda {...props} />}</PresenciaPanel>
}

function ContenidoDetalleDeuda({ deudaId, onCerrar, onActualizada }: Props) {
  const [recarga, setRecarga] = useState(0)
  const [resultado, setResultado] = useState<{ id: number; detalle?: DetalleDeuda; error?: string } | null>(null)
  const cargando = deudaId !== null && resultado?.id !== deudaId
  const botonCerrarRef = useRef<HTMLButtonElement>(null)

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
  }, [deudaId, recarga])

  const detalle = resultado?.id === deudaId ? resultado.detalle : undefined
  const error = resultado?.id === deudaId ? resultado.error : undefined
  const persona = detalle?.padron.contribuyente
  const observacion = detalle?.observacion_institucional

  if (deudaId === null) return null

  return (
    <Sheet open onOpenChange={abierto => { if (!abierto) onCerrar() }}>
      <SheetContent className="max-w-lg" aria-describedby={undefined} onOpenAutoFocus={evento => { evento.preventDefault(); botonCerrarRef.current?.focus() }}>
        <header className="flex items-start justify-between gap-4 border-b border-border px-6 py-4">
          <div>
            <SheetTitle className="text-base font-semibold">
              Detalle de deuda
            </SheetTitle>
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
              <Seccion
                titulo="Deuda"
                ayuda={detalle.actualizado_institucional_en && <p>Deuda agregada informada por la API, sin moneda, detalle de facturas ni condiciones del convenio.</p>}
              >
                <Datos>
                  <Dato etiqueta="Estado local" valor={etiquetaEstado(detalle.estado)} />
                  <Dato etiqueta="Clasificación del deudor" valor={detalle.clasificaciones_deudor.map(clase => clase.nombre).join(' · ') || 'Sin clasificación'} />
                  <Dato etiqueta="Tributo" valor={detalle.tributo?.nombre} />
                  <Dato etiqueta="Códigos informados" valor={detalle.tributos_informados} />
                  <Dato etiqueta="Años informados" valor={detalle.anios_informados} />
                  <Dato etiqueta="Fuente" valor={detalle.fuente?.nombre} />
                  <Dato etiqueta="Segmentos actuales" valor={detalle.segmentos_mora.map(segmento => segmento.nombre).join(' · ') || 'Sin segmento'} />
                  <Dato etiqueta="Días de mora" valor={formatearDiasMora(detalle.dias_mora)} />
                  <Dato etiqueta="Primer vencimiento" valor={formatearFecha(detalle.fecha_primera_vencida)} />
                  <Dato etiqueta="Último vencimiento" valor={formatearFecha(detalle.fecha_ultimo_vencimiento)} />
                  <Dato etiqueta="Importe total" valor={formatearImporte(detalle.importe_total)} numerico />
                  <Dato etiqueta="Importe vencido" valor={formatearImporte(detalle.importe_vencido)} numerico />
                  <Dato etiqueta="Convenio informado" valor={detalle.convenio_informado === 'SI' ? 'Sí' : detalle.convenio_informado === 'NO' ? 'No' : SIN_DATO} />
                  <Dato etiqueta="Última consulta de pendientes" valor={formatearFechaHora(detalle.actualizado_institucional_en)} />
                </Datos>
              </Seccion>
              <DatosPendientes datos={detalle} />
              <RevisionPagoPanel key={`${detalle.id}-${recarga}`} detalle={detalle} onActualizar={() => { setRecarga(v => v + 1); onActualizada?.() }} />
              <Seccion titulo="Presencia en pendientes">
                {detalle.revision_pendientes_abierta && <p className="mb-3 border-l-2 border-amber-600 pl-3 text-sm">{detalle.ausencia_detectada_en ? 'Requiere revisión: no informado en la última sincronización válida.' : 'Requiere revisión: reaparición tras una resolución anterior.'}</p>}
                <Datos>
                  <Dato etiqueta="Última presencia en carga completa" valor={formatearFechaHora(detalle.ultima_presencia_en)} />
                  <Dato etiqueta="Ausencia detectada" valor={formatearFechaHora(detalle.ausencia_detectada_en)} />
                </Datos>
                <p className="mt-2 text-xs text-muted-foreground">Una ausencia no confirma un pago. Se conserva el último saldo institucional y el estado local.</p>
                {detalle.revisiones_pendientes.length > 0 && <details className="mt-3">
                  <summary className="cursor-pointer text-sm">Historial de revisiones ({detalle.total_revisiones_pendientes})</summary>
                  {detalle.total_revisiones_pendientes > 20 && <p className="text-xs text-muted-foreground">Se muestran las 20 revisiones más recientes.</p>}
                  <ul className="divide-y divide-border">{detalle.revisiones_pendientes.map(revision => <li key={revision.id} className="space-y-1 py-3 text-xs">
                    <p className="font-medium">Caso n.º {revision.id} · {revision.estado === 'abierta' ? 'Requiere revisión' : revision.estado === 'finalizada_reaparicion' ? 'Finalizada por reaparición' : 'Resuelta'}</p>
                    <p>{revision.motivo === 'ausencia' ? 'Ausencia detectada' : 'Reaparición tras resolución'}: {formatearFechaHora(revision.detectada_en)} · Importación n.º {revision.importacion_apertura_id}</p>
                    <p>Última presencia previa: {formatearFechaHora(revision.ultima_presencia_en)} · Importe informado: {formatearImporte(revision.importe_institucional)}</p>
                    {revision.reaparecida_en && <p>Reaparición: {formatearFechaHora(revision.reaparecida_en)} · Importación n.º {revision.importacion_reaparicion_id}</p>}
                    {revision.anterior_id !== null && <p>Vinculada al caso anterior n.º {revision.anterior_id}.</p>}
                  </li>)}</ul>
                </details>}
              </Seccion>
              <HistorialPendientes key={`historial-${detalle.padron.id}`} padronId={detalle.padron.id} />

              <Seccion
                titulo="Clasificación y mora actual"
                ayuda={<p>El importe es conjunto: no se desglosa por clasificación. La mora se cuenta desde el primer vencimiento informado.</p>}
              >
                {detalle.clasificacion_explicacion.motivo && <p className="text-sm">{detalle.clasificacion_explicacion.motivo}</p>}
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

              <CobrosInformados key={`cobros-${detalle.padron.id}`} padronId={detalle.padron.id} />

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

              {observacion && <Seccion titulo="Última información institucional" ayuda={<p>Los contactos informados no están verificados ni reemplazan a los operativos. Una observación pendiente puede diferir de lo guardado.</p>}>
                <p className="mb-3 text-xs text-muted-foreground">{detalle.fuente?.nombre} · {formatearFechaHora(observacion.fecha)} · {observacion.endpoint}</p>
                {observacion.documentos_ficticios && <p className="mb-3 text-sm">Modo de documentos ficticios: no se exige el dígito verificador para vincular una persona.</p>}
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

              <DireccionPadron datos={detalle.padron} />
              <ContactosPanel key={`padron-${detalle.padron.id}`} ambito="padrones" entidadId={detalle.padron.id} />
              {persona && <ContactosPanel key={`persona-${persona.id}`} ambito="contribuyentes" entidadId={persona.id} />}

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
      </SheetContent>
    </Sheet>
  )
}

function Seccion({ titulo, ayuda, children }: { titulo: string; ayuda?: ReactNode; children: ReactNode }) {
  return (
    <section>
      <h3 className="mb-3 flex items-center gap-1.5 text-sm font-semibold">
        {titulo}
        {ayuda && <Ayuda etiqueta={`Sobre ${titulo.toLowerCase()}`}>{ayuda}</Ayuda>}
      </h3>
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

import type { ReactNode } from 'react'
import { SIN_DATO, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { Ayuda } from '@/shared/ui/Ayuda'
import { formatearSinMoneda as formatearImporte } from '@/shared/lib/decimal'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import type { DetalleDeuda } from '../types/cartera'
import { CobrosInformados } from './CobrosInformados'
import { HistorialPendientes } from './HistorialPendientes'
import { DatosPendientes, DireccionPadron } from './DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
import { RevisionPagoPanel } from './RevisionPagoPanel'

type Props = { detalle: DetalleDeuda }

export function ResumenDeuda({ detalle }: Props) {
  return <>
              <Seccion titulo="Composición de la deuda" ayuda={detalle.actualizado_institucional_en && <p>La fuente informa una deuda agregada, sin moneda ni desglose por factura.</p>}>
                <Datos>
                  {detalle.anios_informados && <Dato etiqueta="Años informados" valor={detalle.anios_informados} />}
                  {detalle.fecha_ultimo_vencimiento && <Dato etiqueta="Último vencimiento" valor={formatearFecha(detalle.fecha_ultimo_vencimiento)} />}
                  {detalle.importe_total !== null && <Dato etiqueta="Importe total" valor={formatearImporte(detalle.importe_total)} numerico />}
                  <Dato etiqueta="Convenio informado" valor={detalle.convenio_informado === 'SI' ? 'Sí' : detalle.convenio_informado === 'NO' ? 'No' : 'No informado'} />
                </Datos>
                {detalle.actualizado_institucional_en && <div className="mt-5 border-t border-border pt-4"><DatosPendientes datos={detalle} /></div>}
              </Seccion>
              <Clasificacion detalle={detalle} />
              {detalle.facturas.length > 0 && <Facturas detalle={detalle} />}
  </>
}

export function SeguimientoDeuda({ detalle, onActualizar }: Props & { onActualizar: () => void }) {
  return <>
              <RevisionPagoPanel detalle={detalle} onActualizar={onActualizar} />
              <CobrosInformados padronId={detalle.padron.id} />
              {(detalle.actualizado_institucional_en || detalle.total_revisiones_pendientes > 0) &&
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
              </Seccion>}
              {detalle.actualizado_institucional_en && <HistorialPendientes padronId={detalle.padron.id} />}
              <Gestiones detalle={detalle} />
  </>
}

function Clasificacion({ detalle }: Props) {
  return <Seccion
                titulo="Clasificación y mora actual"
                ayuda={<p>El importe es conjunto: no se desglosa por clasificación. La mora se cuenta desde el primer vencimiento informado.</p>}
              >
                <Datos>
                  {detalle.tributo && <Dato etiqueta="Tributo" valor={detalle.tributo.nombre} />}
                  <Dato etiqueta="Códigos informados" valor={detalle.tributos_informados} />
                  <Dato etiqueta="Segmentos actuales" valor={detalle.segmentos_mora.map(s => s.nombre).join(' · ') || 'Sin segmento'} />
                </Datos>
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
}

export function PadronYContactos({ detalle }: Props) {
  const persona = detalle.padron.contribuyente
  const observacion = detalle.observacion_institucional
  return <>
              <Seccion titulo="Contribuyente">
                {persona ?
                <Datos>
                  <Dato etiqueta="Nombre" valor={persona?.nombre} />
                  <Dato etiqueta="Código" valor={persona?.codigo_contribuyente} mono />
                  <Dato etiqueta="Documento" valor={persona?.documento} mono />
                  <Dato etiqueta="Tipo de persona" valor={etiquetaTipoPersona(persona?.tipo_persona)} />
                  <Dato etiqueta="Estado" valor={etiquetaEstado(persona?.estado)} />
                </Datos> : <p className="text-sm">Persona pendiente de vinculación.</p>}
                {persona && persona.convenios.length > 0 && <Convenios detalle={detalle} />}
              </Seccion>

              <Seccion titulo="Padrón">
                <Datos>
                  <Dato etiqueta="CM" valor={detalle.padron.cm} mono />
                  <Dato etiqueta="Número de padrón" valor={detalle.padron.numero_padron} mono />
                  {detalle.padron.matricula && <Dato etiqueta="Matrícula" valor={detalle.padron.matricula} mono />}
                  {detalle.padron.bloque && <Dato etiqueta="Bloque" valor={detalle.padron.bloque} />}
                  {detalle.padron.unidad && <Dato etiqueta="Unidad" valor={detalle.padron.unidad} />}
                  <Dato etiqueta="Localidad" valor={detalle.padron.localidad} />
                  <Dato etiqueta="Tipo" valor={detalle.actualizado_institucional_en ? detalle.padron.pad_tipo : etiquetaTipoPadron(detalle.padron.pad_tipo)} />
                  <Dato etiqueta="Estado" valor={etiquetaEstado(detalle.padron.estado)} />
                </Datos>
                <div className="mt-4"><DireccionPadron datos={detalle.padron} /></div>
              </Seccion>
              <ContactosPanel ambito="padrones" entidadId={detalle.padron.id} />
              {persona && <ContactosPanel ambito="contribuyentes" entidadId={persona.id} />}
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

  </>
}

function Facturas({ detalle }: Props) {
  return <Seccion titulo={`Facturas registradas (${detalle.facturas.length})`}>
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

}

function Gestiones({ detalle }: Props) {
  return <Seccion titulo={`Gestiones (${detalle.acciones.length})`}>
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

}

function Convenios({ detalle }: Props) {
  const persona = detalle.padron.contribuyente
  return <Seccion titulo={`Convenios locales del contribuyente (${persona?.convenios.length ?? 0})`}>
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
  return <dl className="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">{children}</dl>
}

function Dato({ etiqueta, valor, mono, numerico }: { etiqueta: string; valor?: string | null; mono?: boolean; numerico?: boolean }) {
  return (
    <>
      <dt className="text-muted-foreground">{etiqueta}</dt>
      <dd className={cn('min-w-0 break-words', mono && 'font-mono text-xs leading-5', numerico && 'tabular-nums')}>{valor || 'No informado'}</dd>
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

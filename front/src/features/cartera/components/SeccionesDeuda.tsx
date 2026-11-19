import type { ReactNode } from 'react'
import { Buildings, CalendarBlank, ChartBar, ClockCounterClockwise, IdentificationCard, MapPin, NotePencil, Receipt } from '@phosphor-icons/react'
import { SIN_DATO, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { Ayuda } from '@/shared/ui/Ayuda'
import { formatearSinMoneda as formatearImporte } from '@/shared/lib/decimal'
import { cn } from '@/shared/lib/utils'
import { etiquetaEstado, etiquetaTipoPadron, etiquetaTipoPersona } from '@/shared/lib/etiquetas'
import type { DetalleDeuda } from '../types/cartera'
import { CobrosInformados } from './CobrosInformados'
import { HistorialPendientes } from './HistorialPendientes'
import { AvisosPendientes } from './DatosPendientes'
import { ContactosPanel } from '@/features/contactos/ContactosPanel'
import { RevisionPagoPanel } from './RevisionPagoPanel'

type Props = { detalle: DetalleDeuda }

export function ResumenDeuda({ detalle }: Props) {
  const { anio_desde: desde, anio_hasta: hasta, cant_anios_deuda: cantidad } = detalle
  const periodo = desde === hasta ? desde?.toString() : desde && hasta ? `${desde}–${hasta}` : desde ? `Desde ${desde}` : hasta ? `Hasta ${hasta}` : null
  const convenio = detalle.convenio_informado === 'SI' ? 'Con convenio' : detalle.convenio_informado === 'NO' ? 'Sin convenio' : 'Convenio no informado'
  return <>
    <section className="min-w-0 space-y-4">
      <h3 className="flex items-center gap-2 font-heading text-lg font-semibold"><Receipt className="size-4 text-primary" aria-hidden />Composición de la deuda</h3>
      <div className="flex flex-wrap items-center gap-x-10 gap-y-4 border-l-4 border-primary bg-primary/5 px-4 py-4">
        {detalle.actualizado_institucional_en && <div>
          <p><strong className="font-heading text-4xl text-primary tabular-nums">{detalle.cant_fact_venc ?? '—'}</strong> {detalle.cant_fact_venc === 1 ? 'factura vencida' : 'facturas vencidas'}</p>
          <p className="text-sm text-muted-foreground">{detalle.cant_fact_con_deuda === null ? 'Total con deuda no informado' : `de ${detalle.cant_fact_con_deuda} ${detalle.cant_fact_con_deuda === 1 ? 'factura' : 'facturas'} con deuda`}</p>
        </div>}
        <div><p className="flex items-center gap-2 text-sm text-muted-foreground"><CalendarBlank className="size-4" aria-hidden />Último vencimiento</p><p className="font-semibold tabular-nums">{detalle.fecha_ultimo_vencimiento ? formatearFecha(detalle.fecha_ultimo_vencimiento) : 'No informado'}</p></div>
      </div>
      <dl className="grid grid-cols-2 gap-x-4 gap-y-2 px-4 text-sm sm:grid-cols-3">
        <div><dt className="text-xs text-muted-foreground">Período</dt><dd className="font-medium">{periodo || detalle.anios_informados || 'No informado'}</dd></div>
        {detalle.actualizado_institucional_en && <div><dt className="text-xs text-muted-foreground">Años con deuda</dt><dd className="font-medium">{cantidad ?? 'No informado'}</dd></div>}
        <div><dt className="text-xs text-muted-foreground">Convenio</dt><dd className="font-medium">{convenio}</dd></div>
        {periodo && detalle.anios_informados && periodo !== detalle.anios_informados && <div className="col-span-full"><dt className="text-xs text-muted-foreground">Años informados</dt><dd>{detalle.anios_informados}</dd></div>}
      </dl>
      {(detalle.actualizado_institucional_en || detalle.importe_total !== null) && <section className="border-y">
      <h4 className="flex items-center gap-2 bg-muted/50 px-4 py-2 text-sm font-semibold">Desglose de importes{detalle.actualizado_institucional_en && <Ayuda etiqueta="Sobre los importes informados"><p>La fuente no indica moneda. Los créditos y saldos no se vuelven a restar.</p></Ayuda>}</h4>
      <dl className="divide-y px-4 text-sm">
        {([
          ...(detalle.actualizado_institucional_en ? [['Deuda de facturas', detalle.deuda_facturas], ['Saldo a favor', detalle.saldo_a_favor], ['Crédito descontado', detalle.credito_descontado]] : []),
          ...(detalle.importe_total !== null ? [['Importe total', detalle.importe_total]] : []),
        ]).map(([nombre, valor], i) => <div key={nombre} className={cn('flex justify-between gap-3 py-2', i === 0 && 'text-base font-semibold')}><dt>{nombre}</dt><dd className="text-right tabular-nums">{valor == null ? 'No informado' : formatearImporte(valor)}</dd></div>)}
      </dl></section>}
      {detalle.actualizado_institucional_en && <AvisosPendientes datos={detalle} />}
    </section>
              <Clasificacion detalle={detalle} />
              {detalle.facturas.length > 0 && <Facturas detalle={detalle} />}
  </>
}

export function SeguimientoDeuda({ detalle, onActualizar }: Props & { onActualizar: () => void }) {
  return <>
              <RevisionPagoPanel detalle={detalle} onActualizar={onActualizar} />
               <div className="grid min-w-0 items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                 <Gestiones detalle={detalle} />
                 <div className="min-w-0 border-t pt-5 lg:border-l lg:border-t-0 lg:pl-6 lg:pt-0"><CobrosInformados padronId={detalle.padron.id} /></div>
               </div>
              {(detalle.actualizado_institucional_en || detalle.total_revisiones_pendientes > 0) &&
               <section className="space-y-3 border-t pt-5"><h3 className="flex items-center gap-2 font-heading text-lg font-semibold"><CalendarBlank aria-hidden className="size-4 text-primary" />Presencia en pendientes</h3>
                {detalle.revision_pendientes_abierta && <p className="mb-3 border-l-2 border-amber-600 pl-3 text-sm">{detalle.ausencia_detectada_en ? 'Requiere revisión: no informado en la última sincronización válida.' : 'Requiere revisión: reaparición tras una resolución anterior.'}</p>}
                 <dl className="flex flex-wrap gap-x-10 gap-y-3 border-l-4 border-primary bg-primary/5 px-4 py-3">
                   <CampoFicha etiqueta="Última presencia en carga completa" valor={detalle.ultima_presencia_en ? formatearFechaHora(detalle.ultima_presencia_en) : 'Sin registro'} />
                   <CampoFicha etiqueta="Ausencia detectada" valor={detalle.ausencia_detectada_en ? formatearFechaHora(detalle.ausencia_detectada_en) : 'Sin registro'} />
                 </dl>
                <p className="mt-2 text-xs text-muted-foreground">Una ausencia no confirma un pago. Se conserva el último saldo institucional y el estado local.</p>
                 {detalle.revisiones_pendientes.length > 0 && <div className="mt-3">
                   <h4 className="text-sm font-semibold">Historial de revisiones ({detalle.total_revisiones_pendientes})</h4>
                  {detalle.total_revisiones_pendientes > 20 && <p className="text-xs text-muted-foreground">Se muestran las 20 revisiones más recientes.</p>}
                  <ul className="divide-y divide-border">{detalle.revisiones_pendientes.map(revision => <li key={revision.id} className="space-y-1 py-3 text-xs">
                    <p className="font-medium">Caso n.º {revision.id} · {revision.estado === 'abierta' ? 'Requiere revisión' : revision.estado === 'finalizada_reaparicion' ? 'Finalizada por reaparición' : 'Resuelta'}</p>
                    <p>{revision.motivo === 'ausencia' ? 'Ausencia detectada' : 'Reaparición tras resolución'}: {formatearFechaHora(revision.detectada_en)} · Importación n.º {revision.importacion_apertura_id}</p>
                    <p>Última presencia previa: {formatearFechaHora(revision.ultima_presencia_en)} · Importe informado: {formatearImporte(revision.importe_institucional)}</p>
                    {revision.reaparecida_en && <p>Reaparición: {formatearFechaHora(revision.reaparecida_en)} · Importación n.º {revision.importacion_reaparicion_id}</p>}
                    {revision.anterior_id !== null && <p>Vinculada al caso anterior n.º {revision.anterior_id}.</p>}
                  </li>)}</ul>
                 </div>}
               </section>}
              {detalle.actualizado_institucional_en && <HistorialPendientes padronId={detalle.padron.id} />}
  </>
}

function Clasificacion({ detalle }: Props) {
  return <section className="min-w-0 overflow-hidden rounded-md border border-primary/25">
    <div className="space-y-2 bg-primary/10 px-5 py-4">
      <h3 className="flex items-center gap-2 text-sm font-semibold text-primary"><ChartBar className="size-4" aria-hidden />Clasificación y mora actual</h3>
      <p className="break-words font-heading text-3xl font-semibold">{detalle.segmentos_mora.map(s => s.nombre).join(' · ') || 'Sin segmento'}</p>
      {detalle.clasificaciones_deudor.map(c => <p key={c.codigo} className="text-sm">{c.nombre}{c.segmento && ` · ${c.segmento.dia_hasta === null ? `Desde ${c.segmento.dia_desde} días` : `${c.segmento.dia_desde}–${c.segmento.dia_hasta} días`}`}</p>)}
    </div>
    <div className="px-5 py-3"><h4 className="text-sm font-semibold">Criterio de clasificación</h4><div className="mt-3 space-y-2">
                <Datos>
                  {detalle.tributo && <Dato etiqueta="Tributo" valor={detalle.tributo.nombre} />}
                  <Dato etiqueta="Códigos informados" valor={detalle.tributos_informados} />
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
    </div></div>
  </section>
}

export function ContribuyenteDeuda({ detalle }: Props) {
  const persona = detalle.padron.contribuyente
  if (!persona) return <p className="text-sm text-muted-foreground">Contribuyente pendiente de vinculación.</p>
  return <>
    <section className="space-y-4 border-l-4 border-primary bg-primary/5 px-4 py-4 sm:px-5">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="flex min-w-0 items-center gap-2 font-heading text-xl font-semibold"><IdentificationCard aria-hidden className="size-4 shrink-0 text-primary" /><span className="break-words">{persona.nombre ?? 'Contribuyente sin nombre informado'}</span></h3>
        <span className="rounded-full border bg-background px-2 py-1 text-xs font-medium">{etiquetaEstado(persona.estado)}</span>
      </header>
      <dl className="flex flex-wrap gap-x-10 gap-y-2">
        <CampoFicha etiqueta="Documento" valor={persona.documento} />
        <CampoFicha etiqueta="Código de contribuyente" valor={persona.codigo_contribuyente} />
        <CampoFicha etiqueta="Tipo de persona" valor={persona.tipo_persona ? etiquetaTipoPersona(persona.tipo_persona) : null} />
      </dl>
    </section>
    <ContactosPanel ambito="contribuyentes" entidadId={persona.id} />
              {persona.convenios.length > 0 && <Convenios detalle={detalle} />}
  </>
}

export function PadronDeuda({ detalle }: Props) {
  const observacion = detalle.observacion_institucional
  const p = detalle.padron
  const grupos = [
    ['Identificación', [['Persona', 'PERSONA'], ['Documento', 'DOCUMENTO']]],
    ['Contacto informado', [['Teléfono', 'TELEFONO'], ['Correo', 'EMAIL']]],
    ['Domicilio informado', [['Dirección', 'DIRECCION'], ['Número de puerta', 'NUMERO_PUERTA']]],
    ['Procedencia', [['Origen de los datos', 'ORIGEN_DATOS_PERSONALES'], ['CM del convenio', 'CM_CONVENIO_DATOS_PERSONALES']]],
  ] as const
  const estadosDireccion = p.estado_campos_institucionales
  const avisos = (['no_informado', 'invalido'] as const).map(estado => ({ estado, campos: (['direccion', 'numero_puerta'] as const).filter(c => estadosDireccion?.[c] === estado).map(c => c === 'direccion' ? 'dirección' : 'número de puerta') })).filter(a => a.campos.length)
  return <>
    <section className="space-y-5">
      <header className="flex flex-wrap items-center justify-between gap-3 border-l-4 border-primary bg-primary/5 px-4 py-3">
        <div><h3 className="flex items-center gap-2 font-heading text-xl font-semibold"><Buildings aria-hidden className="size-4 text-primary" />Padrón {p.numero_padron || 'sin número informado'}</h3>
          <p className="text-sm text-muted-foreground">CM {p.cm}</p></div>
        <span className="rounded-full border bg-background px-2 py-1 text-xs font-medium">{etiquetaEstado(p.estado)}</span>
      </header>
      <dl className="flex flex-wrap gap-x-8 gap-y-3 px-4">
        <CampoFicha etiqueta="Tipo" valor={detalle.actualizado_institucional_en ? p.pad_tipo : etiquetaTipoPadron(p.pad_tipo)} />
        {p.matricula && <CampoFicha etiqueta="Matrícula" valor={p.matricula} />}
        {p.bloque && <CampoFicha etiqueta="Bloque" valor={p.bloque} />}
        {p.unidad && <CampoFicha etiqueta="Unidad" valor={p.unidad} />}
      </dl>
      <div className="space-y-3 border-t pt-3"><h4 className="flex items-center gap-2 font-semibold"><MapPin aria-hidden className="size-4 text-primary" />Ubicación</h4>
        <dl className="grid gap-3 sm:grid-cols-3"><CampoFicha etiqueta="Localidad" valor={p.localidad} /><CampoFicha etiqueta="Dirección" valor={p.direccion} /><CampoFicha etiqueta="Número de puerta" valor={p.numero_puerta} /></dl>
        {avisos.length > 0 && <p className="text-xs text-muted-foreground">{avisos.map(a => `${a.estado === 'invalido' ? 'Valor inválido' : 'Sin dato'} en la última consulta: ${a.campos.join(' y ')}.`).join(' ')} Se conserva el último valor válido, si existe.</p>}
      </div>
    </section>
    <ContactosPanel ambito="padrones" entidadId={p.id} soloLectura />
    {observacion && <section className="space-y-4 lg:col-span-full">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div><h3 className="flex items-center gap-2 font-heading text-lg font-semibold"><ClockCounterClockwise aria-hidden className="size-4 text-primary" />Última consulta institucional<Ayuda etiqueta="Sobre la consulta institucional"><p>Los contactos informados no están verificados ni reemplazan a los operativos. Una observación pendiente puede diferir de lo guardado.</p></Ayuda></h3>
          <p className="break-words text-xs text-muted-foreground">{[detalle.fuente?.nombre, formatearFechaHora(observacion.fecha), observacion.endpoint].filter(Boolean).join(' · ')}</p></div>
        <span className="rounded-full bg-muted px-3 py-1 text-xs font-medium">{observacion.resultado === 'pendiente' ? 'Pendiente de guardar' : 'Datos guardados'}</span>
      </header>
      <div className="grid gap-5 border-y py-4 sm:grid-cols-2 xl:grid-cols-4">{grupos.map(([titulo, campos]) => <div key={titulo} className="min-w-0">
        <h4 className="mb-3 text-sm font-semibold text-primary">{titulo}</h4><dl className="space-y-2">{campos.map(([etiqueta, campo]) => <CampoFicha key={campo} etiqueta={etiqueta} valor={!Object.hasOwn(observacion.datos, campo) ? 'No informado' : observacion.datos[campo] === null ? 'Nulo informado' : observacion.datos[campo] === '' ? 'Vacío informado' : String(observacion.datos[campo])} />)}</dl>
      </div>)}</div>
      {observacion.documentos_ficticios && <p className="text-xs text-muted-foreground">Modo de documentos ficticios: no se exige el dígito verificador para vincular una persona.</p>}
      {observacion.incidencias.length ? <div className="border-l-2 border-amber-600 pl-3 text-sm"><h4 className="font-semibold">Incidencias de la consulta</h4><ul className="list-disc pl-5">{observacion.incidencias.map((texto, i) => <li key={i}>{texto}</li>)}</ul></div> : <p className="text-sm text-muted-foreground">Sin incidencias en la consulta.</p>}
    </section>}

  </>
}

function CampoFicha({ etiqueta, valor }: { etiqueta: string; valor?: string | null }) {
  return <div className="min-w-0"><dt className="text-xs text-muted-foreground">{etiqueta}</dt><dd className="break-words text-sm font-medium">{valor || 'Sin información'}</dd></div>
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
  return <section className="min-w-0 space-y-3">
    <h3 className="flex items-center gap-2 font-heading text-lg font-semibold"><NotePencil aria-hidden className="size-4 text-primary" />Gestiones <span className="rounded-full bg-muted px-2 text-sm tabular-nums">{detalle.acciones.length}</span></h3>
    {detalle.acciones.length ? <ul className="ml-2 border-l">{detalle.acciones.map(a => <li key={a.id} className="relative flex flex-wrap items-start justify-between gap-2 pb-4 pl-4 last:pb-0">
      <span aria-hidden className="absolute -left-1 top-2 size-2 rounded-full bg-primary" />
      <div className="min-w-0"><p className="break-words text-sm font-semibold">{a.tipo_accion?.nombre ?? SIN_DATO}</p><p className="text-xs text-muted-foreground">{formatearFechaHora(a.fecha_hora ?? null)}</p></div>
      <span className="rounded-full bg-muted px-2 py-0.5 text-xs">{etiquetaEstado(a.estado)}</span>
    </li>)}</ul> : <p className="border-y bg-muted/30 px-4 py-3 text-sm text-muted-foreground">Sin gestiones registradas.</p>}
  </section>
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

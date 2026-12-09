import { useEffect, useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { BotonVolver } from '@/shared/ui/BotonVolver'
import { ArrowClockwise, Check, CircleNotch, Eye, ChartBar, NotePencil, Receipt, MapPin, ClockCounterClockwise } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Skeleton } from '@/components/ui/skeleton'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import { formatearImporteInformado } from '@/shared/lib/decimal'
import { formatearDiasMora, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { confirmarPago, obtenerDetalleDeuda } from './api/cartera'
import { useAuth } from '@/shared/auth/useAuth'
import { Checkbox } from '@/components/ui/checkbox'
import { toast } from 'sonner'
import { GestionesDeuda, PadronDeuda, ResumenDeuda, SeguimientoDeuda } from './components/SeccionesDeuda'
import type { DetalleDeuda } from './types/cartera'
import { Facturas } from './components/Facturas'
import { EnlaceContribuyente } from './components/EnlaceContribuyente'
import type { ReactNode } from 'react'

export default function DetalleDeudaPage() {
  const { deudaId = '' } = useParams()
  const { search } = useLocation()
  const id = Number(deudaId)
  return <article className="w-full max-w-7xl space-y-4">
    <BotonVolver destinoDirecto={`/cartera${search}`} />
    {/^[1-9]\d*$/.test(deudaId) && Number.isSafeInteger(id)
      ? <Ficha key={id} id={id} />
      : <p role="alert">El identificador de la deuda no es válido.</p>}
  </article>
}

const pestanas = [
  ['resumen', 'Resumen', ChartBar], ['gestiones', 'Gestiones', NotePencil], ['facturas', 'Facturas', Receipt], ['padron', 'Padrón', MapPin],
  ['seguimiento', 'Seguimiento', ClockCounterClockwise],
] as const
const columnas = 'grid min-w-0 items-start gap-6 hidden:hidden lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-x-10 [&>*]:min-w-0 [&>:nth-child(2)]:border-t [&>:nth-child(2)]:pt-5 lg:[&>:nth-child(2)]:border-t-0 lg:[&>:nth-child(2)]:border-l lg:[&>:nth-child(2)]:pl-8 lg:[&>:nth-child(2)]:pt-0 [&>:nth-child(n+3)]:border-t [&>:nth-child(n+3)]:pt-5'

function Ficha({ id }: { id: number }) {
  const { puede } = useAuth()
  const { pathname, search, hash } = useLocation()
  const navegar = useNavigate()
  const [revision, setRevision] = useState(0)
  const [resultado, setResultado] = useState<{ revision: number; detalle?: DetalleDeuda; error?: string }>()
  const tab = pestanas.find(([valor]) => hash === `#${valor}`)?.[0] ?? 'resumen'
  const seleccionar = (valor: string) => navegar({ pathname, search, hash: valor === 'resumen' ? '' : `#${valor}` }, { replace: true })

  useEffect(() => {
    let vigente = true
    obtenerDetalleDeuda(id).then(
      detalle => { if (vigente) setResultado({ revision, detalle }) },
      e => { if (vigente) setResultado({ revision, error: e instanceof Error ? e.message : 'No se pudo cargar la deuda.' }) },
    )
    return () => { vigente = false }
  }, [id, revision])

  if (resultado?.revision !== revision) return <div role="status" className="space-y-4">
    <span className="sr-only">Cargando detalle de deuda…</span>
    <Skeleton className="h-8 w-1/2" /><Skeleton className="h-28 w-full" />
  </div>
  const { detalle } = resultado
  if (!detalle) return <div className="space-y-3">
    <p role="alert">{resultado.error}</p>
    <Button variant="outline" onClick={() => setRevision(r => r + 1)}><ArrowClockwise aria-hidden />Reintentar</Button>
  </div>

  const caso = detalle.revisiones_pendientes.find(caso => caso.estado === 'abierta')
  return <>
    <header className="space-y-2">
      <h2 className="flex flex-wrap items-baseline gap-x-3 gap-y-1 font-heading">
        <span className="break-words text-2xl font-semibold">Deuda del padrón {detalle.padron.numero_padron?.trim() || 'sin número informado'}</span>
        <span className="text-lg font-medium text-muted-foreground">CM {detalle.padron.cm}</span>
      </h2>
      <p className="inline-flex flex-wrap items-baseline gap-x-2 rounded-sm bg-marca/10 px-3 py-1 text-marca-texto">
        <span className="text-sm">Origen:</span>
        <span className="font-heading text-lg font-semibold">{detalle.fuente?.nombre?.trim() || 'No informado'}</span>
      </p>
    </header>
    <dl className="flex flex-wrap justify-between gap-x-10 gap-y-5 pt-2 pb-6">
      <div className="min-w-0">
        <dt className="text-sm text-muted-foreground">{detalle.estado === 'pagada' ? 'Último importe informado' : 'Importe de deuda informado'}</dt>
        <dd className="break-words font-heading text-3xl font-semibold tabular-nums">{detalle.importe_vencido === null ? 'No informado' : formatearImporteInformado(detalle.importe_vencido)}</dd>
        {detalle.actualizado_institucional_en && <dd className="text-xs text-muted-foreground">Última consulta: {formatearFechaHora(detalle.actualizado_institucional_en)}</dd>}
      </div>
      <Indicador etiqueta="Contribuyente" valor={<>
        <EnlaceContribuyente id={detalle.padron.contribuyente?.id} nombre={detalle.actualizado_institucional_en ? detalle.persona_informada : detalle.padron.contribuyente?.nombre} />
        {detalle.padron.contribuyente?.documento?.trim() && <span className="mt-1 block text-sm font-normal text-muted-foreground">Documento: {detalle.padron.contribuyente.documento}</span>}
      </>} />
      <Indicador etiqueta="Antigüedad de la mora" valor={formatearDiasMora(detalle.dias_mora)} />
      <Indicador etiqueta="Primer vencimiento" valor={detalle.fecha_primera_vencida ? formatearFecha(detalle.fecha_primera_vencida) : 'No informado'} />
      <Indicador etiqueta="Estado local" valor={etiquetaEstado(detalle.estado)} />
    </dl>
    {detalle.revision_pendientes_abierta && <aside className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-600/50 bg-amber-500/10 p-4 text-sm">
      <p><strong>Requiere revisión.</strong> {detalle.ausencia_detectada_en ? 'La deuda no figura en la última carga válida. La ausencia no confirma un pago.' : 'La deuda reapareció después de una resolución anterior.'}</p>
      {tab !== 'seguimiento' && <Button variant="outline" size="sm" onClick={() => seleccionar('seguimiento')}><Eye aria-hidden />Ver revisión</Button>}
      {caso && detalle.ausencia_detectada_en && puede('confirmar_pagos') &&
        <ConfirmacionPago key={caso.id} deudaId={id} casoId={caso.id} actualizar={() => setRevision(r => r + 1)} />}
    </aside>}
    <Tabs value={tab} onValueChange={seleccionar} className="ficha-cuenta">
      <TabsList aria-label="Detalle de la deuda" className="flex w-full justify-start rounded-none border-0 border-b bg-transparent p-0">
        {pestanas.map(([valor, texto, Icono]) => <TabsTrigger key={valor} value={valor} className="flex items-center gap-2 rounded-none border-b-2 border-transparent data-[state=active]:border-primary data-[state=active]:bg-transparent data-[state=active]:text-primary data-[state=active]:shadow-none focus-visible:-outline-offset-2"><Icono className="size-4" aria-hidden />{texto}</TabsTrigger>)}
      </TabsList>
      <TabsContent value="resumen" className="grid min-w-0 items-start gap-6 hidden:hidden lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-10"><ResumenDeuda detalle={detalle} /></TabsContent>
      <TabsContent value="gestiones"><GestionesDeuda detalle={detalle} onActualizada={() => setRevision(r => r + 1)} /></TabsContent>
      <TabsContent value="facturas" forceMount hidden={tab !== 'facturas'} className="mt-4 min-w-0">
        {detalle.fuente?.nombre === 'Geo Tributo' || detalle.fuente?.nombre === 'SUCIVE'
          ? <Facturas cm={detalle.padron.cm} origen={detalle.fuente.nombre} />
          : <p>No hay un origen institucional identificado para consultar las facturas.</p>}
      </TabsContent>
      <TabsContent value="padron" className={columnas}><PadronDeuda detalle={detalle} /></TabsContent>
      <TabsContent value="seguimiento" className="space-y-6"><SeguimientoDeuda detalle={detalle} /></TabsContent>
    </Tabs>
  </>
}

function Indicador({ etiqueta, valor }: { etiqueta: string; valor: ReactNode }) {
  return <div className="min-w-0">
    <dt className="text-sm text-muted-foreground">{etiqueta}</dt>
    <dd className="mt-1 break-words text-lg font-semibold tabular-nums">{valor}</dd>
  </div>
}

function ConfirmacionPago({ deudaId, casoId, actualizar }: { deudaId: number; casoId: number; actualizar: () => void }) {
  const [verificado, setVerificado] = useState(false)
  const [guardando, setGuardando] = useState(false)

  async function confirmar() {
    setGuardando(true)
    try {
      await confirmarPago(deudaId, casoId)
      toast.success('La deuda pasó a Pagadas.')
      actualizar()
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'No se pudo confirmar el pago.')
      actualizar()
    }
  }

  return <div className="flex w-full flex-wrap items-center justify-between gap-3">
    <label className="flex items-center gap-2">
      <Checkbox checked={verificado} disabled={guardando} onCheckedChange={valor => setVerificado(valor === true)} />
      Verifiqué en la aplicación externa que la deuda está saldada en su totalidad.
    </label>
    <Button size="sm" disabled={!verificado || guardando} onClick={confirmar}>
      {guardando ? <CircleNotch aria-hidden className="animate-spin" /> : <Check aria-hidden />}Marcar como pagada
    </Button>
  </div>
}

import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { ArrowClockwise, ArrowLeft, Eye } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Skeleton } from '@/components/ui/skeleton'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import { formatearDiasMora, formatearFecha, formatearFechaHora } from '@/shared/lib/formato'
import { obtenerDetalleDeuda } from './api/cartera'
import { PadronYContactos, ResumenDeuda, SeguimientoDeuda } from './components/SeccionesDeuda'
import type { DetalleDeuda } from './types/cartera'

export default function DetalleDeudaPage() {
  const { deudaId = '' } = useParams()
  const { search } = useLocation()
  const id = Number(deudaId)
  return <article className="mx-auto w-full max-w-7xl space-y-4">
    <Button variant="ghost" size="sm" asChild>
      <Link to={`/cartera${search}`}><ArrowLeft aria-hidden />Volver a cartera</Link>
    </Button>
    {/^[1-9]\d*$/.test(deudaId) && Number.isSafeInteger(id)
      ? <Ficha key={id} id={id} />
      : <p role="alert">El identificador de la deuda no es válido.</p>}
  </article>
}

const tarjetas = 'mt-4 grid min-w-0 items-start gap-4 hidden:hidden lg:grid-cols-2 [&>*]:min-w-0 [&>*]:rounded-lg [&>*]:border [&>*]:border-border [&>*]:bg-card [&>*]:p-4 sm:[&>*]:p-5'

function Ficha({ id }: { id: number }) {
  const { pathname, search, hash } = useLocation()
  const navegar = useNavigate()
  const [revision, setRevision] = useState(0)
  const [resultado, setResultado] = useState<{ revision: number; detalle?: DetalleDeuda; error?: string }>()
  const tab = hash === '#seguimiento' ? 'seguimiento' : hash === '#padron' ? 'padron' : 'resumen'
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

  return <>
    <header className="space-y-1">
      <h2 className="break-words font-heading text-2xl font-semibold">Deuda del padrón CM {detalle.padron.cm}</h2>
      <p className="text-sm text-muted-foreground">{detalle.padron.contribuyente
        ? detalle.padron.contribuyente.nombre ?? 'Nombre no informado' : 'Persona pendiente de vinculación'} · {detalle.fuente?.nombre ?? 'Fuente no informada'}</p>
    </header>
    <dl className="grid gap-5 rounded-lg border border-border border-l-4 border-l-primary bg-card p-5 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr]">
      <div className="min-w-0">
        <dt className="text-sm text-muted-foreground">{detalle.estado === 'pagada' ? 'Último importe informado' : 'Importe de deuda informado'}</dt>
        <dd className="break-words font-heading text-3xl font-semibold tabular-nums">{detalle.importe_vencido === null ? 'No informado' : formatearSinMoneda(detalle.importe_vencido)}</dd>
        {detalle.actualizado_institucional_en && <dd className="text-xs text-muted-foreground">Última consulta: {formatearFechaHora(detalle.actualizado_institucional_en)}</dd>}
      </div>
      <Indicador etiqueta="Antigüedad de la mora" valor={formatearDiasMora(detalle.dias_mora)} />
      <Indicador etiqueta="Primer vencimiento" valor={detalle.fecha_primera_vencida ? formatearFecha(detalle.fecha_primera_vencida) : 'No informado'} />
      <Indicador etiqueta="Estado local" valor={etiquetaEstado(detalle.estado)} />
    </dl>
    {detalle.revision_pendientes_abierta && <aside className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-600/50 bg-amber-500/10 p-4 text-sm">
      <p><strong>Requiere revisión.</strong> {detalle.ausencia_detectada_en ? 'La deuda no figura en la última carga válida. La ausencia no confirma un pago.' : 'La deuda reapareció después de una resolución anterior.'}</p>
      {tab !== 'seguimiento' && <Button variant="outline" size="sm" onClick={() => seleccionar('seguimiento')}><Eye aria-hidden />Ver revisión</Button>}
    </aside>}
    <Tabs value={tab} onValueChange={seleccionar}>
      <TabsList aria-label="Detalle de la deuda" className="h-auto flex-wrap justify-start">
        <TabsTrigger value="resumen">Resumen</TabsTrigger>
        <TabsTrigger value="padron">Padrón y contactos</TabsTrigger>
        <TabsTrigger value="seguimiento">Seguimiento</TabsTrigger>
      </TabsList>
      <TabsContent value="resumen" className={tarjetas}><ResumenDeuda detalle={detalle} /></TabsContent>
      <TabsContent value="padron" className={tarjetas}><PadronYContactos detalle={detalle} /></TabsContent>
      <TabsContent value="seguimiento" className={tarjetas}><SeguimientoDeuda detalle={detalle} onActualizar={() => setRevision(r => r + 1)} /></TabsContent>
    </Tabs>
  </>
}

function Indicador({ etiqueta, valor }: { etiqueta: string; valor: string }) {
  return <div>
    <dt className="text-sm text-muted-foreground">{etiqueta}</dt>
    <dd className="mt-1 text-lg font-semibold tabular-nums">{valor}</dd>
  </div>
}

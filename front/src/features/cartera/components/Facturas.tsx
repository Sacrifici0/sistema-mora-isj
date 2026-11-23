import { useId, useState } from 'react'
import { ArrowClockwise, Check, Funnel, Receipt, X } from '@phosphor-icons/react'
import { CargandoConsulta } from '@/shared/ui/CargandoConsulta'
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Checkbox } from '@/components/ui/checkbox'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import { formatearFecha } from '@/shared/lib/formato'
import { useFacturas } from '../useFacturas'
import type { RespuestaFacturas } from '../api/facturas'

type Factura = RespuestaFacturas['data'][number]

function importe(f: Factura) {
  const simbolo = f.moneda === 'UYU' ? '$' : f.moneda === 'USD' ? 'U$S' : f.moneda
  const monto = formatearSinMoneda(f.monto)
  return simbolo ? `${simbolo} ${monto}` : monto
}

function EstadoVencimiento({ vencida }: Pick<Factura, 'vencida'>) {
  return <span className={`block text-xs ${vencida === true ? 'text-destructive' : 'text-muted-foreground'}`}>
    {vencida === true ? 'Vencida' : vencida === false ? 'No vencida' : 'Sin determinar'}
  </span>
}

function TarjetaFactura({ factura: f }: { factura: Factura }) {
  return <li className="min-w-0 rounded-md border bg-background p-3.5">
    <div className="flex items-start justify-between gap-3">
      <div className="min-w-0">
        <h4 className="break-words font-heading font-semibold">{f.tributo}</h4>
        <p className="text-sm text-muted-foreground">Factura n.º {f.factura_id}</p>
      </div>
      <span className="rounded-full bg-muted px-2 py-1 text-xs font-medium">{f.estado}</span>
    </div>
    <div className="mt-3 flex flex-wrap items-end justify-between gap-2 border-t pt-3">
      <div className="text-sm">
        <p className="text-xs text-muted-foreground">Año {f.anio}</p>
        <p>Cuota {f.cuota} de {f.total_cuotas}</p>
      </div>
      <div className="ms-auto min-w-0 text-right tabular-nums">
        <p className="break-words text-lg font-semibold">{importe(f)}</p>
        <p className="text-xs">Vencimiento: {formatearFecha(f.fecha_vencimiento)}</p>
        <EstadoVencimiento vencida={f.vencida} />
      </div>
    </div>
  </li>
}

function Filtro({ etiqueta, valor, cambiar, opciones }: {
  etiqueta: string; valor: string; cambiar: (valor: string) => void; opciones: [string, string][]
}) {
  const id = useId()
  return <div className="grid gap-1">
    <label htmlFor={id} className="text-sm font-medium">{etiqueta}</label>
    <Select value={valor} onValueChange={cambiar}>
      <SelectTrigger id={id}><SelectValue /></SelectTrigger>
      <SelectContent>{opciones.map(([valor, texto]) => <SelectItem key={valor} value={valor}>{texto}</SelectItem>)}</SelectContent>
    </Select>
  </div>
}

type Seleccion = { estado: string; vencimiento: string; convenios: boolean }

function CamposFiltros({ valor, cambiar }: { valor: Seleccion; cambiar: (valor: Seleccion) => void }) {
  return <>
    <Filtro etiqueta="Estado" valor={valor.estado} cambiar={estado => cambiar({ ...valor, estado })} opciones={[
      ['todos', 'Todos los estados'], ['PENDIENTE', 'Pendientes'], ['CANCELADA', 'Canceladas (pagadas)'],
    ]} />
    <Filtro etiqueta="Vencimiento" valor={valor.vencimiento} cambiar={vencimiento => cambiar({ ...valor, vencimiento })} opciones={[
      ['todos', 'Todos los vencimientos'], ['si', 'Vencidas'], ['no', 'No vencidas'],
    ]} />
    <label className="flex min-h-8 items-center gap-2 text-sm"><Checkbox checked={valor.convenios} onCheckedChange={v => cambiar({ ...valor, convenios: v === true })} />Incluir convenios</label>
  </>
}

export function Facturas({ cm, origen, soloPendientes = false }: { cm: string; origen: string; soloPendientes?: boolean }) {
  const [seleccion, setSeleccion] = useState<Seleccion>({ estado: 'PENDIENTE', vencimiento: 'todos', convenios: true })
  const [borrador, setBorrador] = useState<Seleccion | null>(null)
  const { estado, vencimiento, convenios } = seleccion
  const [revision, setRevision] = useState(0)
  const resultado = useFacturas(cm, {
    origen,
    estado: estado === 'todos' ? undefined : estado,
    vencida: vencimiento === 'todos' ? undefined : vencimiento === 'si',
    incluir_convenios: convenios,
  }, revision)

  return <section className={soloPendientes ? 'min-w-0 space-y-4' : 'min-w-0 space-y-4 rounded-lg border bg-card p-4 sm:p-5'}>
    <div className="flex flex-wrap items-center justify-between gap-2">
      <h3 className="font-heading text-lg font-semibold">{soloPendientes ? 'Facturas pendientes' : `Facturas del CM ${cm}`}{soloPendientes && resultado && 'respuesta' in resultado && <span className="ms-1 font-normal tabular-nums text-muted-foreground">({resultado.respuesta.meta.total})</span>}</h3>
      {!soloPendientes && <Button className="md:hidden" variant="outline" size="sm" aria-haspopup="dialog" onClick={() => setBorrador(seleccion)}><Funnel aria-hidden />Filtros</Button>}
    </div>
    {!soloPendientes && <div className="hidden flex-wrap items-end gap-4 md:flex"><CamposFiltros valor={seleccion} cambiar={setSeleccion} /></div>}
    {borrador && <Sheet open onOpenChange={abierto => { if (!abierto) setBorrador(null) }}>
      <SheetContent centrado aria-describedby={undefined} className="gap-4 p-5">
        <SheetTitle>Filtros de facturas</SheetTitle>
        <CamposFiltros valor={borrador} cambiar={setBorrador} />
        <div className="flex flex-wrap justify-end gap-2 border-t pt-4">
          <Button variant="outline" onClick={() => setBorrador(null)}><X aria-hidden />Cancelar</Button>
          <Button onClick={() => { setSeleccion(borrador); setBorrador(null) }}><Check aria-hidden />Aplicar</Button>
        </div>
      </SheetContent>
    </Sheet>}
    {!resultado ? <CargandoConsulta icono={Receipt} mensaje="Consultando facturas en la Intendencia…" />
      : 'error' in resultado ? <div className="space-y-2">
        <p role="alert">{resultado.error}</p>
        <Button size="sm" variant="outline" onClick={() => setRevision(v => v + 1)}><ArrowClockwise aria-hidden />Reintentar</Button>
      </div> : <>
        <p role="status" className={soloPendientes && resultado.respuesta.data.length > 0 ? 'sr-only' : 'text-sm text-muted-foreground'}>{resultado.respuesta.data.length === 0
          ? (soloPendientes ? 'Sin facturas pendientes para este CM.' : 'No hay facturas para este CM con los filtros seleccionados.')
          : `${resultado.respuesta.meta.total} ${resultado.respuesta.meta.total === 1 ? 'factura' : 'facturas'}`}</p>
        {resultado.respuesta.data.length > 0 && <>
          <ul aria-label={`Facturas del CM ${cm}`} className="grid gap-3 md:hidden">
            {resultado.respuesta.data.map(f => <TarjetaFactura key={`${f.cm}-${f.factura_id}`} factura={f} />)}
          </ul>
          <div className="hidden md:block"><Table aria-label={`Facturas del CM ${cm}`}>
          <TableHeader><TableRow>
            {['Factura', 'Tributo', 'Año', 'Cuota', 'Vencimiento', 'Estado'].map(col => <TableHead scope="col" key={col}>{col}</TableHead>)}
            <TableHead scope="col" className="text-right">Importe</TableHead>
          </TableRow></TableHeader>
          <TableBody>{resultado.respuesta.data.map(f => <TableRow key={`${f.cm}-${f.factura_id}`}>
            <TableCell className="tabular-nums">{f.factura_id}</TableCell>
            <TableCell className="min-w-36 whitespace-normal font-medium">{f.tributo}</TableCell>
            <TableCell>{f.anio}</TableCell><TableCell>{f.cuota} de {f.total_cuotas}</TableCell>
            <TableCell>{formatearFecha(f.fecha_vencimiento)}<EstadoVencimiento vencida={f.vencida} /></TableCell>
            <TableCell>{f.estado}</TableCell>
            <TableCell className="text-right tabular-nums">{importe(f)}</TableCell>
          </TableRow>)}</TableBody>
          </Table></div>
        </>}
      </>}
  </section>
}

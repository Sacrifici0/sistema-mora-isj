import { useEffect, useState } from 'react'
import { ArrowClockwise, Handshake, Receipt } from '@phosphor-icons/react'
import { CargandoConsulta } from '@/shared/ui/CargandoConsulta'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api } from '@/shared/api/http'
import { formatearImporteInformado } from '@/shared/lib/decimal'
import { formatearFecha, SIN_DATO } from '@/shared/lib/formato'
import { Facturas } from '@/features/cartera/components/Facturas'

export type Fila = {
  DEUDA_DESDE?: string; MATRICULA?: string; PADTIPO?: string
  origen: string
  CM?: string; NUMERO_PADRON?: string; NUMERO_CONVENIO?: string; CANT_FACT_VENC?: string
  CANT_CUOTAS_VENC?: string; CANT_CUOTAS_CONVENIOS?: string
  ULTIMO_VENCIMIENTO?: string; IMPORTE_DEUDA?: string
}

const grillaResumen = 'grid grid-cols-2 items-baseline gap-x-4 gap-y-5 border-t pt-4 text-sm tabular-nums sm:grid-cols-3 xl:grid-cols-[1fr_1fr_1fr_1.5fr_1fr_1.2fr] [&_dt]:font-medium [&_dt]:text-muted-foreground [&_dd]:mt-1 [&_dd]:break-words [&_dd]:font-heading [&_dd]:font-semibold'

function FacturasPorPadron({ filas }: { filas: Fila[] }) {
  const [indice, setIndice] = useState(0)
  const [consultados, setConsultados] = useState(() => new Map(filas[0]?.CM ? [[`${filas[0].origen}:${filas[0].CM}`, filas[0]]] : []))
  const fila = filas[indice]
  function seleccionar(valor: string) {
    const i = Number(valor)
    const seleccion = filas[i]
    if (!seleccion) return
    setIndice(i)
    const cm = seleccion.CM
    const clave = `${seleccion.origen}:${cm}`
    if (cm) setConsultados(prev => prev.has(clave) ? prev : new Map(prev).set(clave, seleccion))
  }
  if (!fila) return null
  return <section className="space-y-4">
    <header className="space-y-5 border-b border-border pb-5">
      {filas.length > 1 &&
        <Select value={String(indice)} onValueChange={seleccionar}>
          <SelectTrigger aria-label="Seleccionar padrón"><SelectValue /></SelectTrigger>
          <SelectContent>{filas.map((f, i) => <SelectItem key={i} value={String(i)}>Padrón {f.NUMERO_PADRON ?? SIN_DATO}{f.CM && ` · CM ${f.CM}`} · {f.origen}</SelectItem>)}</SelectContent>
        </Select>}
      <dl aria-label="Resumen del padrón seleccionado" className={grillaResumen}>
        <div><dt>Padrón</dt><dd className="text-2xl sm:text-3xl">{fila.NUMERO_PADRON ?? SIN_DATO}</dd></div>
        <div><dt>CM</dt><dd className="text-2xl sm:text-3xl">{fila.CM ?? SIN_DATO}</dd></div>
        <div><dt>Origen</dt><dd className="text-2xl text-marca-texto sm:text-3xl">{fila.origen}</dd></div>
        <div><dt>Importe informado</dt><dd className="text-3xl tracking-tight sm:text-4xl">{formatearImporteInformado(fila.IMPORTE_DEUDA ?? null)}</dd></div>
        <div><dt>Facturas vencidas</dt><dd className="text-2xl sm:text-3xl">{fila.CANT_FACT_VENC ?? SIN_DATO}</dd></div>
        <div><dt>Último vencimiento</dt><dd className="text-2xl sm:text-3xl">{formatearFecha(fila.ULTIMO_VENCIMIENTO ?? null)}</dd></div>
      </dl>
    </header>
    {[...consultados].map(([clave, f]) => <div key={clave} hidden={clave !== `${fila.origen}:${fila.CM}`}>{f.CM && <Facturas cm={f.CM} origen={f.origen} soloPendientes />}</div>)}
    {!fila.CM && <p className="text-sm text-muted-foreground">Sin CM informado para consultar el detalle.</p>}
  </section>
}

export function usePendientesPerfil(id: number | undefined, tipo: 'facturas' | 'convenios') {
  const [revision, setRevision] = useState(0)
  const [resultado, setResultado] = useState<{ revision: number; filas?: Fila[]; sinOrigen?: boolean; origenes?: string[] }>()
  useEffect(() => {
    if (!id) return
    const controlador = new AbortController()
    api.get<{ data: Fila[]; sin_origen: boolean; origenes: string[] }>(`/contribuyentes/${id}/pendientes/${tipo}`, { signal: controlador.signal }).then(
      ({ data, sin_origen, origenes }) => { if (!controlador.signal.aborted) setResultado({ revision, filas: data, sinOrigen: sin_origen, origenes }) },
      () => { if (!controlador.signal.aborted) setResultado({ revision }) },
    )
    return () => controlador.abort()
  }, [id, tipo, revision])
  return { resultado: resultado?.revision === revision ? resultado : undefined, reintentar: () => setRevision(r => r + 1) }
}

export function ConveniosPerfil({ id }: { id: number }) {
  const consulta = usePendientesPerfil(id, 'convenios')
  return <PendientesContribuyente tipo="convenios" consulta={consulta} />
}

export function PendientesContribuyente({ tipo, consulta: { resultado, reintentar } }: { tipo: 'facturas' | 'convenios'; consulta: ReturnType<typeof usePendientesPerfil> }) {
  const facturas = tipo === 'facturas'

  if (!resultado) return <CargandoConsulta icono={facturas ? Receipt : Handshake} mensaje={`Consultando ${tipo} pendientes…`} />
  if (!resultado.filas) return <div className="space-y-3"><p role="alert">No se pudieron consultar {facturas ? 'las facturas' : 'los convenios'} pendientes.</p>
    <Button variant="outline" onClick={reintentar}><ArrowClockwise aria-hidden />Reintentar</Button></div>
  const aviso = resultado.sinOrigen && <p className="text-sm text-muted-foreground">Solo se pueden consultar deudas con origen Geo Tributo o SUCIVE identificado.</p>
  if (!resultado.filas.length) return aviso || <p className="text-sm text-muted-foreground">{facturas ? 'Sin facturas pendientes.' : 'Sin convenios con cuotas vencidas.'}</p>
  if (facturas) return <>{aviso}<FacturasPorPadron filas={resultado.filas} /></>
  return <section className="space-y-5">{aviso}<h3 className="font-heading text-lg font-semibold">Convenios con cuotas vencidas</h3>
    {resultado.filas.map((fila, i) => <dl key={`${fila.origen}:${fila.NUMERO_CONVENIO ?? i}`} aria-label={`Convenio ${fila.NUMERO_CONVENIO ?? SIN_DATO} de ${fila.origen}`} className={grillaResumen}>
      <div><dt>Convenio</dt><dd className="text-2xl sm:text-3xl">{fila.NUMERO_CONVENIO ?? SIN_DATO}</dd></div>
      <div><dt>Origen</dt><dd className="text-2xl text-marca-texto sm:text-3xl">{fila.origen}</dd></div>
      <div><dt>Cuotas vencidas</dt><dd className="text-2xl sm:text-3xl">{fila.CANT_CUOTAS_VENC ?? SIN_DATO}</dd></div>
      <div><dt>Importe pendiente</dt><dd className="text-3xl tracking-tight sm:text-4xl">{formatearImporteInformado(fila.IMPORTE_DEUDA ?? null)}</dd></div>
      <div><dt>Cuotas del convenio</dt><dd className="text-2xl sm:text-3xl">{fila.CANT_CUOTAS_CONVENIOS ?? SIN_DATO}</dd></div>
      <div><dt>Último vencimiento</dt><dd className="text-2xl sm:text-3xl">{formatearFecha(fila.ULTIMO_VENCIMIENTO ?? null)}</dd></div>
    </dl>)}
  </section>
}

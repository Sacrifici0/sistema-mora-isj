import { useEffect, useState } from 'react'
import { ArrowClockwise, Handshake, Receipt } from '@phosphor-icons/react'
import { CargandoConsulta } from '@/shared/ui/CargandoConsulta'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api } from '@/shared/api/http'
import { formatearImporteInformado } from '@/shared/lib/decimal'
import { formatearFecha, SIN_DATO } from '@/shared/lib/formato'
import { Facturas } from '@/features/cartera/components/Facturas'

type Fila = {
  CM?: string; NUMERO_PADRON?: string; NUMERO_CONVENIO?: string; CANT_FACT_VENC?: string
  CANT_CUOTAS_VENC?: string; CANT_CUOTAS_CONVENIOS?: string
  ULTIMO_VENCIMIENTO?: string; IMPORTE_DEUDA?: string
}

function FacturasPorPadron({ filas }: { filas: Fila[] }) {
  const [indice, setIndice] = useState(0)
  const [consultados, setConsultados] = useState(() => new Set(filas[0]?.CM ? [filas[0].CM] : []))
  const fila = filas[indice]
  function seleccionar(valor: string) {
    const i = Number(valor)
    const seleccion = filas[i]
    if (!seleccion) return
    setIndice(i)
    const cm = seleccion.CM
    if (cm) setConsultados(prev => prev.has(cm) ? prev : new Set([...prev, cm]))
  }
  if (!fila) return null
  return <section className="space-y-4">
    <header className="space-y-5 border-b border-border pb-5">
      {filas.length === 1 ? <h3 className="font-heading text-lg font-semibold">Padrón {fila.NUMERO_PADRON ?? SIN_DATO}{fila.CM && <span className="text-sm font-normal text-muted-foreground"> · CM {fila.CM}</span>}</h3> :
        <Select value={String(indice)} onValueChange={seleccionar}>
          <SelectTrigger aria-label="Seleccionar padrón"><SelectValue /></SelectTrigger>
          <SelectContent>{filas.map((f, i) => <SelectItem key={i} value={String(i)}>Padrón {f.NUMERO_PADRON ?? SIN_DATO}{f.CM && ` · CM ${f.CM}`}</SelectItem>)}</SelectContent>
        </Select>}
      <dl className="grid grid-cols-2 items-end gap-x-6 gap-y-4 text-sm tabular-nums sm:flex sm:flex-wrap sm:gap-x-12">
        <div className="col-span-2"><dt className="text-muted-foreground">Importe informado</dt><dd className="mt-1 break-words font-heading text-3xl font-semibold tracking-tight sm:text-4xl">{formatearImporteInformado(fila.IMPORTE_DEUDA ?? null)}</dd></div>
        <div><dt className="text-muted-foreground">Facturas vencidas</dt><dd className="mt-1 text-xl font-medium">{fila.CANT_FACT_VENC ?? SIN_DATO}</dd></div>
        <div><dt className="text-muted-foreground">Último vencimiento</dt><dd className="mt-1 text-xl font-medium">{formatearFecha(fila.ULTIMO_VENCIMIENTO ?? null)}</dd></div>
      </dl>
    </header>
    {[...consultados].map(cm => <div key={cm} hidden={fila.CM !== cm}><Facturas cm={cm} soloPendientes /></div>)}
    {!fila.CM && <p className="text-sm text-muted-foreground">Sin CM informado para consultar el detalle.</p>}
  </section>
}

export function PendientesContribuyente({ id, tipo }: { id: number; tipo: 'facturas' | 'convenios' }) {
  const [revision, setRevision] = useState(0)
  const [resultado, setResultado] = useState<{ revision: number; filas?: Fila[] }>()
  const facturas = tipo === 'facturas'
  useEffect(() => {
    const controlador = new AbortController()
    api.get<{ data: Fila[] }>(`/contribuyentes/${id}/pendientes/${tipo}`, { signal: controlador.signal }).then(
      ({ data }) => { if (!controlador.signal.aborted) setResultado({ revision, filas: data }) },
      () => { if (!controlador.signal.aborted) setResultado({ revision }) },
    )
    return () => controlador.abort()
  }, [id, tipo, revision])

  if (resultado?.revision !== revision) return <CargandoConsulta icono={facturas ? Receipt : Handshake} mensaje={`Consultando ${tipo} pendientes…`} />
  if (!resultado.filas) return <div className="space-y-3"><p role="alert">No se pudieron consultar {facturas ? 'las facturas' : 'los convenios'} pendientes.</p>
    <Button variant="outline" onClick={() => setRevision(r => r + 1)}><ArrowClockwise aria-hidden />Reintentar</Button></div>
  if (!resultado.filas.length) return <p className="text-sm text-muted-foreground">{facturas ? 'Sin facturas pendientes.' : 'Sin convenios con cuotas vencidas.'}</p>
  if (facturas) return <FacturasPorPadron filas={resultado.filas} />
  return <div className="overflow-x-auto"><table className="w-full text-left text-sm tabular-nums">
    <caption className="pb-3 text-left font-semibold">Convenios con cuotas vencidas</caption>
    <thead className="tabla-encabezado"><tr>{['Convenio', 'Cuotas vencidas', 'Cuotas del convenio', 'Último vencimiento', 'Importe pendiente'].map(c => <th key={c} scope="col" className="px-4 py-2 last:text-right">{c}</th>)}</tr></thead>
    <tbody>{resultado.filas.map((fila, i) => <tr key={i} className="border-b border-border [&>td]:px-4 [&>td]:py-2.5">
      <th scope="row" className="px-4 font-medium">{fila.NUMERO_CONVENIO ?? SIN_DATO}</th>
      <td>{fila.CANT_CUOTAS_VENC ?? SIN_DATO}</td>
      <td>{fila.CANT_CUOTAS_CONVENIOS ?? SIN_DATO}</td>
      <td>{formatearFecha(fila.ULTIMO_VENCIMIENTO ?? null)}</td><td className="text-right">{formatearImporteInformado(fila.IMPORTE_DEUDA ?? null)}</td>
    </tr>)}</tbody>
  </table></div>
}

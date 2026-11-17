import { useEffect, useState, type ReactNode } from 'react'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearImporteInformado } from '@/shared/lib/decimal'
import { formatearEntero, formatearFecha, formatearFechaHora, SIN_DATO } from '@/shared/lib/formato'
import { obtenerComparacion } from '../api/seguimiento'
import type { Comparacion, ConfirmacionCorte, Indicadores, Movimiento } from '../types/seguimiento'
import { porcentaje } from '../cortes'
import { BarrasPorcentaje, ColumnasAgrupadas } from './Graficos'

const MOVIMIENTOS: { clave: Movimiento; etiqueta: string }[] = [
  { clave: 'bajo', etiqueta: 'Bajó' },
  { clave: 'subio', etiqueta: 'Subió' },
  { clave: 'sin_cambios', etiqueta: 'Sin cambios' },
  { clave: 'dejo_de_observarse', etiqueta: 'Dejó de observarse' },
  { clave: 'reaparecio', etiqueta: 'Reapareció' },
  { clave: 'sin_dato', etiqueta: 'Sin dato' },
]
const etiquetaMovimiento = (clave: Movimiento) => MOVIMIENTOS.find(m => m.clave === clave)?.etiqueta ?? clave

const SEGMENTOS: { nivel: number | null; etiqueta: string }[] = [
  { nivel: 1, etiqueta: 'Temprana' },
  { nivel: 2, etiqueta: 'Inicial' },
  { nivel: 3, etiqueta: 'Tardía' },
  { nivel: null, etiqueta: 'Sin segmento único' },
]
const etiquetaSegmento = (nivel: number | null) => SEGMENTOS.find(s => s.nivel === nivel)?.etiqueta ?? SIN_DATO

const TODOS = 'todos'
/** Superficie común de los bloques: un solo fondo, sin cajas internas. */
const PANEL = 'border-y border-border bg-card px-4 py-5'
const celda = 'px-2.5 py-2 tabular-nums'
const encabezado = 'whitespace-nowrap px-2.5 py-2 text-left text-xs font-medium text-muted-foreground'

function Bloque({ titulo, children }: { titulo: string; children: ReactNode }) {
  return (
    <section className="space-y-3">
      <h2 className="text-sm font-semibold">{titulo}</h2>
      {children}
    </section>
  )
}

function Tabla({ children, minimo = '32rem' }: { children: ReactNode; minimo?: string }) {
  return (
    <div className="overflow-x-auto border-y border-border bg-card">
      <table className="w-full border-collapse text-sm" style={{ minWidth: minimo }}>{children}</table>
    </div>
  )
}

const cantidad = (valor: number, singular: string, plural: string) => `${formatearEntero(valor)} ${valor === 1 ? singular : plural}`

function Cifra({ etiqueta, valor }: { etiqueta: string; valor: string }) {
  return (
    <div className="space-y-1">
      <dt className="text-xs text-muted-foreground">{etiqueta}</dt>
      <dd className="text-xl font-semibold tracking-tight tabular-nums">{valor}</dd>
    </div>
  )
}

function ResumenIndicadores({ datos, a, b }: { datos: Comparacion; a: Indicadores; b: Indicadores }) {
  const segmentos = (i: Indicadores) => [i.segmentos.temprana, i.segmentos.inicial, i.segmentos.tardia, i.segmentos.sin_segmento]
  return (
    <div className={`space-y-8 ${PANEL}`}>
      <dl className="grid gap-x-10 gap-y-4 sm:grid-cols-3">
        <Cifra etiqueta={`Deuda informada al ${formatearFecha(datos.desde.fecha_corte)}`} valor={formatearImporteInformado(a.deuda_informada)} />
        <Cifra etiqueta={`Deuda informada al ${formatearFecha(datos.hasta.fecha_corte)}`} valor={formatearImporteInformado(b.deuda_informada)} />
        <Cifra etiqueta="Diferencia (no consolidada)" valor={formatearImporteInformado(datos.diferencia_deuda)} />
      </dl>
      <dl className="grid gap-x-10 gap-y-4 sm:grid-cols-2">
        <Cifra etiqueta="Pagadas por confirmación manual (inicial → final)" valor={`${formatearEntero(a.pagos_confirmados)} → ${formatearEntero(b.pagos_confirmados)}`} />
        <Cifra etiqueta="Con revisión abierta (inicial → final)" valor={`${formatearEntero(a.en_revision)} → ${formatearEntero(b.en_revision)}`} />
      </dl>
      <ColumnasAgrupadas
        titulo="Padrones por segmento de mora"
        categorias={SEGMENTOS.map(s => s.etiqueta)}
        series={[
          { etiqueta: `Corte del ${formatearFecha(datos.desde.fecha_corte)}`, color: 'bg-muted-foreground/50', valores: segmentos(a) },
          { etiqueta: `Corte del ${formatearFecha(datos.hasta.fecha_corte)}`, color: 'bg-marca', valores: segmentos(b) },
        ]}
      />
    </div>
  )
}

function Movimientos({ movimientos }: { movimientos: Comparacion['movimientos'] }) {
  return (
    <div className={PANEL}>
      <ColumnasAgrupadas
        titulo="Padrones según cómo cambió su deuda"
        categorias={MOVIMIENTOS.map(m => m.etiqueta)}
        series={[
          { etiqueta: 'Con gestiones', color: 'bg-marca', valores: MOVIMIENTOS.map(m => movimientos.gestionados[m.clave]) },
          { etiqueta: 'Sin gestiones', color: 'bg-muted-foreground/50', valores: MOVIMIENTOS.map(m => movimientos.no_gestionados[m.clave]) },
        ]}
      />
    </div>
  )
}

function Efectividad({ datos }: { datos: Comparacion }) {
  if (datos.efectividad.length === 0) return <p className="text-sm text-muted-foreground">No hubo gestiones sobre padrones de la muestra en el período.</p>

  const sin = datos.movimientos.no_gestionados
  const totalSin = Object.values(sin).reduce((suma, v) => suma + v, 0)
  const filas: Parameters<typeof BarrasPorcentaje>[0]['filas'] = datos.efectividad.map(t => ({
    etiqueta: t.nombre,
    porcentaje: porcentaje(t.bajo, t.padrones),
    detalle: `${cantidad(t.padrones, 'padrón', 'padrones')}: ${formatearEntero(t.bajo)} bajaron y ${formatearEntero(t.subio)} subieron. Variación de la deuda: ${formatearImporteInformado(t.variacion_deuda)}.`,
  }))
  if (totalSin > 0) {
    filas.push({ etiqueta: 'Sin gestiones', porcentaje: porcentaje(sin.bajo, totalSin), detalle: `${cantidad(totalSin, 'padrón', 'padrones')}: ${formatearEntero(sin.bajo)} bajaron y ${formatearEntero(sin.subio)} subieron.`, referencia: true })
  }

  return (
    <div className="space-y-3">
      <p className="text-xs text-muted-foreground">
        Porcentaje de padrones gestionados con cada tipo de acción cuya deuda bajó. «Sin gestiones» sirve de referencia. Un padrón con varios tipos cuenta en cada uno, y el resultado no prueba que la acción haya causado la baja.
      </p>
      <div className={PANEL}><BarrasPorcentaje filas={filas} /></div>
    </div>
  )
}

function SituacionCorte({ estado, revision, observacion, confirmacion }: { estado: string | null; revision: boolean | null; observacion: string; confirmacion: ConfirmacionCorte | null }) {
  if (confirmacion) return <div className="space-y-1">
    <p className="font-medium text-exito-texto">Pagada — confirmación manual</p>
    <p className="text-xs text-muted-foreground">{confirmacion.usuario_nombre} · {formatearFechaHora(confirmacion.confirmada_en)}</p>
    <details className="text-xs"><summary className="cursor-pointer">Ver decisión</summary><p>{confirmacion.observaciones}</p><p>Evidencia: observación de cobro n.º {confirmacion.observacion_cobro_id}.</p></details>
  </div>
  const texto = revision ? (observacion === 'no_observada' ? 'Ausente — pendiente de revisión' : 'Reaparecida — en revisión')
    : estado === 'pagada' ? 'Pagada — sin confirmación registrada'
      : observacion === 'no_observada' ? 'Ausente en pendientes'
        : observacion === 'observada' ? 'Presente en pendientes' : 'Sin referencia institucional';
  return <div><p>{texto}</p>{revision === null && <p className="text-xs text-muted-foreground">Corte anterior al registro de decisiones de pago.</p>}</div>
}

function Detalle({ detalle, movimiento, onMovimiento, onPagina }: { detalle: Comparacion['detalle']; movimiento?: Movimiento; onMovimiento: (valor?: Movimiento) => void; onPagina: (pagina: number) => void }) {
  const { puede } = useAuth()
  return (
    <div className="space-y-2">
      <div className="max-w-xs space-y-1.5">
        <Label htmlFor="filtro-movimiento">Filtrar por movimiento</Label>
        <Select value={movimiento ?? TODOS} onValueChange={valor => onMovimiento(valor === TODOS ? undefined : valor as Movimiento)}>
          <SelectTrigger id="filtro-movimiento" className="w-full"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value={TODOS}>Todos</SelectItem>
            {MOVIMIENTOS.map(m => <SelectItem key={m.clave} value={m.clave}>{m.etiqueta}</SelectItem>)}
          </SelectContent>
        </Select>
      </div>
      <Tabla minimo="56rem">
        <thead>
          <tr className="border-b border-border">
            {['CM', 'Contribuyente', 'Movimiento en pendientes', 'Situación inicial', 'Situación final', 'Importe inicial informado', 'Importe final informado', 'Días de mora', 'Segmento'].map(titulo =>
              <th key={titulo} scope="col" className={encabezado}>{titulo}</th>)}
          </tr>
        </thead>
        <tbody>
          {detalle.data.length === 0 && (
            <tr><td colSpan={9} className="px-3 py-8 text-center text-muted-foreground">No hay padrones con este movimiento.</td></tr>
          )}
          {detalle.data.map(fila => (
            <tr key={fila.padron_id} className="border-b border-border last:border-b-0">
              <td className="px-2.5 py-2 font-mono text-xs">{fila.cm}</td>
              <td className="px-2.5 py-2">
                {fila.contribuyente_id !== null && puede('ver_cartera')
                  ? <Link className="underline-offset-2 hover:underline" to={`/contribuyentes/${fila.contribuyente_id}`}>{fila.contribuyente ?? SIN_DATO}</Link>
                  : fila.contribuyente ?? 'Persona pendiente de vinculación'}
              </td>
              <td className="whitespace-nowrap px-2.5 py-2">{etiquetaMovimiento(fila.movimiento)}</td>
              <td className="min-w-52 px-2.5 py-2"><SituacionCorte estado={fila.estado_deuda_desde} revision={fila.revision_desde} observacion={fila.estado_desde} confirmacion={fila.confirmacion_desde} /></td>
              <td className="min-w-52 px-2.5 py-2"><SituacionCorte estado={fila.estado_deuda_hasta} revision={fila.revision_hasta} observacion={fila.estado_hasta} confirmacion={fila.confirmacion_hasta} /></td>
              <td className={celda}>{formatearImporteInformado(fila.importe_desde)}</td>
              <td className={celda}>{formatearImporteInformado(fila.importe_hasta)}</td>
              <td className={celda}>{fila.dias_desde ?? SIN_DATO} a {fila.dias_hasta ?? SIN_DATO}</td>
              <td className="px-2.5 py-2">{etiquetaSegmento(fila.nivel_desde)} a {etiquetaSegmento(fila.nivel_hasta)}</td>
            </tr>
          ))}
        </tbody>
      </Tabla>
      {detalle.total > 0 && (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
          <span className="tabular-nums">{formatearEntero(detalle.from ?? 0)} a {formatearEntero(detalle.to ?? 0)} de {formatearEntero(detalle.total)} padrones</span>
          <nav aria-label="Paginación del detalle" className="flex items-center gap-1">
            <Button size="sm" variant="ghost" className="h-8 rounded-sm" disabled={detalle.current_page <= 1} onClick={() => onPagina(detalle.current_page - 1)}>Anterior</Button>
            <span className="px-2 tabular-nums">Página {detalle.current_page} de {detalle.last_page}</span>
            <Button size="sm" variant="ghost" className="h-8 rounded-sm" disabled={detalle.current_page >= detalle.last_page} onClick={() => onPagina(detalle.current_page + 1)}>Siguiente</Button>
          </nav>
        </div>
      )}
    </div>
  )
}

export function ComparacionPanel({ muestra, desde, hasta }: { muestra: number; desde: number; hasta: number }) {
  const [datos, setDatos] = useState<Comparacion | null>(null)
  const [error, setError] = useState<string>()
  const [pagina, setPagina] = useState(1)
  const [movimiento, setMovimiento] = useState<Movimiento>()

  useEffect(() => {
    let vigente = true
    setError(undefined)
    obtenerComparacion(muestra, desde, hasta, pagina, movimiento).then(
      respuesta => { if (vigente) setDatos(respuesta) },
      (e: unknown) => { if (vigente) setError(e instanceof Error ? e.message : 'No se pudo cargar la comparación.') },
    )
    return () => { vigente = false }
  }, [muestra, desde, hasta, pagina, movimiento])

  if (error) return <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>
  if (!datos) return <div role="status" aria-label="Cargando comparación" className="space-y-2"><Skeleton className="h-4 w-48" /><Skeleton className="h-32 w-full" /></div>

  const { indicadores: a } = datos.desde
  const { indicadores: b } = datos.hasta

  return (
    <div className="space-y-10">
      {datos.avisos.map(aviso => (
        <p key={aviso} role="status" className="border-l-2 border-marca bg-secondary/60 px-3 py-2 text-sm">{aviso}</p>
      ))}

      {a && b && (
        <Bloque titulo="Indicadores">
          <ResumenIndicadores datos={datos} a={a} b={b} />
        </Bloque>
      )}

      <Bloque titulo="Movimiento en pendientes institucionales">
        <Movimientos movimientos={datos.movimientos} />
      </Bloque>

      <Bloque titulo="Efectividad de las acciones">
        <Efectividad datos={datos} />
      </Bloque>

      <Bloque titulo="Detalle por padrón">
        <Detalle
          detalle={datos.detalle}
          movimiento={movimiento}
          onMovimiento={valor => { setMovimiento(valor); setPagina(1) }}
          onPagina={setPagina}
        />
      </Bloque>
    </div>
  )
}

import { useEffect, useEffectEvent, useRef, useState, type FormEvent, type ReactNode } from 'react'
import { CaretDown, Funnel, FunnelX, MagnifyingGlass } from '@phosphor-icons/react'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'
import { formatearEntero } from '@/shared/lib/formato'

/** Patrón de listados: una fila de controles con su nombre adentro, arriba de la caja de resultados. */
export function BarraFiltros({ children }: { children: ReactNode }) {
  return <div className="flex flex-wrap items-center gap-2">{children}</div>
}

/** Enter aplica la búsqueda; el nombre «Buscar» queda dentro del campo y le da su etiqueta accesible. */
export function CampoBusqueda({ valor, onCambiar, onBuscar, ayuda, maxLength, consultaAplicada }: {
  valor: string
  onCambiar: (valor: string) => void
  onBuscar: (valor: string) => void
  /** Qué se puede buscar; se anuncia junto a «Buscar» sin ocupar el campo. */
  ayuda: string
  maxLength?: number
  /** En búsquedas automáticas, es el texto que ya filtra los resultados. */
  consultaAplicada?: string
}) {
  const automatica = consultaAplicada !== undefined
  const temporizador = useRef<number | undefined>(undefined)
  const buscarTrasPausa = useEffectEvent((q: string) => onBuscar(q))
  useEffect(() => {
    const q = valor.trim()
    if (consultaAplicada === undefined || q === consultaAplicada || !q) return
    temporizador.current = window.setTimeout(() => buscarTrasPausa(q), 400)
    return () => window.clearTimeout(temporizador.current)
  }, [valor, consultaAplicada])

  function enviar(evento: FormEvent) {
    evento.preventDefault()
    window.clearTimeout(temporizador.current)
    if (valor.trim() !== consultaAplicada) onBuscar(valor.trim())
  }
  return (
    <form className="min-w-64 flex-1" onSubmit={enviar} role="search">
      <label className="flex h-10 items-center gap-2 rounded-lg border-[1.5px] border-border-strong bg-background px-3 text-sm focus-within:ring-2 focus-within:ring-ring">
        <MagnifyingGlass className="size-4 shrink-0 text-muted-foreground" aria-hidden />
        <span className={automatica ? 'sr-only' : 'shrink-0 font-semibold'}>Buscar<span className="sr-only"> por {ayuda}</span></span>
        <Input
          type="search"
          placeholder={automatica ? 'Buscar' : undefined}
          value={valor}
          onChange={(e) => {
            onCambiar(e.target.value)
            if (consultaAplicada && !e.target.value.trim()) onBuscar('')
          }}
          maxLength={maxLength}
          className="h-full border-0 bg-transparent px-0 text-sm shadow-none focus:placeholder:text-transparent focus-visible:ring-0"
        />
      </label>
    </form>
  )
}

export type OpcionFiltro = { valor: string; texto: string }

/** Selector con su nombre adentro: se anuncia como «Responsable, Todos». Con `todos`, el valor vacío es «sin filtro». */
export function FiltroSelect({ etiqueta, valor, opciones, onCambiar, todos = 'Todos', alinear }: {
  etiqueta: string
  valor: string
  opciones: OpcionFiltro[]
  onCambiar: (valor: string) => void
  todos?: string | null
  alinear?: 'start' | 'end'
}) {
  return (
    <Select value={valor || (todos ? '__todos' : valor)} onValueChange={(v) => onCambiar(v === '__todos' ? '' : v)}>
      <SelectTrigger className="h-10 w-auto min-w-44 justify-start gap-2 rounded-lg border-[1.5px] px-3">
        <span className="font-semibold">{etiqueta}</span>
        <span className="flex-1 text-left"><SelectValue /></span>
      </SelectTrigger>
      <SelectContent align={alinear}>
        {todos && <SelectItem value="__todos">{todos}</SelectItem>}
        {opciones.map((o) => <SelectItem key={o.valor} value={o.valor}>{o.texto}</SelectItem>)}
      </SelectContent>
    </Select>
  )
}

/** Caja de resultados: cabecera con pestañas o título a la izquierda y la frase de estado a la derecha. */
export function CajaResultados({ etiqueta, izquierda, estado, children, className }: {
  etiqueta: string
  izquierda?: ReactNode
  estado?: ReactNode
  children: ReactNode
  className?: string
}) {
  return (
    // El margen de la primera y la última columna de las tablas está en globals.css: coincide con el px-3.5 de esta cabecera.
    <section aria-label={etiqueta} className={cn('border-y border-border bg-card', className)}>
      {(izquierda || estado) && (
        <div className="flex min-h-11 flex-wrap items-center justify-between gap-x-6 gap-y-2 border-b border-border bg-muted/50 px-3.5">
          {izquierda ?? <span />}
          {estado}
        </div>
      )}
      {children}
    </section>
  )
}

/** Frase de resultados que el lector de pantalla anuncia sola: «Mostrando 12 gestiones con …. Limpiar filtros». */
export function EstadoResultados({ cargando, total, singular, plural, aplicados = [], onLimpiar }: {
  cargando: boolean
  total?: number
  singular: string
  plural: string
  aplicados?: string[]
  onLimpiar?: () => void
}) {
  return (
    <p role="status" className="py-2 text-sm">
      {cargando || total === undefined ? `Cargando ${plural}…` : <>
        Mostrando <strong className="tabular-nums">{formatearEntero(total)} {total === 1 ? singular : plural}</strong>
        {aplicados.length > 0 && <> con {aplicados.join(', ')}</>}.
        {aplicados.length > 0 && onLimpiar && <Button variant="link" className="h-auto px-1.5 py-0" onClick={onLimpiar}><FunnelX aria-hidden />Limpiar filtros</Button>}
      </>}
    </p>
  )
}

/** Sin resultados: dice por qué y ofrece volver a la lista completa. */
export function SinResultados({ mensaje, ayuda, onLimpiar }: { mensaje: string; ayuda?: string; onLimpiar?: () => void }) {
  return (
    <div className="px-4 py-12 text-center">
      <p className="font-medium">{mensaje}</p>
      {ayuda && <p className="mt-1 text-sm text-muted-foreground">{ayuda}</p>}
      {onLimpiar && <Button variant="outline" className="mt-4" onClick={onLimpiar}><FunnelX aria-hidden />Limpiar filtros</Button>}
    </div>
  )
}

/** Menú «Más filtros»: mismos controles que la barra, alineado a su borde derecho. */
export function MasFiltros({ activos, onLimpiar, children }: { activos: number; onLimpiar: () => void; children: ReactNode }) {
  const [abierto, setAbierto] = useState(false)
  return (
    <Popover open={abierto} onOpenChange={setAbierto}>
      <PopoverTrigger asChild>
        <Button variant="outline" className="h-10 gap-1.5 rounded-lg border-[1.5px] font-semibold" aria-label={activos === 0 ? 'Más filtros' : activos === 1 ? 'Más filtros, 1 activo' : `Más filtros, ${activos} activos`}>
          <Funnel aria-hidden />
          Más filtros
          {activos > 0 && <span className="rounded-full bg-primary px-2 text-xs tabular-nums text-primary-foreground">{activos}</span>}
          <CaretDown className={cn('transition-transform motion-reduce:transition-none', abierto && 'rotate-180')} aria-hidden />
        </Button>
      </PopoverTrigger>
      <PopoverContent align="end" sideOffset={6} className="max-h-[75svh] w-[22rem] max-w-[calc(100vw-2rem)] overflow-y-auto rounded-lg p-0">
        <div className="grid gap-4 p-4">{children}</div>
        <div className="flex justify-end border-t border-border px-4 py-3">
          <Button variant="ghost" disabled={activos === 0} onClick={onLimpiar}>
            <FunnelX aria-hidden />
            Limpiar filtros
          </Button>
        </div>
      </PopoverContent>
    </Popover>
  )
}

/** Campo del menú «Más filtros»: etiqueta arriba y control a todo el ancho. */
export function CampoFiltro({ id, etiqueta, children }: { id: string; etiqueta: string; children: ReactNode }) {
  return (
    <div className="grid gap-1.5">
      <label htmlFor={id} className="text-sm font-semibold">{etiqueta}</label>
      {children}
    </div>
  )
}

/** Selector a todo el ancho para el menú «Más filtros»; el valor vacío es «Todos». */
export function SelectFiltro({ id, valor, opciones, onCambiar, todos = 'Todos' }: { id: string; valor: string; opciones: OpcionFiltro[]; onCambiar: (valor: string) => void; todos?: string }) {
  return (
    <Select value={valor || '__todos'} onValueChange={(v) => onCambiar(v === '__todos' ? '' : v)}>
      <SelectTrigger id={id} className="h-10 w-full rounded-lg border-[1.5px] px-3"><SelectValue /></SelectTrigger>
      <SelectContent>
        <SelectItem value="__todos">{todos}</SelectItem>
        {opciones.map((o) => <SelectItem key={o.valor} value={o.valor}>{o.texto}</SelectItem>)}
      </SelectContent>
    </Select>
  )
}

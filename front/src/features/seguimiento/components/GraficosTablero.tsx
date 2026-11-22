import { useLayoutEffect, useRef, useState } from 'react'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'

const compacto = new Intl.NumberFormat('es-UY', { notation: 'compact', maximumFractionDigits: 1 })
const importeCompacto = (valor: number) => `$ ${compacto.format(valor)}`

/** Colores por dirección del cambio: bajar la deuda es bueno, subir es alerta. */
const COLOR_BAJO = 'var(--exito)'
const COLOR_SUBIO = 'var(--peligro)'
const COLOR_IGUAL = 'var(--border-strong)'

/** Ancho real del contenedor: los gráficos se dibujan en píxeles y el texto conserva su tamaño. */
function useAncho(minimo: number) {
  const ref = useRef<HTMLDivElement>(null)
  const [ancho, setAncho] = useState(800)
  useLayoutEffect(() => {
    const el = ref.current
    if (!el) return
    const observador = new ResizeObserver(([entrada]) => { if (entrada) setAncho(Math.max(minimo, entrada.contentRect.width)) })
    observador.observe(el)
    return () => observador.disconnect()
  }, [minimo])
  return [ref, ancho] as const
}

export type FilaMancuerna = { id: number; nombre: string; antes: number | null; despues: number | null }

/** Antes y después de cada padrón: punto gris antes, punto de color después y la distancia entre ambos. */
export function Mancuernas({ filas }: { filas: FilaMancuerna[] }) {
  const [ref, ancho] = useAncho(560)
  const [activa, setActiva] = useState<number | null>(null)
  // Márgenes al ancho del texto: CM a la izquierda (monoespaciado, largo fijo) y variación a la derecha.
  const izquierda = 104
  const derecha = 84
  const alto = 28
  const arriba = 28
  const total = arriba + filas.length * alto + 8
  const maximo = Math.max(1, ...filas.flatMap(f => [f.antes ?? 0, f.despues ?? 0]))
  // Escala con marcas redondas: 1, 2 o 5 por potencia de diez.
  const potencia = 10 ** Math.floor(Math.log10(maximo / 4))
  const paso = [1, 2, 5, 10].map(m => m * potencia).find(p => maximo / p <= 6) ?? potencia * 10
  const tope = Math.ceil(maximo / paso) * paso
  const marcas = Array.from({ length: Math.round(tope / paso) + 1 }, (_, i) => i * paso)
  const x = (valor: number) => izquierda + (ancho - izquierda - derecha) * (valor / tope)
  const fila = activa === null ? undefined : filas[activa]

  return (
    <div ref={ref} className="relative">
      <svg width={ancho} height={total} className="block" role="img" aria-label="Deuda por padrón antes y después. El detalle está en la pantalla de la muestra.">
        {marcas.map(m => (
          <g key={m}>
            <line x1={x(m)} x2={x(m)} y1={arriba - 8} y2={total} stroke="var(--border)" />
            <text x={x(m)} y={arriba - 14} textAnchor="middle" className="fill-muted-foreground text-[11px] tabular-nums">{importeCompacto(m)}</text>
          </g>
        ))}
        {filas.map((f, i) => {
          const y = arriba + i * alto + alto / 2
          const variacion = f.antes !== null && f.despues !== null ? f.despues - f.antes : null
          const color = variacion === null || variacion === 0 ? COLOR_IGUAL : variacion < 0 ? COLOR_BAJO : COLOR_SUBIO
          return (
            <g key={f.id} onPointerEnter={() => setActiva(i)} onPointerLeave={() => setActiva(null)} opacity={activa === null || activa === i ? 1 : 0.45}>
              <rect x={0} y={y - alto / 2} width={ancho} height={alto} fill={activa === i ? 'var(--secondary)' : 'transparent'} />
              <text x={0} y={y} dy="0.32em" textAnchor="start" className="fill-foreground font-mono text-[12px]">{f.nombre}</text>
              {f.antes !== null && f.despues !== null && <line x1={x(f.antes)} x2={x(f.despues)} y1={y} y2={y} stroke={color} strokeWidth={2} />}
              {f.antes !== null && <circle cx={x(f.antes)} cy={y} r={4.5} fill={COLOR_IGUAL} stroke="var(--background)" strokeWidth={2} />}
              {f.despues !== null && <circle cx={x(f.despues)} cy={y} r={5} fill={color} stroke="var(--background)" strokeWidth={2} />}
              <text x={ancho - 2} y={y} dy="0.32em" textAnchor="end" className="fill-foreground text-[12px] font-semibold tabular-nums">
                {variacion === null ? 'Sin dato' : variacion === 0 ? 'Sin cambios' : `${variacion < 0 ? '−' : '+'}${importeCompacto(Math.abs(variacion))}`}
              </text>
            </g>
          )
        })}
      </svg>
      {fila && activa !== null && (
        <div role="status" className="pointer-events-none absolute z-10 rounded-md border border-border bg-popover px-3 py-2 text-xs shadow-md" style={{ left: izquierda + 8, top: arriba + (activa + 1) * alto + 4 }}>
          <p className="font-semibold">{fila.nombre}</p>
          <p className="tabular-nums">Antes {fila.antes === null ? 'sin dato' : formatearImporte(fila.antes.toFixed(2))}</p>
          <p className="tabular-nums">Después {fila.despues === null ? 'sin dato' : formatearImporte(fila.despues.toFixed(2))}</p>
        </div>
      )}
    </div>
  )
}

export type Grupo = { nombre: string; bajo: number; igual: number; subio: number }

/** Grupo con gestión contra grupo sin gestión: barra 100 % apilada con 2 px de separación entre tramos. */
export function BarrasGrupos({ grupos }: { grupos: Grupo[] }) {
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-[9rem_minmax(0,1fr)_5rem] items-center gap-x-4 gap-y-3 text-sm">
        {grupos.map(g => {
          const total = g.bajo + g.igual + g.subio
          const tramo = (n: number, color: string) => n > 0 && (
            <span className="flex h-full items-center justify-center text-xs font-semibold text-white first:rounded-l last:rounded-r" style={{ width: `${n / total * 100}%`, background: color }}>{n}</span>
          )
          return [
            <span key={`${g.nombre}-n`}>{g.nombre}<span className="block text-xs text-muted-foreground">{total} padrones</span></span>,
            total > 0
              ? <div key={`${g.nombre}-b`} role="img" aria-label={`${g.nombre}: ${g.bajo} bajaron, ${g.igual} sin cambios, ${g.subio} subieron`} className="flex h-6 gap-0.5">{tramo(g.bajo, COLOR_BAJO)}{tramo(g.igual, COLOR_IGUAL)}{tramo(g.subio, COLOR_SUBIO)}</div>
              : <span key={`${g.nombre}-b`} className="text-muted-foreground">Sin padrones</span>,
            <span key={`${g.nombre}-p`} className="text-right font-semibold tabular-nums">{total > 0 ? `${Math.round(g.bajo / total * 100)} % bajó` : ''}</span>,
          ]
        })}
      </div>
      <ul className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
        <li className="flex items-center gap-1.5"><span aria-hidden className="size-2.5 rounded-sm" style={{ background: COLOR_BAJO }} />Bajó la deuda</li>
        <li className="flex items-center gap-1.5"><span aria-hidden className="size-2.5 rounded-sm" style={{ background: COLOR_IGUAL }} />Sin cambios</li>
        <li className="flex items-center gap-1.5"><span aria-hidden className="size-2.5 rounded-sm" style={{ background: COLOR_SUBIO }} />Subió la deuda</li>
      </ul>
    </div>
  )
}

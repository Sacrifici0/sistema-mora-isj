import { useLayoutEffect, useRef, useState } from 'react'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import type { Movimiento } from '../types/seguimiento'

const compacto = new Intl.NumberFormat('es-UY', {
  notation: 'compact',
  maximumFractionDigits: 1,
})

const importeCompacto = (valor: number) =>
  `$ ${compacto.format(valor)}`

/** Colores según el movimiento de la deuda. */
const COLOR_BAJO = 'var(--exito)'
const COLOR_SUBIO = 'var(--peligro)'
const COLOR_IGUAL = 'var(--border-strong)'
const COLOR_NO_OBSERVADO = '#d5a044'
const COLOR_REAPARECIO = '#648bc5'
const COLOR_SIN_DATO = '#a5a5a5'

/** Ancho real del contenedor del gráfico. */
function useAncho(minimo: number) {
  const ref = useRef<HTMLDivElement>(null)
  const [ancho, setAncho] = useState(800)

  useLayoutEffect(() => {
    const el = ref.current

    if (!el) return

    const observador = new ResizeObserver(([entrada]) => {
      if (entrada) {
        setAncho(
          Math.max(minimo, entrada.contentRect.width)
        )
      }
    })

    observador.observe(el)

    return () => observador.disconnect()
  }, [minimo])

  return [ref, ancho] as const
}

export type FilaMancuerna = {
  id: number
  nombre: string
  antes: number | null
  despues: number | null
  movimiento: Movimiento
}

/** Comparación de deuda antes y después por padrón. */
export function Mancuernas({
  filas,
}: {
  filas: FilaMancuerna[]
}) {
  const [ref, ancho] = useAncho(560)
  const [activa, setActiva] = useState<number | null>(null)

  const izquierda = 104
  const derecha = 145
  const alto = 28
  const arriba = 28
  const total = arriba + filas.length * alto + 8

  const maximo = Math.max(
    1,
    ...filas.flatMap(f => [
      f.antes ?? 0,
      f.despues ?? 0,
    ])
  )

  // Escala con marcas redondas.
  const potencia = 10 ** Math.floor(
    Math.log10(maximo / 4)
  )

  const paso = [1, 2, 5, 10]
    .map(m => m * potencia)
    .find(p => maximo / p <= 6)
    ?? potencia * 10

  const tope = Math.ceil(maximo / paso) * paso

  const marcas = Array.from(
    { length: Math.round(tope / paso) + 1 },
    (_, i) => i * paso
  )

  const x = (valor: number) =>
    izquierda
    + (ancho - izquierda - derecha) * (valor / tope)

  const fila =
    activa === null ? undefined : filas[activa]

  return (
    <div ref={ref} className="relative">
      <svg
        width={ancho}
        height={total}
        className="block"
        role="img"
        aria-label="Deuda por padrón antes y después."
      >
        {marcas.map(m => (
          <g key={m}>
            <line
              x1={x(m)}
              x2={x(m)}
              y1={arriba - 8}
              y2={total}
              stroke="var(--border)"
            />

            <text
              x={x(m)}
              y={arriba - 14}
              textAnchor="middle"
              className="fill-muted-foreground text-[11px] tabular-nums"
            >
              {importeCompacto(m)}
            </text>
          </g>
        ))}

        {filas.map((f, i) => {
          const y = arriba + i * alto + alto / 2

          const comparable = [
            'bajo',
            'subio',
            'sin_cambios',
          ].includes(f.movimiento)

          const variacion =
            comparable
            && f.antes !== null
            && f.despues !== null
              ? f.despues - f.antes
              : null

          const color =
            f.movimiento === 'bajo'
              ? COLOR_BAJO
            : f.movimiento === 'subio'
              ? COLOR_SUBIO
            : f.movimiento === 'dejo_de_observarse'
              ? COLOR_NO_OBSERVADO
            : f.movimiento === 'reaparecio'
              ? COLOR_REAPARECIO
            : f.movimiento === 'sin_dato'
              ? COLOR_SIN_DATO
            : COLOR_IGUAL

          const etiqueta =
            f.movimiento === 'dejo_de_observarse'
              ? 'No observado'
            : f.movimiento === 'reaparecio'
              ? 'Reapareció'
            : variacion === null
              ? 'Sin dato'
            : f.movimiento === 'sin_cambios'
              ? 'Sin cambios'
            : `${variacion < 0 ? '−' : '+'}${importeCompacto(Math.abs(variacion))}`

          return (
            <g
              key={f.id}
              onPointerEnter={() => setActiva(i)}
              onPointerLeave={() => setActiva(null)}
              opacity={
                activa === null || activa === i
                  ? 1
                  : 0.45
              }
            >
              <rect
                x={0}
                y={y - alto / 2}
                width={ancho}
                height={alto}
                fill={
                  activa === i
                    ? 'var(--secondary)'
                    : 'transparent'
                }
              />

              <text
                x={0}
                y={y}
                dy="0.32em"
                textAnchor="start"
                className="fill-foreground font-mono text-[12px]"
              >
                {f.nombre}
              </text>

              {comparable
                && f.antes !== null
                && f.despues !== null
                && (
                  <line
                    x1={x(f.antes)}
                    x2={x(f.despues)}
                    y1={y}
                    y2={y}
                    stroke={color}
                    strokeWidth={2}
                  />
                )}

              {f.antes !== null && (
                <circle
                  cx={x(f.antes)}
                  cy={y}
                  r={4.5}
                  fill={COLOR_IGUAL}
                  stroke="var(--background)"
                  strokeWidth={2}
                />
              )}

              {f.despues !== null && (
                <circle
                  cx={x(f.despues)}
                  cy={y}
                  r={5}
                  fill={color}
                  stroke="var(--background)"
                  strokeWidth={2}
                />
              )}

              <text
                x={ancho - 2}
                y={y}
                dy="0.32em"
                textAnchor="end"
                className="fill-foreground text-[12px] font-semibold tabular-nums"
              >
                {etiqueta}
              </text>
            </g>
          )
        })}
      </svg>

      {fila && activa !== null && (
        <div
          role="status"
          className="pointer-events-none absolute z-10 rounded-md border border-border bg-popover px-3 py-2 text-xs shadow-md"
          style={{
            left: izquierda + 8,
            top: arriba + (activa + 1) * alto + 4,
          }}
        >
          <p className="font-semibold">
            {fila.nombre}
          </p>

          <p className="tabular-nums">
            Antes{' '}
            {fila.antes === null
              ? 'sin dato'
              : formatearImporte(fila.antes.toFixed(2))}
          </p>

          <p className="tabular-nums">
            Después{' '}
            {fila.despues === null
              ? 'sin dato'
              : formatearImporte(fila.despues.toFixed(2))}
          </p>
        </div>
      )}
    </div>
  )
}

export type Grupo = {
  nombre: string
  bajo: number
  igual: number
  subio: number
  noObservado: number
  reaparecio: number
  sinDato: number
}

/** Comparación entre padrones con gestión y sin gestión. */
export function BarrasGrupos({
  grupos,
}: {
  grupos: Grupo[]
}) {
  const categorias = [
    {
      clave: 'bajo',
      texto: 'Bajó la deuda',
      color: COLOR_BAJO,
    },
    {
      clave: 'igual',
      texto: 'Sin cambios',
      color: COLOR_IGUAL,
    },
    {
      clave: 'subio',
      texto: 'Subió la deuda',
      color: COLOR_SUBIO,
    },
    {
      clave: 'noObservado',
      texto: 'No observado',
      color: COLOR_NO_OBSERVADO,
    },
    {
      clave: 'reaparecio',
      texto: 'Reapareció',
      color: COLOR_REAPARECIO,
    },
    {
      clave: 'sinDato',
      texto: 'Sin datos',
      color: COLOR_SIN_DATO,
    },
  ] as const

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-[9rem_minmax(0,1fr)_5rem] items-center gap-x-4 gap-y-3 text-sm">
        {grupos.map(g => {
          const total = categorias.reduce(
            (suma, c) => suma + g[c.clave],
            0
          )

          const comparables =
            g.bajo + g.igual + g.subio

          return [
            <span key={`${g.nombre}-n`}>
              {g.nombre}

              <span className="block text-xs text-muted-foreground">
                {total} padrones
              </span>
            </span>,

            total > 0 ? (
              <div
                key={`${g.nombre}-b`}
                role="img"
                aria-label={
                  `${g.nombre}: ` +
                  categorias.map(c =>
                    `${c.texto}: ${g[c.clave]}`
                  ).join(', ')
                }
                className="flex h-6 overflow-hidden rounded"
              >
                {categorias.map(c => {
                  const cantidad = g[c.clave]

                  if (cantidad === 0) return null

                  return (
                    <span
                      key={c.clave}
                      title={`${c.texto}: ${cantidad}`}
                      className="flex h-full items-center justify-center overflow-hidden text-xs font-semibold text-white"
                      style={{
                        width: `${cantidad / total * 100}%`,
                        background: c.color,
                      }}
                    >
                      {cantidad / total >= 0.08
                        ? cantidad
                        : ''}
                    </span>
                  )
                })}
              </div>
            ) : (
              <span
                key={`${g.nombre}-b`}
                className="text-muted-foreground"
              >
                Sin padrones
              </span>
            ),

            <span
              key={`${g.nombre}-p`}
              className="text-right font-semibold tabular-nums"
              title="Porcentaje sobre los padrones comparables"
            >
              {comparables > 0
                ? `${Math.round(g.bajo / comparables * 100)} % bajó`
                : total > 0
                  ? 'Sin dato'
                  : ''}
            </span>,
          ]
        })}
      </div>

      <ul className="flex flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
        {categorias.map(c => (
          <li
            key={c.clave}
            className="flex items-center gap-1.5"
          >
            <span
              aria-hidden
              className="size-2.5 rounded-sm"
              style={{ background: c.color }}
            />

            {c.texto}
          </li>
        ))}
      </ul>

      <p className="text-xs text-muted-foreground">
        El porcentaje de padrones cuya deuda disminuyó
        se calcula sobre los padrones con deuda
        comparable en ambos cortes.
      </p>
    </div>
  )
}
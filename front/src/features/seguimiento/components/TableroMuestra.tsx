import { useEffect, useState } from 'react'
import { Skeleton } from '@/components/ui/skeleton'
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { formatearEntero } from '@/shared/lib/formato'
import { formatearImporteInformado as formatearImporte } from '@/shared/lib/decimal'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { cn } from '@/shared/lib/utils'
import { BarraFiltros, CajaResultados, FiltroSelect, SinResultados } from '@/shared/ui/BarraFiltros'
import { Paginacion } from '@/shared/ui/Paginacion'
import { obtenerComparacion } from '../api/seguimiento'
import {
  cortesDeVista,
  etiquetaCorte,
  type VistaCortes,
} from '../cortes'
import type { Comparacion, Corte, Movimiento } from '../types/seguimiento'
import { CobrosPeriodo } from './CobrosPeriodo'
import { BarrasGrupos, Mancuernas } from './GraficosTablero'
import { ReferenciasCortes } from './ReferenciasCortes'
const DEFECTOS = { vista: 'mensual', desde: '', hasta: '', movimiento: '', page: 1 }

const PESTANAS: {
  valor: '' | Movimiento
  texto: string
}[] = [
  { valor: '', texto: 'Todos' },
  { valor: 'bajo', texto: 'Bajaron' },
  { valor: 'subio', texto: 'Subieron' },
  { valor: 'sin_cambios', texto: 'Sin cambios' },
  { valor: 'dejo_de_observarse', texto: 'No observados' },
  { valor: 'reaparecio', texto: 'Reaparecieron' },
  { valor: 'sin_dato', texto: 'Sin datos' },
]

const numero = (valor: string | null) => (valor === null ? null : Number(valor))

/** Antes y después de las gestiones en una muestra: por defecto compara el primer corte con el último. */
export function TableroMuestra({ muestra, cortes, accionesReporte }: { muestra: number; cortes: Corte[]; accionesReporte: HTMLDivElement | null }) {
  const [seccion, setSeccion] = useState('deuda')
  const [url, actualizar] = useEstadoUrl(DEFECTOS)
  const [comparacion, setComparacion] = useState<{ clave: string; datos?: Comparacion; error?: string }>()

  const vista = (url.vista === 'cuatrimestral' ? 'cuatrimestral' : 'mensual') as VistaCortes
  const lista = cortesDeVista(cortes.filter(c => c.indicadores), vista).slice().sort((a, b) => a.generado_en.localeCompare(b.generado_en))
  const desde = lista.find(c => String(c.id) === url.desde) ?? lista[0]
  const hasta = lista.find(c => String(c.id) === url.hasta) ?? (lista.length > 1 ? lista[lista.length - 1] : undefined)
  const movimiento = (url.movimiento || undefined) as Movimiento | undefined
  const clave = desde && hasta && desde.id !== hasta.id ? JSON.stringify([muestra, desde.id, hasta.id, url.page, movimiento]) : ''

  useEffect(() => {
    if (seccion !== 'deuda' || !clave || !desde || !hasta) return
    let vigente = true
    obtenerComparacion(muestra, desde.id, hasta.id, url.page, movimiento, 'variacion')
      .then(datos => { if (vigente) setComparacion({ clave, datos }) })
      .catch((e: unknown) => { if (vigente) setComparacion({ clave, error: e instanceof Error ? e.message : 'No se pudo comparar los cortes.' }) })
    return () => { vigente = false }
  }, [seccion, clave, muestra, desde, hasta, url.page, movimiento])

  const actual = comparacion?.clave === clave ? comparacion : undefined
  const datos = actual?.datos
  const cargando = !!clave && !actual

  const antes = numero(
  datos?.deuda_comparable_desde ?? null
)

const diferencia = numero(
  datos?.diferencia_deuda ?? null
)

const porcentaje =
  antes !== null
  && antes > 0
  && diferencia !== null
    ? diferencia / antes * 100
    : null

const totalPadrones =
  datos?.desde.indicadores?.padrones ?? 0

const comparables =
  datos?.padrones_comparables ?? 0

const noComparables =
  totalPadrones - comparables

const porcentajeComparable =
  totalPadrones > 0
    ? comparables / totalPadrones * 100
    : 0
  const gestionados = datos ? Object.values(datos.movimientos.gestionados).reduce((a, b) => a + b, 0) : 0
  const conteo = (m: '' | Movimiento) => !datos ? undefined : m === ''
    ? Object.values(datos.movimientos.gestionados).reduce((a, b) => a + b, 0) + Object.values(datos.movimientos.no_gestionados).reduce((a, b) => a + b, 0)
    : datos.movimientos.gestionados[m] + datos.movimientos.no_gestionados[m]

  return (
    <div className="space-y-8">
      <BarraFiltros>
        <FiltroSelect etiqueta="Períodos" todos={null} valor={vista} opciones={[{ valor: 'mensual', texto: 'Todos los cortes' }, { valor: 'cuatrimestral', texto: 'Cierres de cuatrimestre' }]} onCambiar={v => actualizar({ vista: v, desde: '', hasta: '' })} />
        <FiltroSelect etiqueta="Antes" todos={null} valor={desde ? String(desde.id) : ''} opciones={lista.filter(c => !hasta || c.generado_en < hasta.generado_en).map(c => ({ valor: String(c.id), texto: etiquetaCorte(c) }))} onCambiar={v => actualizar({ desde: v })} />
        <FiltroSelect etiqueta="Después" todos={null} valor={hasta ? String(hasta.id) : ''} opciones={lista.filter(c => !desde || c.generado_en > desde.generado_en).map(c => ({ valor: String(c.id), texto: etiquetaCorte(c) }))} onCambiar={v => actualizar({ hasta: v })} />
      </BarraFiltros>
      {desde && hasta
  && Date.parse(hasta.generado_en)
    > Date.parse(desde.generado_en)
  && (
    <ReferenciasCortes
      desde={desde}
      hasta={hasta}
    />
  )}

      <Tabs value={seccion} onValueChange={setSeccion}>
        <TabsList aria-label="Sección de seguimiento">
          <TabsTrigger value="deuda">Evolución de deuda</TabsTrigger>
          <TabsTrigger value="cobros">Cobros del período</TabsTrigger>
        </TabsList>
      </Tabs>
      <div hidden={seccion !== 'cobros'}>
        <CobrosPeriodo muestra={muestra} desde={desde?.id} hasta={desde && hasta && Date.parse(hasta.generado_en) > Date.parse(desde.generado_en) ? hasta.id : undefined} accionesReporte={accionesReporte} visible={seccion === 'cobros'} />
      </div>
      {seccion === 'cobros' && (!desde || !hasta || Date.parse(hasta.generado_en) <= Date.parse(desde.generado_en)) && (
        <SinResultados mensaje="Seleccioná dos cortes en orden cronológico." />
      )}
      {seccion === 'deuda' && <>
      {actual?.error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{actual.error}</p>}
      {lista.length < 2 && <SinResultados
        mensaje={vista === 'cuatrimestral' ? 'Todavía no hay dos cierres de cuatrimestre para comparar.' : 'Esta muestra tiene un solo corte.'}
        ayuda="Para comparar antes y después hace falta un segundo corte. Se genera solo según la periodicidad, o a mano con «Generar corte»."
      />}

      {(cargando || datos) && <>
        {/* Arriba: el grupo de control a la izquierda y las cifras a la derecha, todas del mismo tamaño. */}
        <div className="grid items-start gap-x-14 gap-y-8 xl:grid-cols-[minmax(0,1fr)_auto]">
          <section aria-labelledby="titulo-grupos" className="space-y-4">
            <h2 id="titulo-grupos" className="text-sm font-semibold">Con gestión y sin gestión</h2>
            {datos ? (
  <BarrasGrupos
    grupos={[
      {
        nombre: 'Con gestión',
        bajo: datos.movimientos.gestionados.bajo,
        igual: datos.movimientos.gestionados.sin_cambios,
        subio: datos.movimientos.gestionados.subio,
        noObservado:
          datos.movimientos.gestionados.dejo_de_observarse,
        reaparecio:
          datos.movimientos.gestionados.reaparecio,
        sinDato:
          datos.movimientos.gestionados.sin_dato,
      },
      {
        nombre: 'Sin gestión',
        bajo: datos.movimientos.no_gestionados.bajo,
        igual: datos.movimientos.no_gestionados.sin_cambios,
        subio: datos.movimientos.no_gestionados.subio,
        noObservado:
          datos.movimientos.no_gestionados.dejo_de_observarse,
        reaparecio:
          datos.movimientos.no_gestionados.reaparecio,
        sinDato:
          datos.movimientos.no_gestionados.sin_dato,
      },
    ]}
  />
) : (
  <Skeleton className="h-24 w-full" />
)}
          </section>
          <dl
  aria-label="Antes y después"
  className="grid grid-cols-2 gap-x-12 gap-y-6"
>
  <Cifra
    etiqueta="Deuda antes (comparable)"
    valor={
      datos && (
        datos.deuda_comparable_desde === null
          ? 'Sin dato'
          : formatearImporte(
              datos.deuda_comparable_desde
            )
      )
    }
    detalle={desde && etiquetaCorte(desde)}
  />

  <Cifra
    etiqueta="Deuda después (comparable)"
    valor={
      datos && (
        datos.deuda_comparable_hasta === null
          ? 'Sin dato'
          : formatearImporte(
              datos.deuda_comparable_hasta
            )
      )
    }
    detalle={hasta && etiquetaCorte(hasta)}
  />

  <Cifra
    etiqueta="Variación de deuda"
    valor={
      datos && (
        diferencia === null
          ? 'Sin dato'
          : `${
              diferencia < 0
                ? '−'
                : diferencia > 0
                  ? '+'
                  : ''
            }${formatearImporte(
              Math.abs(diferencia).toFixed(2)
            )}`
      )
    }
    detalle={
      datos && (
        porcentaje === null
          ? 'Sin deuda de referencia'
          : `${
              porcentaje.toLocaleString('es-UY', {
                maximumFractionDigits: 2,
                signDisplay: 'exceptZero',
              })
            } % de la deuda comparable`
      )
    }
    className={
      diferencia !== null && diferencia < 0
        ? 'text-exito-texto'
        : diferencia !== null && diferencia > 0
          ? 'text-peligro-texto'
          : undefined
    }
  />

  <Cifra
    etiqueta="Padrones gestionados"
    valor={
      datos && `${
        formatearEntero(gestionados)
      } de ${
        formatearEntero(totalPadrones)
      }`
    }
    detalle={
      datos && `${
        formatearEntero(datos.gestiones.total)
      } gestiones · ${
        formatearEntero(datos.gestiones.con_respuesta)
      } con respuesta`
    }
  />

  <Cifra
    etiqueta="Padrones comparables"
    valor={
      datos && `${
        formatearEntero(comparables)
      } de ${
        formatearEntero(totalPadrones)
      }`
    }
    detalle={
      datos && `${
        porcentajeComparable.toLocaleString('es-UY', {
          maximumFractionDigits: 2,
        })
      } % de la muestra`
    }
  />

  <Cifra
    etiqueta="Padrones no comparables"
    valor={
      datos && formatearEntero(noComparables)
    }
    detalle="Sin información comparable en ambos cortes"
  />
</dl>
        </div>

        {datos && datos.avisos.length > 0 && <ul className="space-y-1 border-l-2 border-advertencia bg-advertencia/10 px-3 py-2 text-sm">{datos.avisos.map(a => <li key={a}>{a}</li>)}</ul>}

        <CajaResultados
          etiqueta="Deuda por padrón"
          izquierda={
            <Tabs value={url.movimiento} onValueChange={v => actualizar({ movimiento: v })}>
              <TabsList aria-label="Filtrar padrones por movimiento" className="h-auto flex-wrap gap-1 rounded-none border-0 bg-transparent p-0">
                {PESTANAS.map(p => (
                  <TabsTrigger key={p.valor || 'todos'} value={p.valor} className="h-11 gap-2 rounded-none border-0 border-b-[3px] border-transparent bg-transparent px-3.5 text-sm font-semibold text-muted-foreground shadow-none data-[state=active]:border-primary data-[state=active]:bg-transparent data-[state=active]:text-foreground data-[state=active]:shadow-none">
                    {p.texto}
                    {conteo(p.valor) !== undefined && <span className="ml-1.5 rounded-full bg-secondary px-2 text-xs tabular-nums text-foreground">{formatearEntero(conteo(p.valor) ?? 0)}</span>}
                  </TabsTrigger>
                ))}
              </TabsList>
            </Tabs>
          }
          estado={<p className="py-2 text-sm text-muted-foreground">Ordenado por el tamaño del cambio. Gris: antes · color: después.</p>}
        >
          <div className="px-3.5 py-4">
            {!datos ? <Skeleton className="h-96 w-full" />
              : datos.detalle.data.length === 0 ? <SinResultados mensaje="No hay padrones con este movimiento." />
              : <Mancuernas
    filas={datos.detalle.data.map(f => ({
      id: f.padron_id,
      nombre: `CM ${f.cm}`,
      antes:
        f.estado_desde === 'observada'
          ? numero(f.importe_desde)
          : null,
      despues:
        f.estado_hasta === 'observada'
          ? numero(f.importe_hasta)
          : null,
      movimiento: f.movimiento,
    }))}
  />}
          </div>
        </CajaResultados>
        {datos && datos.detalle.total > 0 && <Paginacion meta={datos.detalle} sustantivo="padrones" cargando={cargando} onCambiar={page => actualizar({ page })} />}
      </>}
      </>}
    </div>
  )
}

function Cifra({ etiqueta, valor, detalle, className }: { etiqueta: string; valor?: string; detalle?: string; className?: string }) {
  return (
    <div>
      <dt className="text-sm text-muted-foreground">{etiqueta}</dt>
      <dd className={cn('text-2xl font-semibold tabular-nums', className)}>{valor ?? <Skeleton className="mt-2 h-7 w-40" />}</dd>
      {detalle && <dd className="text-xs text-muted-foreground">{detalle}</dd>}
    </div>
  )
}

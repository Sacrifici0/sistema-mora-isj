import { useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { ArrowLeft } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import {
  obtenerContribuyente,
  obtenerPadronDetalle,
} from './api/contribuyentes'

import type {
  ContribuyenteDetalle,
  PadronDetalle,
} from './types/contribuyente'

const moneda = new Intl.NumberFormat('es-UY', {
  style: 'currency',
  currency: 'UYU',
  maximumFractionDigits: 2,
})

export function ContribuyentePage() {
  const { id } = useParams<{ id: string }>()

  const [contribuyente, setContribuyente] =
    useState<ContribuyenteDetalle | null>(null)

  const [padrones, setPadrones] = useState<PadronDetalle[]>([])
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    const controlador = new AbortController()
    let vigente = true

    async function cargar() {
      setCargando(true)
      setError(null)
      setContribuyente(null)
      setPadrones([])

      const contribuyenteId = Number(id)

      if (!Number.isSafeInteger(contribuyenteId) || contribuyenteId <= 0) {
        setError('El identificador del contribuyente no es válido.')
        setCargando(false)
        return
      }

      try {
        const datos = await obtenerContribuyente(contribuyenteId)

        if (!vigente) return

        const detalles = await Promise.all(
          (datos.padrones ?? []).map((padron) =>
            obtenerPadronDetalle(padron.id),
          ),
        )

        if (!vigente) return

        setContribuyente(datos)
        setPadrones(detalles)
      } catch {
        if (vigente) {
          setError('No se pudo cargar la ficha del contribuyente.')
        }
      } finally {
        if (vigente) setCargando(false)
      }
    }

    void cargar()

    return () => {
      vigente = false
      controlador.abort()
    }
  }, [id])

  const resumen = useMemo(() => {
    const deudas = padrones.flatMap((padron) => padron.deudas ?? [])

    return {
      cantidadPadrones: padrones.length,
      cantidadDeudas: deudas.length,
      importeTotal: deudas.reduce(
        (total, deuda) => total + Number(deuda.importe_total ?? 0),
        0,
      ),
      importeVencido: deudas.reduce(
        (total, deuda) => total + Number(deuda.importe_vencido ?? 0),
        0,
      ),
    }
  }, [padrones])

  return (
    <div className="space-y-6 p-4 md:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-semibold">
            Ficha del contribuyente
          </h1>
          <p className="text-sm text-muted-foreground">
            Información general y situación de morosidad
          </p>
        </div>

        <Button variant="outline" size="sm" asChild>
          <Link to="/cartera">
            <ArrowLeft size={16} />
            Volver a cartera
          </Link>
        </Button>
      </div>

      {cargando && (
        <div className="space-y-4" role="status">
          <Skeleton className="h-28 w-full" />
          <Skeleton className="h-28 w-full" />
          <Skeleton className="h-48 w-full" />
        </div>
      )}

      {!cargando && error && (
        <div
          role="alert"
          className="rounded-sm border border-destructive/40 p-4 text-sm text-destructive"
        >
          {error}
        </div>
      )}

      {!cargando && contribuyente && (
        <>
          <section className="rounded-sm border border-border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h2 className="text-lg font-semibold">
                  {contribuyente.nombre}
                </h2>
                <p className="font-mono text-xs text-muted-foreground">
                  Código: {contribuyente.codigo}
                </p>
              </div>

              <span className="rounded-sm border border-border px-2 py-1 text-xs">
                {contribuyente.estado ?? 'Sin estado'}
              </span>
            </div>

            <div className="mt-5 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
              <div>
                <p className="text-xs text-muted-foreground">
                  Documento
                </p>
                <p>{contribuyente.documento ?? 'Sin datos'}</p>
              </div>

              <div>
                <p className="text-xs text-muted-foreground">
                  Tipo de persona
                </p>
                <p>{contribuyente.tipo_persona ?? 'Sin datos'}</p>
              </div>

              <div>
                <p className="text-xs text-muted-foreground">
                  Estado
                </p>
                <p>{contribuyente.estado ?? 'Sin datos'}</p>
              </div>
            </div>
          </section>

          <section className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {[
              {
                titulo: 'Deuda total',
                valor: moneda.format(resumen.importeTotal),
              },
              {
                titulo: 'Deuda vencida',
                valor: moneda.format(resumen.importeVencido),
              },
              {
                titulo: 'Padrones',
                valor: String(resumen.cantidadPadrones),
              },
              {
                titulo: 'Deudas',
                valor: String(resumen.cantidadDeudas),
              },
            ].map((item) => (
              <div
                key={item.titulo}
                className="rounded-sm border border-border bg-card p-4"
              >
                <p className="text-xs text-muted-foreground">
                  {item.titulo}
                </p>
                <p className="mt-2 text-xl font-semibold">
                  {item.valor}
                </p>
              </div>
            ))}
          </section>

          <section className="rounded-sm border border-border bg-card">
            <div className="border-b border-border p-4">
              <h2 className="font-semibold">Padrones asociados</h2>
              <p className="text-xs text-muted-foreground">
                Padrones registrados para este contribuyente
              </p>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full min-w-[550px] text-sm">
                <thead className="bg-secondary/50 text-xs text-muted-foreground">
                  <tr>
                    <th className="px-4 py-3 text-left">CM</th>
                    <th className="px-4 py-3 text-left">Tipo</th>
                    <th className="px-4 py-3 text-left">Estado</th>
                    <th className="px-4 py-3 text-right">Deudas</th>
                  </tr>
                </thead>

                <tbody>
                  {padrones.map((padron) => (
                    <tr
                      key={padron.id}
                      className="border-t border-border"
                    >
                      <td className="px-4 py-3 font-mono">
                        {padron.cm}
                      </td>
                      <td className="px-4 py-3">
                        {padron.pad_tipo ?? 'Sin datos'}
                      </td>
                      <td className="px-4 py-3">
                        {padron.estado ?? 'Sin datos'}
                      </td>
                      <td className="px-4 py-3 text-right">
                        {padron.deudas?.length ?? 0}
                      </td>
                    </tr>
                  ))}

                  {padrones.length === 0 && (
                    <tr>
                      <td
                        colSpan={4}
                        className="px-4 py-8 text-center text-muted-foreground"
                      >
                        No hay padrones asociados.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </section>

          <section className="rounded-sm border border-border bg-card">
            <div className="border-b border-border p-4">
              <h2 className="font-semibold">Deudas asociadas</h2>
              <p className="text-xs text-muted-foreground">
                Deudas correspondientes a todos sus padrones
              </p>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full min-w-[850px] text-sm">
                <thead className="bg-secondary/50 text-xs text-muted-foreground">
                  <tr>
                    <th className="px-4 py-3 text-left">CM</th>
                    <th className="px-4 py-3 text-left">Tributo</th>
                    <th className="px-4 py-3 text-left">Estado</th>
                    <th className="px-4 py-3 text-right">Días mora</th>
                    <th className="px-4 py-3 text-right">Deuda vencida</th>
                  </tr>
                </thead>

                <tbody>
                  {padrones.flatMap((padron) =>
                    (padron.deudas ?? []).map((deuda) => (
                      <tr
                        key={deuda.id}
                        className="border-t border-border"
                      >
                        <td className="px-4 py-3 font-mono">
                          {padron.cm}
                        </td>
                        <td className="px-4 py-3">
                          {deuda.tributo ?? 'Sin datos'}
                        </td>
                        <td className="px-4 py-3">
                          {deuda.estado ?? 'Sin datos'}
                        </td>
                        <td className="px-4 py-3 text-right">
                          {deuda.dias_mora ?? '—'}
                        </td>
                        <td className="px-4 py-3 text-right font-mono">
                          {moneda.format(Number(deuda.importe_vencido))}
                        </td>
                        
                      </tr>
                    )),
                  )}

                  {resumen.cantidadDeudas === 0 && (
                    <tr>
                      <td
                        colSpan={5}
                        className="px-4 py-8 text-center text-muted-foreground"
                      >
                        No hay deudas asociadas.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </section>
        </>
      )}
    </div>
  )
}

import { useEffect, useState } from 'react'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { formatearFecha, formatearImporte } from '@/shared/lib/formato'
import { obtenerDetalleDeuda } from '../api/cartera'
import type { DetalleDeuda } from '../types/cartera'

type Props = {
  deudaId: number | null
  onCerrar: () => void
}

export function DetalleDeudaPanel({ deudaId, onCerrar }: Props) {
  const [detalle, setDetalle] = useState<DetalleDeuda | null>(null)
  const [cargando, setCargando] = useState(false)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (deudaId === null) return

    let vigente = true

    obtenerDetalleDeuda(deudaId)
      .then((datos) => {
        if (vigente) {
          setDetalle(datos)
          setCargando(false)
        }
      })
      .catch((e: unknown) => {
        if (vigente) {
          setError(e instanceof Error ? e.message : 'Error al cargar el detalle')
          setCargando(false)
        }
      })

    return () => {
      vigente = false
    }
  }, [deudaId])

  if (deudaId === null) return null

  const contribuyente = detalle?.padron.contribuyente

  return (
    <div className="fixed inset-0 z-50 flex justify-end">
      <button
        type="button"
        className="absolute inset-0 bg-black/40"
        onClick={onCerrar}
        aria-label="Cerrar detalle"
      />

      <aside
        role="dialog"
        aria-modal="true"
        aria-label="Detalle de deuda"
        className="relative h-full w-full max-w-xl overflow-y-auto border-l border-border bg-background p-6 shadow-xl"
      >
        <div className="mb-6 flex items-center justify-between">
          <h2 className="text-xl font-semibold">Detalle de deuda</h2>
          <Button variant="ghost" size="icon" onClick={onCerrar} aria-label="Cerrar">
            <X className="size-5" />
          </Button>
        </div>

        {cargando && <p className="text-sm text-muted-foreground">Cargando detalle...</p>}

        {error && <p role="alert" className="text-sm text-destructive">{error}</p>}

        {!cargando && !error && detalle && (
          <div className="space-y-6">
            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">Contribuyente</h3>
              <Dato etiqueta="Nombre" valor={contribuyente?.nombre} />
              <Dato etiqueta="Código" valor={contribuyente?.codigo_contribuyente} />
              <Dato etiqueta="Documento" valor={contribuyente?.documento} />
              <Dato etiqueta="Tipo de persona" valor={contribuyente?.tipo_persona} />
            </section>

            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">Padrón</h3>
              <Dato etiqueta="CM" valor={detalle.padron.cm} />
              <Dato etiqueta="Tipo" valor={detalle.padron.pad_tipo} />
              <Dato etiqueta="Estado" valor={detalle.padron.estado} />
            </section>

            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">Deuda</h3>
              <Dato etiqueta="Estado" valor={detalle.estado} />
              <Dato etiqueta="Tributo" valor={detalle.tributo?.nombre} />
              <Dato etiqueta="Fuente" valor={detalle.fuente?.nombre} />
              <Dato etiqueta="Segmento" valor={detalle.rango_mora?.nombre} />
              <Dato etiqueta="Días de mora" valor={String(detalle.dias_mora)} />
              <Dato
                etiqueta="Primer vencimiento"
                valor={formatearFecha(detalle.fecha_primera_vencida)}
              />
              <Dato
                etiqueta="Importe total"
                valor={formatearImporte(Number(detalle.importe_total))}
              />
              <Dato
                etiqueta="Importe vencido"
                valor={formatearImporte(Number(detalle.importe_vencido))}
              />
            </section>

            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">
                Facturas ({detalle.facturas.length})
              </h3>
              {detalle.facturas.length === 0 ? (
                <p className="text-sm text-muted-foreground">Sin facturas registradas.</p>
              ) : (
                detalle.facturas.map((factura) => (
                  <div key={factura.id} className="rounded border p-3 text-sm">
                    <p className="font-medium">{factura.numero_factura}</p>
                    <Dato etiqueta="Vencimiento" valor={formatearFecha(factura.fecha_vencimiento)} />
                    <Dato etiqueta="Saldo" valor={formatearImporte(Number(factura.saldo))} />
                    <Dato etiqueta="Estado" valor={factura.estado} />
                  </div>
                ))
              )}
            </section>

            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">
                Contactos ({contribuyente?.contactos.length ?? 0})
              </h3>
              {contribuyente?.contactos.length ? (
                contribuyente.contactos.map((contacto) => (
                  <div key={contacto.id} className="rounded border p-3 text-sm">
                    <Dato etiqueta="Tipo" valor={contacto.tipo} />
                    <Dato etiqueta="Valor" valor={contacto.valor} />
                    <Dato etiqueta="Estado" valor={contacto.estado} />
                  </div>
                ))
              ) : (
                <p className="text-sm text-muted-foreground">Sin contactos registrados.</p>
              )}
            </section>

            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">
                Gestiones ({detalle.acciones.length})
              </h3>
              {detalle.acciones.length === 0 ? (
                <p className="text-sm text-muted-foreground">Sin gestiones registradas.</p>
              ) : (
                detalle.acciones.map((accion) => (
                  <div key={accion.id} className="rounded border p-3 text-sm">
                    <Dato etiqueta="Tipo" valor={accion.tipo_accion?.nombre} />
                    <Dato etiqueta="Fecha" valor={formatearFecha(accion.fecha_hora ?? null)} />
                    <Dato etiqueta="Estado" valor={accion.estado} />
                  </div>
                ))
              )}
            </section>

            <section className="space-y-2">
              <h3 className="border-b pb-2 font-semibold">
                Convenios ({contribuyente?.convenios.length ?? 0})
              </h3>
              {contribuyente?.convenios.length ? (
                contribuyente.convenios.map((convenio) => (
                  <div key={convenio.id} className="rounded border p-3 text-sm">
                    <Dato etiqueta="Estado" valor={convenio.estado} />
                  </div>
                ))
              ) : (
                <p className="text-sm text-muted-foreground">Sin convenios registrados.</p>
              )}
            </section>
          </div>
        )}
      </aside>
    </div>
  )
}

function Dato({ etiqueta, valor }: { etiqueta: string; valor?: string | null }) {
  return (
    <div className="flex justify-between gap-4 text-sm">
      <span className="text-muted-foreground">{etiqueta}</span>
      <span className="text-right">{valor || '—'}</span>
    </div>
  )
}

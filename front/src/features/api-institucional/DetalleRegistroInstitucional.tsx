import { Dialog } from 'radix-ui'
import { X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'

type Registro = Record<string, string | number | boolean | null>

const grupos = [
  { nombre: 'Padrón', campos: ['CM', 'NUMERO_PADRON', 'MATRICULA', 'BLOCK', 'UNIDAD', 'LOCALIDAD', 'TIPO_PADRON', 'PADTIPO'] },
  { nombre: 'Datos personales', campos: ['PERSONA', 'DOCUMENTO', 'NOMBRE_PERSONAS', 'NOMBRE_GEOPAGOS', 'ORIGEN_DATOS_PERSONALES', 'CM_CONVENIO_DATOS_PERSONALES'] },
  { nombre: 'Contactos y dirección', campos: ['TELEFONO', 'EMAIL', 'TELEFONO_PERSONAS', 'EMAIL_PERSONAS', 'TELEFONO_GEOPAGOS', 'EMAIL_GEOPAGOS', 'DIRECCION', 'NUMERO_PUERTA'] },
  { nombre: 'Deuda y convenio', campos: ['IMPORTE_DEUDA', 'DEUDA_DESDE', 'ULTIMO_VENCIMIENTO', 'TRIBUTOS_DEUDA', 'ANIOS_DEUDA', 'CONVENIO'] },
  { nombre: 'Cobro', campos: ['NUMERO_COBRO', 'FECHA_COBRO', 'IMPORTE_TOTAL', 'FECHA_ULTIMO_GEOPAGO'] },
]
const camposAgrupados = new Set(grupos.flatMap(({ campos }) => campos))

type Props = {
  fila: Registro
  origen: string
  consulta: string
  etiquetas: Record<string, string>
  valorVisible: (valor: Registro[string] | undefined) => string
}

export function DetalleRegistroInstitucional({ fila, origen, consulta, etiquetas, valorVisible }: Props) {
  const secciones = [
    ...grupos,
    { nombre: 'Otros campos', campos: Object.keys(fila).filter((campo) => !camposAgrupados.has(campo)) },
  ].map((grupo) => ({ ...grupo, campos: grupo.campos.filter((campo) => Object.hasOwn(fila, campo)) }))
    .filter(({ campos }) => campos.length > 0)

  return (
    <Dialog.Root>
      <Dialog.Trigger asChild>
        <Button variant="outline" size="sm" className="whitespace-nowrap">
          Ver todos los campos<span className="sr-only"> del CM {String(fila.CM)}</span>
        </Button>
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="panel-fondo fixed inset-0 z-50 bg-black/50" />
        <Dialog.Content className="panel-superficie panel-centrado fixed left-1/2 top-1/2 z-50 flex max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-4xl -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-lg border border-border bg-card text-card-foreground shadow-xl">
          <header className="flex shrink-0 items-start justify-between gap-4 border-b border-border px-5 py-4 sm:px-6">
            <div className="min-w-0">
              <Dialog.Title className="text-lg font-semibold">Detalle del registro</Dialog.Title>
              <Dialog.Description className="mt-1 text-sm text-muted-foreground">
                {origen} · {consulta}
              </Dialog.Description>
              <p className="mt-2 break-words font-mono text-sm">CM {valorVisible(fila.CM)}</p>
            </div>
            <Dialog.Close asChild>
              <Button variant="ghost" size="icon" className="shrink-0" aria-label="Cerrar detalle">
                <X className="size-4" aria-hidden />
              </Button>
            </Dialog.Close>
          </header>
          <div className="min-h-0 overflow-y-auto overscroll-contain px-5 py-5 sm:px-6">
            <div className="space-y-7">
              {secciones.map(({ nombre, campos }) => (
                <section key={nombre} aria-label={nombre}>
                  <h3 className="mb-3 border-b border-border pb-2 text-sm font-semibold">{nombre}</h3>
                  <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    {campos.map((campo) => (
                      <div key={campo} className="min-w-0">
                        <dt>
                          <span className="text-sm text-muted-foreground">{etiquetas[campo] ?? campo}</span>
                          {etiquetas[campo] && <span className="mt-0.5 block break-all font-mono text-[11px] text-muted-foreground">{campo}</span>}
                        </dt>
                        <dd className="mt-1 whitespace-pre-wrap text-sm leading-relaxed [overflow-wrap:anywhere]">{valorVisible(fila[campo])}</dd>
                      </div>
                    ))}
                  </dl>
                </section>
              ))}
            </div>
          </div>
          <footer className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/30 px-5 py-3 sm:px-6">
            <p className="text-xs text-muted-foreground">{Object.keys(fila).length} campos · Valores originales del servicio</p>
            <Dialog.Close asChild><Button variant="outline" size="sm">Cerrar</Button></Dialog.Close>
          </footer>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  )
}

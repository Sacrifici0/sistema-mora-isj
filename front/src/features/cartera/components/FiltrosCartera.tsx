import type { FormEvent } from 'react'
import { Check } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { CampoFiltro, FiltroSelect, MasFiltros, SelectFiltro } from '@/shared/ui/BarraFiltros'
import type { FiltrosCartera } from '../types/cartera'

const aOpcion = (valor: boolean | undefined) => valor === undefined ? '' : valor ? 'si' : 'no'
const aFiltro = (valor: string): boolean | undefined => valor === '' ? undefined : valor === 'si'

export type SegmentoFiltro = { nivel: number; nombre: string; padrones: number }

type FiltrosCarteraProps = {
  filtros: FiltrosCartera
  clasificaciones: { codigo: string; nombre: string }[]
  onAplicar: (cambio: Partial<FiltrosCartera>) => void
}

export function FiltrosDeCartera({ filtros, clasificaciones, onAplicar }: FiltrosCarteraProps) {
  function aplicarImporte(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const importeTexto = new FormData(e.currentTarget).get('importe_min')
    onAplicar({ importe_min: importeTexto === '' ? undefined : Number(importeTexto) })
  }

  return (
    <>
      <FiltroSelect
        etiqueta="Clasificación del deudor"
        todos="Todas"
        valor={filtros.clasificacion_deudor ?? ''}
        opciones={clasificaciones.map(c => ({ valor: c.codigo, texto: c.nombre }))}
        onCambiar={v => onAplicar({ clasificacion_deudor: v || undefined })}
      />
      <FiltroSelect
        etiqueta="Gestiones"
        todos="Todas"
        valor={aOpcion(filtros.con_gestion)}
        opciones={[{ valor: 'si', texto: 'Con gestión' }, { valor: 'no', texto: 'Sin gestión' }]}
        onCambiar={v => onAplicar({ con_gestion: aFiltro(v) })}
      />
      <MasFiltros
        activos={[filtros.con_contacto, filtros.convenio_informado, filtros.importe_min].filter(valor => valor !== undefined).length}
        onLimpiar={() => onAplicar({ con_contacto: undefined, convenio_informado: undefined, importe_min: undefined })}
      >
      <CampoFiltro id="filtro-contacto" etiqueta="Contactos operativos locales">
        <SelectFiltro id="filtro-contacto" valor={aOpcion(filtros.con_contacto)} opciones={[{ valor: 'si', texto: 'Con datos' }, { valor: 'no', texto: 'Sin datos' }]} onCambiar={v => onAplicar({ con_contacto: aFiltro(v) })} />
      </CampoFiltro>
      <CampoFiltro id="filtro-convenio-informado" etiqueta="Convenio informado por la fuente">
        <SelectFiltro id="filtro-convenio-informado" valor={filtros.convenio_informado ?? ''} opciones={[{ valor: 'SI', texto: 'Sí' }, { valor: 'NO', texto: 'No' }]} onCambiar={v => onAplicar({ convenio_informado: (v || undefined) as FiltrosCartera['convenio_informado'] })} />
      </CampoFiltro>
      <form onSubmit={aplicarImporte}>
        <CampoFiltro id="filtro-importe" etiqueta="Deuda vencida mínima">
          <div className="flex gap-2">
            <div className="relative flex-1">
              <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground" aria-hidden>$</span>
              <Input
                id="filtro-importe"
                key={filtros.importe_min ?? ''}
                name="importe_min"
                type="number"
                min="0"
                step="1"
                inputMode="numeric"
                className="h-10 rounded-lg border-[1.5px] pl-7"
                defaultValue={filtros.importe_min ?? ''}
              />
            </div>
            <Button type="submit" variant="secondary" className="h-10 rounded-lg">
              <Check aria-hidden />
              Aplicar
            </Button>
          </div>
        </CampoFiltro>
      </form>
      </MasFiltros>
    </>
  )
}

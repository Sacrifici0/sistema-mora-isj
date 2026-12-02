import { Fragment } from 'react'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import { Ayuda } from '@/shared/ui/Ayuda'

export type EstadoCampos = Record<string, 'informado' | 'no_informado' | 'invalido'> | null
export type DatosDeudaInformada = {
  cant_fact_venc: number | null
  cant_fact_con_deuda: number | null
  anio_desde: number | null
  anio_hasta: number | null
  cant_anios_deuda: number | null
  deuda_facturas: string | null
  saldo_a_favor: string | null
  credito_descontado: string | null
  estado_campos_institucionales: EstadoCampos
}
export type DireccionInformada = {
  direccion: string | null
  numero_puerta: string | null
  estado_campos_institucionales: EstadoCampos
}
const campos = {
  cant_fact_venc: 'Facturas vencidas',
  cant_fact_con_deuda: 'Facturas con deuda',
  anio_desde: 'Año desde',
  anio_hasta: 'Año hasta',
  cant_anios_deuda: 'Cantidad de años con deuda',
  deuda_facturas: 'Deuda de facturas',
  saldo_a_favor: 'Saldo a favor',
  credito_descontado: 'Crédito descontado',
}

function EstadoCampo({ estado }: { estado: string | undefined }) {
  if (!estado || estado === 'informado') return null
  return <span className="block text-xs text-muted-foreground">{estado === 'invalido' ? 'Valor inválido en la última consulta.' : 'No informado en la última consulta.'} Se conserva el último valor válido, si existe.</span>
}

export function DatosPendientes({ datos, soloInformados = false }: { datos: DatosDeudaInformada; soloInformados?: boolean }) {
  const mismoAnio = soloInformados && datos.anio_desde != null && datos.anio_desde === datos.anio_hasta && [datos.estado_campos_institucionales?.anio_desde, datos.estado_campos_institucionales?.anio_hasta].every(e => !e || e === 'informado')
  const visibles = Object.entries(campos).filter(([campo]) => !(mismoAnio && campo === 'anio_hasta') && (!soloInformados || datos[campo as keyof typeof campos] != null || datos.estado_campos_institucionales?.[campo] === 'invalido'))
  if (!visibles.length) return null
  return <section className="space-y-3">
    <h3 className="flex items-center gap-1.5 text-sm font-semibold">
      Datos informados de pendientes
      <Ayuda etiqueta="Sobre los datos de pendientes"><p>Importes informados por la API. No se vuelven a restar créditos ni saldos.</p></Ayuda>
    </h3>
    <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
      {visibles.map(([campo, etiqueta]) => {
        const valor = datos[campo as keyof typeof campos]
        return <Fragment key={campo}>
          <dt className="text-muted-foreground">{mismoAnio && campo === 'anio_desde' ? 'Año de deuda' : etiqueta}</dt>
          <dd className="tabular-nums">{['deuda_facturas', 'saldo_a_favor', 'credito_descontado'].includes(campo)
             ? valor === null ? 'No informado' : formatearSinMoneda(String(valor)) : valor ?? 'No informado'}
            <EstadoCampo estado={datos.estado_campos_institucionales?.[campo]} />
          </dd>
        </Fragment>
      })}
    </dl>
  </section>
}

export function AvisosPendientes({ datos }: { datos: DatosDeudaInformada }) {
  const avisos = Object.entries(campos).filter(([campo]) => {
    const estado = datos.estado_campos_institucionales?.[campo]
    return estado === 'no_informado' || estado === 'invalido'
  })
  if (!avisos.length) return null
  return <section className="space-y-2 border-l-2 border-amber-600 pl-3 text-sm">
    <h4 className="font-medium">Observaciones de la última consulta</h4>
    {avisos.map(([campo, etiqueta]) => <p key={campo}>{etiqueta}<EstadoCampo estado={datos.estado_campos_institucionales?.[campo]} /></p>)}
  </section>
}

export function DireccionPadron({ datos }: { datos: DireccionInformada }) {
  return <section className="space-y-2 text-sm">
    <h3 className="font-semibold">Dirección del padrón</h3>
    <dl className="grid grid-cols-2 gap-2">
      <dt>Dirección</dt><dd>{datos.direccion ?? 'Sin información'}<EstadoCampo estado={datos.estado_campos_institucionales?.direccion} /></dd>
      <dt>Número de puerta</dt><dd>{datos.numero_puerta ?? 'Sin información'}<EstadoCampo estado={datos.estado_campos_institucionales?.numero_puerta} /></dd>
    </dl>
  </section>
}

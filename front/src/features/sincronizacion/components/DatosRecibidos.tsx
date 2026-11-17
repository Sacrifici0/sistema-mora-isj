import { fechaVisible } from '@/shared/lib/fecha'
import { WarningCircle } from '@phosphor-icons/react'

type Campo = { clave: string; etiqueta: string; formato?: 'importe' | 'fecha' | 'convenio' }

const grupos: { titulo: string; campos: Campo[] }[] = [
  { titulo: 'Identificación', campos: [
    { clave: 'CM', etiqueta: 'CM' },
    { clave: 'NUMERO_PADRON', etiqueta: 'Padrón' },
    { clave: 'DOCUMENTO', etiqueta: 'Documento' },
    { clave: 'PERSONA', etiqueta: 'Nombre o razón social' },
    { clave: 'COD_CONTRIBUYENTE', etiqueta: 'Código de contribuyente' },
    { clave: 'PADTIPO', etiqueta: 'Tipo de padrón' },
    { clave: 'MATRICULA', etiqueta: 'Matrícula' },
    { clave: 'BLOCK', etiqueta: 'Bloque' },
    { clave: 'UNIDAD', etiqueta: 'Unidad' },
  ] },
  { titulo: 'Deuda', campos: [
    { clave: 'IMPORTE_DEUDA', etiqueta: 'Importe de deuda', formato: 'importe' },
    { clave: 'TRIBUTOS_DEUDA', etiqueta: 'Tributos con deuda' },
    { clave: 'DEUDA_DESDE', etiqueta: 'Primer vencimiento', formato: 'fecha' },
    { clave: 'ULTIMO_VENCIMIENTO', etiqueta: 'Último vencimiento', formato: 'fecha' },
    { clave: 'CONVENIO', etiqueta: 'Convenio informado', formato: 'convenio' },
    { clave: 'ANIOS_DEUDA', etiqueta: 'Años con deuda' },
    { clave: 'ANIO_DESDE', etiqueta: 'Año desde' },
    { clave: 'ANIO_HASTA', etiqueta: 'Año hasta' },
    { clave: 'CANT_ANIOS_DEUDA', etiqueta: 'Cantidad de años con deuda' },
    { clave: 'CANT_FACT_VENC', etiqueta: 'Facturas vencidas' },
    { clave: 'CANT_FACT_CON_DEUDA', etiqueta: 'Facturas con deuda' },
    { clave: 'DEUDA_FACTURAS', etiqueta: 'Deuda de facturas', formato: 'importe' },
    { clave: 'SALDO_A_FAVOR', etiqueta: 'Saldo a favor', formato: 'importe' },
    { clave: 'CREDITO_DESCONTADO', etiqueta: 'Crédito descontado', formato: 'importe' },
  ] },
  { titulo: 'Contacto y ubicación', campos: [
    { clave: 'TELEFONO', etiqueta: 'Teléfono' },
    { clave: 'EMAIL', etiqueta: 'Correo electrónico' },
    { clave: 'DIRECCION', etiqueta: 'Dirección' },
    { clave: 'NUMERO_PUERTA', etiqueta: 'Número de puerta' },
    { clave: 'LOCALIDAD', etiqueta: 'Localidad' },
  ] },
]

const moneda = new Intl.NumberFormat('es-UY', { style: 'currency', currency: 'UYU', minimumFractionDigits: 2, maximumFractionDigits: 2 })

function presentar(valor: unknown, formato?: Campo['formato']): string {
  if (valor == null || (typeof valor === 'string' && valor.trim() === '')) return 'No informado'
  if (typeof valor !== 'string' && typeof valor !== 'number') return 'Formato no válido'
  const texto = String(valor)
  if (formato === 'fecha') return fechaVisible(texto) || `${texto} (fecha no válida)`
  if (formato === 'importe') {
    return /^-?\d+(\.\d{1,2})?$/.test(texto) && Number.isFinite(Number(texto))
      ? moneda.format(Number(texto)) : `${texto} (importe no válido)`
  }
  if (formato === 'convenio') return texto === 'SI' ? 'Sí' : texto === 'NO' ? 'No' : `${texto} (valor no válido)`
  return texto
}

export function DatosRecibidos({ datosJson, version }: { datosJson: string; version: number }) {
  let datos: Record<string, unknown> | undefined
  try {
    const valor: unknown = JSON.parse(datosJson)
    if (valor !== null && typeof valor === 'object' && !Array.isArray(valor)) datos = valor as Record<string, unknown>
  } catch {
    // Una evidencia inválida no debe impedir consultar el motivo de la incidencia.
  }

  return <details className="rounded-md border border-border">
    <summary className="cursor-pointer rounded-md px-4 py-3 text-sm font-medium focus-visible:outline-2 focus-visible:outline-ring">Ver datos recibidos</summary>
    <div className="space-y-5 border-t border-border px-4 py-4">
      <p className="text-xs text-muted-foreground">Datos informados por el origen · Versión n.º {version}</p>
      {!datos || Object.keys(datos).length === 0
        ? <p className="text-sm text-muted-foreground">No hay datos recibidos disponibles en un formato que se pueda mostrar.</p>
        : grupos.map(grupo => <section key={grupo.titulo} className="space-y-3">
          <h4 className="text-sm font-semibold">{grupo.titulo}</h4>
          <dl className="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            {grupo.campos.map(campo => {
              const texto = presentar(datos[campo.clave], campo.formato)
              const falta = texto === 'No informado'
              const invalido = texto === 'Formato no válido' || texto.endsWith('no válido)') || texto.endsWith('no válida)')
              return <div key={campo.clave} className={`min-w-0 rounded-md p-2 ${falta || invalido ? 'border border-advertencia-texto/30 bg-advertencia-texto/5' : ''}`}>
                <dt className="text-xs text-muted-foreground">{campo.etiqueta}</dt>
                <dd className={`mt-1 whitespace-pre-wrap break-words text-sm font-medium ${falta || invalido ? 'text-advertencia-texto' : 'tabular-nums'}`}>
                  {(falta || invalido) && <WarningCircle className="mr-1 inline size-4 align-text-bottom" aria-hidden />}
                  {falta ? 'Dato no informado' : texto}
                </dd>
              </div>
            })}
          </dl>
        </section>)}
    </div>
  </details>
}

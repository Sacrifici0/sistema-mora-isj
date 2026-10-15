import {
  ArrowsClockwise,
  Buildings,
  ChartBar,
  ClipboardText,
  FileText,
  Flask,
  Gear,
  Handshake,
  ListChecks,
  PaperPlaneTilt,
  SealCheck,
  Users,
  type Icon,
} from '@phosphor-icons/react'

export type ItemNav = {
  clave: string
  etiqueta: string
  icono: Icon
  ruta?: string
  soloAdministrador?: boolean
}

/**
 * Secciones del sistema segun el diseño. Solo Cartera tiene ruta: el resto se
 * habilita cuando se implemente cada capacidad.
 */
export const navegacion: ItemNav[] = [
  { clave: 'cartera', etiqueta: 'Cartera', icono: Buildings, ruta: '/cartera' },
  { clave: 'gestiones', etiqueta: 'Gestiones', icono: ClipboardText },
  { clave: 'convenios', etiqueta: 'Convenios', icono: Handshake },
  { clave: 'notificaciones', etiqueta: 'Notificaciones', icono: PaperPlaneTilt },
  { clave: 'aprobaciones', etiqueta: 'Aprobaciones', icono: SealCheck },
  { clave: 'pagos', etiqueta: 'Pagos', icono: FileText },
  { clave: 'tablero', etiqueta: 'Tablero', icono: ChartBar },
  { clave: 'auditoria', etiqueta: 'Auditoría', icono: ListChecks },
  { clave: 'sincronizacion', etiqueta: 'Sincronización', icono: ArrowsClockwise, ruta: '/sincronizacion' },
  { clave: 'pruebas-api', etiqueta: 'Pruebas de API', icono: Flask, ruta: '/pruebas-api', soloAdministrador: true },
  { clave: 'usuarios', etiqueta: 'Usuarios', icono: Users },
  { clave: 'configuracion', etiqueta: 'Configuración', icono: Gear },
]

import {
  ArrowsClockwise,
  ChartBar,
  ClockCounterClockwise,
  FileText,
  Flask,
  Gear,
  Handshake,
  House,
  PaperPlaneTilt,
  PhoneCall,
  SealCheck,
  Users,
  type Icon,
} from '@phosphor-icons/react'

export type ItemNav = {
  clave: string
  etiqueta: string
  icono: Icon
  ruta?: string
  /** Otras rutas que pertenecen a la sección (la ficha de un contribuyente es parte de Cartera). */
  prefijos?: string[]
  /** Permiso del backend necesario para ver la sección. */
  permiso?: string
  algunoDeLosPermisos?: string[]
  soloAdministrador?: boolean
}

/**
 * Secciones del sistema según el diseño. La barra lateral muestra solo las que
 * tienen ruta: el resto aparece cuando se implemente cada capacidad.
 */
export const navegacion: ItemNav[] = [
  { clave: 'cartera', etiqueta: 'Cartera', icono: House, ruta: '/cartera', prefijos: ['/contribuyentes'] },
  { clave: 'gestiones', etiqueta: 'Gestiones', icono: PhoneCall, ruta: '/gestiones', permiso: 'ver_cartera' },
  { clave: 'convenios', etiqueta: 'Convenios', icono: Handshake },
  { clave: 'notificaciones', etiqueta: 'Notificaciones', icono: PaperPlaneTilt },
  { clave: 'aprobaciones', etiqueta: 'Aprobaciones', icono: SealCheck },
  { clave: 'pagos', etiqueta: 'Pagos', icono: FileText },
  { clave: 'tablero', etiqueta: 'Tablero', icono: ChartBar },
  { clave: 'auditoria', etiqueta: 'Auditoría', icono: ClockCounterClockwise, ruta: '/auditoria', permiso: 'ver_auditoria' },
  { clave: 'sincronizacion', etiqueta: 'Sincronización', icono: ArrowsClockwise, ruta: '/sincronizacion', permiso: 'ver_sincronizacion' },
  { clave: 'usuarios', etiqueta: 'Usuarios', icono: Users },
  { clave: 'configuracion', etiqueta: 'Configuración', icono: Gear, ruta: '/configuracion', algunoDeLosPermisos: ['administrar_clasificaciones_mora', 'administrar_tipos_accion'] },
  { clave: 'pruebas-api', etiqueta: 'Pruebas de API', icono: Flask, ruta: '/pruebas-api', permiso: 'sincronizar', soloAdministrador: true },
]

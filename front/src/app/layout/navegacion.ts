import {
  ArrowsClockwise,
  ChartBar,
  ChartLineUp,
  ClipboardText,
  ClockCounterClockwise,
  Clock,
  Coins,
  FileText,
  Gear,
  Handshake,
  House,
  ListChecks,
  PaperPlaneTilt,
  PhoneCall,
  SealCheck,
  ShieldCheck,
  Users,
  type Icon,
} from '@phosphor-icons/react'
import { pestanasConfiguracion } from '../../features/configuracion/permisos.ts'

const iconosConfiguracion: Record<(typeof pestanasConfiguracion)[number]['valor'], Icon> = {
  'clasificaciones-mora': ChartBar,
  'tipos-accion': ListChecks,
  usuarios: Users,
  'roles-permisos': ShieldCheck,
  sincronizacion: Clock,
}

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
  /** Subopciones: el padre se marca activo cuando lo está alguna de ellas. */
  hijos?: ItemNav[]
}

export const perteneceA = (item: ItemNav, pathname: string): boolean =>
  [item.ruta, ...(item.prefijos ?? [])].some((ruta) => ruta && pathname.startsWith(ruta)) ||
  (item.hijos ?? []).some((hijo) => perteneceA(hijo, pathname))

/**
 * Solo secciones implementadas y permitidas: un ícono deshabilitado no le sirve
 * al usuario. Un padre con subopciones se muestra si queda al menos una visible.
 */
export function itemsVisibles(items: ItemNav[], puede: (ruta: string) => boolean): ItemNav[] {
  return items.flatMap((item) => {
    if (!item.hijos) return item.ruta && puede(item.ruta) ? [item] : []
    const hijos = itemsVisibles(item.hijos, puede)
    return hijos.length ? [{ ...item, hijos }] : []
  })
}

/**
 * Secciones del sistema según el diseño. La barra lateral muestra solo las que
 * tienen ruta: el resto aparece cuando se implemente cada capacidad.
 */
export const navegacion: ItemNav[] = [
  { clave: 'cartera', etiqueta: 'Cartera', icono: House, ruta: '/cartera', prefijos: ['/contribuyentes'] },
  { clave: 'gestiones', etiqueta: 'Gestiones', icono: PhoneCall, ruta: '/gestiones', permiso: 'ver_cartera' },
  // Oculta del menú hasta habilitarla en producción; la ruta /cobros sigue existiendo.
  { clave: 'cobros', etiqueta: 'Cobros', icono: Coins },
  { clave: 'convenios', etiqueta: 'Convenios', icono: Handshake },
  { clave: 'notificaciones', etiqueta: 'Notificaciones', icono: PaperPlaneTilt },
  { clave: 'aprobaciones', etiqueta: 'Aprobaciones', icono: SealCheck },
  { clave: 'pagos', etiqueta: 'Pagos', icono: FileText },
  { clave: 'seguimiento', etiqueta: 'Seguimiento', icono: ChartLineUp, ruta: '/seguimiento', permiso: 'ver_seguimiento' },
  { clave: 'tablero', etiqueta: 'Tablero', icono: ChartBar },
  { clave: 'auditoria', etiqueta: 'Auditoría', icono: ClockCounterClockwise, ruta: '/auditoria', permiso: 'ver_auditoria' },
  {
    clave: 'sincronizacion', etiqueta: 'Sincronización', icono: ArrowsClockwise, permiso: 'ver_sincronizacion',
    hijos: [
      { clave: 'sincronizacion-pendientes', etiqueta: 'Pendientes', icono: ClipboardText, ruta: '/sincronizacion/pendientes' },
      { clave: 'sincronizacion-cobros', etiqueta: 'Cobros', icono: Coins, ruta: '/sincronizacion/cobros' },
    ],
  },
  { clave: 'usuarios', etiqueta: 'Usuarios', icono: Users },
  {
    clave: 'configuracion', etiqueta: 'Configuración', icono: Gear,
    hijos: pestanasConfiguracion.map(({ valor, nombre }) => ({
      clave: `configuracion-${valor}`, etiqueta: nombre, icono: iconosConfiguracion[valor], ruta: `/configuracion/${valor}`,
    })),
  },
]

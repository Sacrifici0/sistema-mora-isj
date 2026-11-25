import { Navigate, useLocation } from 'react-router'
import { useAuth } from '@/shared/auth/useAuth'
import { TiposAccionPage } from '@/features/acciones/TiposAccionPage'
import { ClasificacionesMoraPage } from './mora/ClasificacionesMoraPage'
import { configuracionesPermitidas } from './permisos'
import { UsuariosPage } from './usuarios/UsuariosPage'
import { CanalesPage } from './canales/CanalesPage'
import { RolesPermisosPage } from './roles/RolesPermisosPage'
import { AccesoDenegado } from '@/shared/auth/AccesoDenegado'
import { puedeAcceder } from '@/shared/auth/accesos'
import { ProgramacionMensualPage } from './sincronizacion/ProgramacionMensualPage'
import { SeguimientoCobrosPage } from './cobros/SeguimientoCobrosPage'

const paginas = {
  'clasificaciones-mora': ClasificacionesMoraPage,
  'tipos-accion': TiposAccionPage,
  usuarios: UsuariosPage,
  canales: CanalesPage,
  'roles-permisos': RolesPermisosPage,
  sincronizacion: ProgramacionMensualPage,
  'seguimiento-cobros': SeguimientoCobrosPage,
}

/** Cada subopción vive en el menú lateral; `/configuracion` lleva a la primera permitida. */
export function ConfiguracionPage() {
  const { usuario } = useAuth()
  const { pathname } = useLocation()
  const pestanas = configuracionesPermitidas(usuario?.permisos ?? [], usuario?.roles ?? [])
  const actual = pathname.split('/')[2]
  const primera = pestanas[0]

  if (!usuario || !primera || (actual && !puedeAcceder(usuario, pathname))) return <AccesoDenegado />
  const pestana = pestanas.find(p => p.valor === actual)
  if (!pestana) return <Navigate to={`/configuracion/${primera.valor}`} replace />

  const Pagina = paginas[pestana.valor]
  return <Pagina />
}

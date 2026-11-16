import { Navigate, useLocation, useNavigate } from 'react-router'
import { Tabs } from 'radix-ui'
import { ChartBar, ListChecks, Users, ShieldCheck, Clock } from '@phosphor-icons/react'
import { useAuth } from '@/shared/auth/useAuth'
import { TiposAccionPage } from '@/features/acciones/TiposAccionPage'
import { ClasificacionesMoraPage } from './mora/ClasificacionesMoraPage'
import { configuracionesPermitidas } from './permisos'
import { UsuariosPage } from './usuarios/UsuariosPage'
import { RolesPermisosPage } from './roles/RolesPermisosPage'
import { AccesoDenegado } from '@/shared/auth/AccesoDenegado'
import { puedeAcceder } from '@/shared/auth/accesos'
import { ProgramacionMensualPage } from './sincronizacion/ProgramacionMensualPage'

const iconosPorPestana = {
  'clasificaciones-mora': ChartBar,
  'tipos-accion': ListChecks,
  usuarios: Users,
  'roles-permisos': ShieldCheck,
  sincronizacion: Clock,
}

export function ConfiguracionPage() {
  const { usuario } = useAuth()
  const { pathname } = useLocation()
  const navegar = useNavigate()
  const pestanas = configuracionesPermitidas(usuario?.permisos ?? [], usuario?.roles ?? [])
  const actual = pathname.split('/')[2]
  const primera = pestanas[0]

  if (!usuario || !primera || (actual && !puedeAcceder(usuario, pathname))) return <AccesoDenegado />
  if (!pestanas.some(pestana => pestana.valor === actual)) {
    return <Navigate to={`/configuracion/${primera.valor}`} replace />
  }

  const transicionContenido = 'data-[state=active]:animate-in data-[state=active]:fade-in-0 data-[state=active]:slide-in-from-bottom-2 duration-200 motion-reduce:animate-none'

  return <Tabs.Root value={actual} onValueChange={valor => navegar(`/configuracion/${valor}`)} className="space-y-6">
    <div className="flex flex-wrap items-end justify-between gap-4 border-b border-border">
      <p className="pb-3 text-sm text-muted-foreground">Administrá la configuración del sistema.</p>
      <Tabs.List aria-label="Secciones de configuración" className="flex w-full flex-wrap gap-1 sm:w-auto">
        {pestanas.map(pestana => {
          const Icono = iconosPorPestana[pestana.valor]
          return <Tabs.Trigger key={pestana.valor} value={pestana.valor} className="flex items-center justify-center gap-1.5 border-b-2 border-transparent px-1.5 py-3 text-xs font-medium text-muted-foreground outline-none transition-colors duration-200 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring data-[state=active]:border-marca data-[state=active]:text-marca-texto motion-reduce:transition-none sm:px-4 sm:text-sm">
            <Icono className="size-4 shrink-0" aria-hidden />{pestana.nombre}
          </Tabs.Trigger>
        })}
      </Tabs.List>
    </div>
    {pestanas.map(pestana => <Tabs.Content key={pestana.valor} value={pestana.valor} className={`${transicionContenido} outline-none focus-visible:ring-2 focus-visible:ring-ring`}>
      {pestana.valor === 'clasificaciones-mora' ? <ClasificacionesMoraPage /> : pestana.valor === 'usuarios' ? <UsuariosPage /> : pestana.valor === 'roles-permisos' ? <RolesPermisosPage /> : pestana.valor === 'sincronizacion' ? <ProgramacionMensualPage /> : <TiposAccionPage />}
    </Tabs.Content>)}
  </Tabs.Root>
}

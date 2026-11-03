import { Navigate, useLocation, useNavigate } from 'react-router'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useAuth } from '@/shared/auth/useAuth'
import { TiposAccionPage } from '@/features/acciones/TiposAccionPage'
import { ClasificacionesMoraPage } from './mora/ClasificacionesMoraPage'
import { configuracionesPermitidas } from './permisos'

export function ConfiguracionPage() {
  const { usuario } = useAuth()
  const { pathname } = useLocation()
  const navegar = useNavigate()
  const pestanas = configuracionesPermitidas(usuario?.permisos ?? [])
  const actual = pathname.split('/')[2]
  const primera = pestanas[0]

  if (!primera) return <Navigate to="/cartera" replace />
  if (!pestanas.some(pestana => pestana.valor === actual)) {
    return <Navigate to={`/configuracion/${primera.valor}`} replace />
  }

  return <div className="space-y-4">
    <p className="text-sm text-muted-foreground">Administrá las reglas de mora y las acciones disponibles.</p>
    <Tabs value={actual} onValueChange={valor => navegar(`/configuracion/${valor}`)}>
      <TabsList aria-label="Secciones de configuración">
        {pestanas.map(pestana => <TabsTrigger key={pestana.valor} value={pestana.valor}>{pestana.nombre}</TabsTrigger>)}
      </TabsList>
      {pestanas.map(pestana => <TabsContent key={pestana.valor} value={pestana.valor}>
        {pestana.valor === 'clasificaciones-mora' ? <ClasificacionesMoraPage /> : <TiposAccionPage />}
      </TabsContent>)}
    </Tabs>
  </div>
}

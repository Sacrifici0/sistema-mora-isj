import { NavLink, Outlet, useLocation } from 'react-router'
import { SignOut } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { cn } from '@/shared/lib/utils'
import { etiquetaRol } from '@/shared/lib/etiquetas'
import { useAuth } from '@/shared/auth/useAuth'
import { ThemeToggle } from '@/shared/theme/ThemeToggle'
import { navegacion, type ItemNav } from './navegacion'

const perteneceA = (item: ItemNav, pathname: string) =>
  [item.ruta, ...(item.prefijos ?? [])].some((ruta) => ruta && pathname.startsWith(ruta))

export function AppLayout() {
  const { usuario, salir } = useAuth()
  const { pathname } = useLocation()
  const seccion = navegacion.find((item) => perteneceA(item, pathname))

  return (
    <div className="flex min-h-svh bg-background text-foreground">
      <Rail />
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-14 items-center gap-4 border-b border-border px-4 lg:px-6">
          <h1 className="text-sm font-semibold">{seccion?.etiqueta ?? 'Sistema de Gestión de Morosidad'}</h1>

          <div className="ml-auto">
            <ThemeToggle />
          </div>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" className="h-auto gap-2.5 py-1 pl-2 pr-1.5">
                <span className="hidden text-right leading-tight sm:block">
                  <span className="block text-xs font-medium">{usuario?.nombre ?? 'Sin identificar'}</span>
                  <span className="block text-[11px] text-muted-foreground">
                    {etiquetaRol(usuario?.roles[0])}
                  </span>
                </span>
                <span className="flex size-7 items-center justify-center rounded-sm bg-secondary text-[11px] font-medium">
                  {iniciales(usuario?.nombre)}
                </span>
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
              <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
                {usuario?.email}
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem onSelect={() => void salir()}>
                <SignOut className="size-4" aria-hidden /> Cerrar sesión
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </header>

        <main className="min-w-0 flex-1 p-4 lg:p-6">
          <Outlet />
        </main>
      </div>
    </div>
  )
}

function iniciales(nombre?: string) {
  const partes = nombre?.trim().split(/\s+/).filter(Boolean) ?? []
  const letras = (partes[0]?.[0] ?? '') + (partes[1]?.[0] ?? '')

  return letras.toUpperCase() || '?'
}

function Rail() {
  const { usuario, puede } = useAuth()
  const { pathname } = useLocation()
  const esAdministrador = usuario?.roles.includes('ADMINISTRADOR') ?? false
  // Solo secciones implementadas y permitidas: un ícono deshabilitado no le sirve al usuario.
  const elementos = navegacion.filter((item) => item.ruta
    && (!item.permiso || puede(item.permiso))
    && (!item.soloAdministrador || esAdministrador))

  return (
    <nav
      aria-label="Secciones"
      className="flex w-14 shrink-0 flex-col items-center gap-1 border-r border-border bg-sidebar py-3"
    >
      <img
        src="/escudo-san-jose.png"
        alt="Intendencia de San José"
        width={266}
        height={241}
        className="mb-4 h-9 w-auto"
      />

      {elementos.map((item) => {
        const { clave, etiqueta, icono: Icono, ruta } = item
        return (
          <Tooltip key={clave}>
            <TooltipTrigger asChild>
              <NavLink
                to={ruta ?? '/'}
                className={({ isActive }) =>
                  cn(
                    'relative flex size-9 items-center justify-center rounded-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:outline-2 focus-visible:outline-ring',
                    (isActive || perteneceA(item, pathname)) &&
                      'bg-sidebar-accent text-foreground before:absolute before:-left-[9px] before:h-5 before:w-0.5 before:bg-primary',
                  )
                }
              >
                <Icono className="size-5" weight="regular" aria-hidden />
                <span className="sr-only">{etiqueta}</span>
              </NavLink>
            </TooltipTrigger>
            <TooltipContent side="right">{etiqueta}</TooltipContent>
          </Tooltip>
        )
      })}
    </nav>
  )
}

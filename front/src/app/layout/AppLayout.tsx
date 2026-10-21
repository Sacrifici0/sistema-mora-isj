import { useState, type ReactElement } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router'
import { SidebarSimple, SignOut } from '@phosphor-icons/react'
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

const CLAVE_CONTRAIDA = 'barra-lateral-contraida'

/** Preferencia del navegador: si el almacenamiento no está disponible, la barra arranca expandida. */
function leerContraida() {
  try {
    return localStorage.getItem(CLAVE_CONTRAIDA) === '1'
  } catch {
    return false
  }
}

function guardarContraida(contraida: boolean) {
  try {
    localStorage.setItem(CLAVE_CONTRAIDA, contraida ? '1' : '0')
  } catch {
    // Sin almacenamiento la preferencia dura hasta recargar.
  }
}

/** Contraída, el nombre pasa a un tooltip; expandida ya está a la vista. */
function ConTooltip({ activo, etiqueta, children }: { activo: boolean; etiqueta: string; children: ReactElement }) {
  if (!activo) return children
  return (
    <Tooltip>
      <TooltipTrigger asChild>{children}</TooltipTrigger>
      <TooltipContent side="right">{etiqueta}</TooltipContent>
    </Tooltip>
  )
}

function Rail() {
  const { usuario, puede } = useAuth()
  const { pathname } = useLocation()
  const [contraida, setContraida] = useState(leerContraida)
  const esAdministrador = usuario?.roles.includes('ADMINISTRADOR') ?? false
  // Solo secciones implementadas y permitidas: un ícono deshabilitado no le sirve al usuario.
  const elementos = navegacion.filter((item) => item.ruta
    && (!item.permiso || puede(item.permiso))
    && (!item.soloAdministrador || esAdministrador))

  function alternar() {
    setContraida((previo) => {
      guardarContraida(!previo)
      return !previo
    })
  }

  const etiquetaAlternar = contraida ? 'Expandir barra lateral' : 'Contraer barra lateral'

  return (
    <nav
      aria-label="Secciones"
      className={cn(
        'sticky top-0 flex h-svh shrink-0 flex-col gap-1 overflow-hidden border-r border-border bg-sidebar px-2.5 py-3 transition-[width] duration-200 motion-reduce:transition-none',
        contraida ? 'w-14' : 'w-56',
      )}
    >
      <div className="mb-4 flex h-9 items-center gap-2.5">
        <img
          src="/escudo-san-jose.png"
          alt="Intendencia de San José"
          width={266}
          height={241}
          className="h-9 w-9 shrink-0 object-contain"
        />
        {/* Misma estructura que el nombre en el ingreso: primera línea liviana y segunda en negrita. */}
        {!contraida && (
          <span className="whitespace-nowrap font-marca text-[0.95rem] leading-[1.05] text-marca-texto">
            <span className="block font-normal">Sistema de</span>
            <strong className="block font-bold">Gestión de Morosidad</strong>
          </span>
        )}
      </div>

      {elementos.map((item) => {
        const { clave, etiqueta, icono: Icono, ruta } = item
        return (
          <ConTooltip key={clave} activo={contraida} etiqueta={etiqueta}>
            <NavLink
              to={ruta ?? '/'}
              className={({ isActive }) =>
                cn(
                  'relative flex h-9 shrink-0 items-center gap-3 rounded-sm px-2 text-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:outline-2 focus-visible:outline-ring',
                  contraida ? 'w-9' : 'w-full',
                  (isActive || perteneceA(item, pathname)) &&
                    'bg-sidebar-accent text-foreground before:absolute before:-left-[9px] before:h-5 before:w-0.5 before:bg-primary',
                )
              }
            >
              <Icono className="size-5 shrink-0" weight="regular" aria-hidden />
              <span className={cn('truncate', contraida && 'sr-only')}>{etiqueta}</span>
            </NavLink>
          </ConTooltip>
        )
      })}

      <ConTooltip activo={contraida} etiqueta={etiquetaAlternar}>
        <button
          type="button"
          onClick={alternar}
          aria-expanded={!contraida}
          aria-label={etiquetaAlternar}
          className={cn(
            'mt-auto flex h-9 shrink-0 items-center gap-3 rounded-sm px-2 text-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:outline-2 focus-visible:outline-ring',
            contraida ? 'w-9' : 'w-full',
          )}
        >
          <SidebarSimple className="size-5 shrink-0" aria-hidden />
          {!contraida && <span className="truncate">Contraer</span>}
        </button>
      </ConTooltip>
    </nav>
  )
}

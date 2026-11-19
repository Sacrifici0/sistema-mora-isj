import { Suspense, useState, useSyncExternalStore, type ReactElement } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router'
import { puedeAcceder } from '@/shared/auth/accesos'
import { CircleNotch, Moon, SidebarSimple, SignOut, Sun } from '@phosphor-icons/react'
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
import { useTheme } from '@/shared/theme/useTheme'
import { itemsVisibles, navegacion, perteneceA, type ItemNav } from './navegacion'
import { ImportacionesProvider } from '@/features/sincronizacion/ImportacionesProvider'
import { useImportaciones } from '@/features/sincronizacion/useImportaciones'
import { enCurso } from '@/features/sincronizacion/ejecuciones'

export function AppLayout() {
  const { usuario } = useAuth()
  const { pathname } = useLocation()
  const seccion = navegacion.find((item) => perteneceA(item, pathname))
  const esCartera = pathname.replace(/\/+$/, '').toLowerCase() === '/cartera'

  return (
    <ImportacionesProvider key={usuario?.id}>
    <div className={cn('flex min-h-svh bg-background text-foreground', esCartera && 'h-dvh overflow-hidden')}>
      <Rail />
      <main className={cn('min-w-0 flex-1 p-4 lg:p-6', esCartera && 'flex min-h-0 flex-col')}>
        {/* Sin header aparte: el título de la sección y el usuario comparten la fila superior. */}
        {/* Cartera va sin separador: su resumen ya funciona como cabecera del contenido. */}
        <header
          className={cn(
            'mb-4 flex shrink-0 items-center justify-between gap-4',
            seccion?.clave !== 'cartera' && 'border-b border-border pb-4',
          )}
        >
          <h1 className="font-marca text-[1.5rem] font-bold leading-tight text-foreground">
            {seccion?.etiqueta ?? 'Sistema de Gestión de Morosidad'}
          </h1>
          <MenuUsuario />
        </header>
        <Suspense fallback={<p role="status" className="text-sm text-muted-foreground">Cargando…</p>}>
          <Outlet />
        </Suspense>
      </main>
    </div>
    </ImportacionesProvider>
  )
}

function MenuUsuario() {
  const { usuario, salir } = useAuth()

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" className="h-auto gap-3 py-1 pl-2.5 pr-1.5">
          <span className="hidden text-right leading-tight sm:block">
            <span className="block text-sm font-medium">{usuario?.nombre ?? 'Sin identificar'}</span>
            <span className="block text-xs text-muted-foreground">
              {etiquetaRol(usuario?.roles[0])}
            </span>
          </span>
          <span className="flex size-9 items-center justify-center rounded-sm bg-secondary text-sm font-medium">
            {iniciales(usuario?.nombre)}
          </span>
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-56">
        <DropdownMenuLabel className="text-xs font-normal text-muted-foreground">
          {usuario?.email}
        </DropdownMenuLabel>
        <DropdownMenuSeparator />
        <ItemTema />
        <DropdownMenuSeparator />
        <DropdownMenuItem
          onSelect={() => void salir()}
          className="focus:bg-destructive/10 focus:text-destructive dark:focus:bg-destructive/20"
        >
          <SignOut className="size-4 group-focus/dropdown-menu-item:text-destructive!" aria-hidden /> Cerrar sesión
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}

/** El menú queda abierto al cambiar de tema, para ver el resultado sin volver a abrirlo. */
function ItemTema() {
  const { tema, alternarTema } = useTheme()
  const oscuro = tema === 'dark'

  return (
    <DropdownMenuItem
      onSelect={(evento) => {
        evento.preventDefault()
        alternarTema()
      }}
    >
      {oscuro ? <Sun className="size-4" aria-hidden /> : <Moon className="size-4" aria-hidden />}
      {oscuro ? 'Modo claro' : 'Modo oscuro'}
    </DropdownMenuItem>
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

const pantallaEstrecha = () => window.matchMedia('(max-width: 639px)')
function escucharAncho(actualizar: () => void) {
  const consulta = pantallaEstrecha()
  consulta.addEventListener('change', actualizar)
  return () => consulta.removeEventListener('change', actualizar)
}

function Rail() {
  const { usuario } = useAuth()
  const { historial } = useImportaciones()
  const sincronizando = historial.some(enCurso)
  const [preferenciaContraida, setContraida] = useState(leerContraida)
  const movil = useSyncExternalStore(escucharAncho, () => pantallaEstrecha().matches)
  const contraida = movil || preferenciaContraida
  const elementos = usuario ? itemsVisibles(navegacion, (ruta) => puedeAcceder(usuario, ruta)) : []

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
        'sticky top-0 flex h-svh shrink-0 flex-col overflow-hidden border-r border-border bg-sidebar transition-[width] duration-200 motion-reduce:transition-none',
        contraida ? 'w-14' : 'w-56',
      )}
    >
      {/* Mismo margen superior que el contenido (p-4 / lg:p-6) y mismo alto que la fila del título: quedan alineados. */}
      <div className="mt-4 flex h-11 shrink-0 items-center gap-2.5 px-2.5 lg:mt-6">
        <img
          src={`${import.meta.env.BASE_URL}escudo-san-jose.png`}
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

      <div className="flex min-h-0 flex-1 flex-col gap-1 px-2.5 py-3">
        {elementos.map((item) => (
          <div key={item.clave} className="flex shrink-0 flex-col gap-1">
            <EnlaceNav item={item} contraida={contraida} cargando={item.clave === 'sincronizacion' && sincronizando} />
            {item.hijos?.map((hijo) => (
              <EnlaceNav key={hijo.clave} item={hijo} contraida={contraida} subitem />
            ))}
          </div>
        ))}

        {!movil && <ConTooltip activo={contraida} etiqueta={etiquetaAlternar}>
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
        </ConTooltip>}
      </div>
    </nav>
  )
}

function EnlaceNav({ item, contraida, cargando = false, subitem = false }: {
  item: ItemNav
  contraida: boolean
  cargando?: boolean
  subitem?: boolean
}) {
  const { pathname } = useLocation()
  const { etiqueta, icono: Icono } = item
  const etiquetaAccesible = cargando ? `${etiqueta}: en curso` : etiqueta
  // Un padre sin ruta propia lleva a su primera subopción.
  const destino = item.ruta ?? item.hijos?.[0]?.ruta ?? '/'
  // Con una subopción activa, la marca lateral queda en ella y el padre solo se resalta.
  const hijoActivo = item.hijos?.some((hijo) => perteneceA(hijo, pathname)) ?? false

  return (
    <ConTooltip activo={contraida} etiqueta={etiquetaAccesible}>
      <NavLink
        to={destino}
        aria-label={etiquetaAccesible}
        className={({ isActive }) =>
          cn(
            'relative flex h-9 shrink-0 items-center gap-3 rounded-sm px-2 text-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:outline-2 focus-visible:outline-ring',
            contraida ? 'w-9' : 'w-full',
            subitem && !contraida && 'h-8 pl-9',
            hijoActivo
              ? 'text-foreground'
              : (isActive || perteneceA(item, pathname)) &&
                'bg-sidebar-accent text-foreground before:absolute before:-left-[9px] before:h-5 before:w-0.5 before:bg-primary',
          )
        }
      >
        {cargando
          ? <CircleNotch className="size-5 shrink-0 animate-spin motion-reduce:animate-none" aria-hidden />
          : !subitem || contraida
            ? <Icono className="size-5 shrink-0" weight="regular" aria-hidden />
            : null}
        <span className={cn('truncate', contraida && 'sr-only')}>{etiqueta}</span>
      </NavLink>
    </ConTooltip>
  )
}

import { Suspense, useState, useSyncExternalStore, type ReactElement } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router'
import { puedeAcceder } from '@/shared/auth/accesos'
import { CaretDown, CaretUpDown, CircleNotch, Copy, Headset, Moon, SignOut, Sun } from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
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

  return (
    <ImportacionesProvider key={usuario?.id}>
    <div className="flex min-h-svh bg-background text-foreground">
      <Rail />
      <main className="min-w-0 flex-1 p-4 lg:p-6">
        {/* El título de la sección y la marca del sistema comparten la fila superior; el usuario está en la barra lateral. */}
        <header className="mb-4 flex shrink-0 items-center justify-between gap-4">
          <h1 className="font-marca text-[1.5rem] font-bold leading-tight text-marca-texto">
            {seccion?.etiqueta ?? 'Sistema de Gestión de Morosidad'}
          </h1>
          <Marca />
        </header>
        <Suspense fallback={<p role="status" className="text-sm text-muted-foreground">Cargando…</p>}>
          <Outlet />
        </Suspense>
      </main>
    </div>
    </ImportacionesProvider>
  )
}

/** Misma estructura que el nombre en el ingreso: primera línea liviana y segunda en negrita. */
function Marca() {
  return (
    <div className="flex items-center gap-2.5">
      <span className="hidden text-right font-marca text-[0.95rem] leading-[1.05] text-marca-texto sm:block">
        <span className="block font-normal">Sistema de</span>
        <strong className="block font-bold">Gestión de Morosidad</strong>
      </span>
      <img
        src={`${import.meta.env.BASE_URL}escudo-san-jose.png`}
        alt="Intendencia de San José"
        width={266}
        height={241}
        className="h-9 w-9 shrink-0 object-contain"
      />
    </div>
  )
}

function MenuUsuario({ contraida }: { contraida: boolean }) {
  const { usuario, salir } = useAuth()

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" className={cn('h-11 gap-2.5', contraida ? 'w-9 justify-center px-0' : 'w-full justify-start px-1')} aria-label={contraida ? `Menú de ${usuario?.nombre ?? 'usuario'}` : undefined}>
          <span className="flex size-9 shrink-0 items-center justify-center rounded-sm bg-secondary text-sm font-medium">
            {iniciales(usuario?.nombre)}
          </span>
          {!contraida && (
            <span className="min-w-0 flex-1 text-left leading-tight">
              <span className="block truncate text-sm font-medium">{usuario?.nombre ?? 'Sin identificar'}</span>
              <span className="block truncate text-xs text-muted-foreground">
                {etiquetaRol(usuario?.roles[0])}
              </span>
            </span>
          )}
          {!contraida && <CaretUpDown className="size-4 shrink-0 text-muted-foreground" aria-hidden />}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start" className="w-56">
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
  // Solo en pantallas angostas la barra queda en íconos.
  const contraida = useSyncExternalStore(escucharAncho, () => pantallaEstrecha().matches)
  const elementos = usuario ? itemsVisibles(navegacion, (ruta) => puedeAcceder(usuario, ruta)) : []

  return (
    <nav
      aria-label="Secciones"
      className={cn(
        'sticky top-0 flex h-svh shrink-0 flex-col overflow-hidden border-r border-border bg-sidebar',
        contraida ? 'w-14' : 'w-64',
      )}
    >
      {/* Mismo margen superior que el contenido (p-4 / lg:p-6) y mismo alto que la fila del título: quedan alineados. */}
      <div className="mt-4 flex h-11 shrink-0 items-center px-2.5 lg:mt-6">
        <MenuUsuario contraida={contraida} />
      </div>

      <div className="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto px-2.5 py-3">
        {elementos.filter((item) => item.clave !== 'configuracion').map((item) => (
          <ItemNavegacion key={item.clave} item={item} contraida={contraida} cargando={item.clave === 'sincronizacion' && sincronizando} />
        ))}

        <div className="mt-auto flex shrink-0 flex-col gap-1 border-t border-border pt-3">
          {elementos.filter((item) => item.clave === 'configuracion').map((item) => (
            <ItemNavegacion key={item.clave} item={item} contraida={contraida} />
          ))}

          <Ayuda contraida={contraida} />
        </div>
      </div>
    </nav>
  )
}

/** Para reportar un problema: junta los datos que necesita soporte y los copia en un toque. */
function Ayuda({ contraida }: { contraida: boolean }) {
  const { usuario } = useAuth()
  const { pathname, search } = useLocation()
  const datos = [
    `Pantalla: ${pathname}${search}`,
    `Usuario: ${usuario?.email ?? 'sin identificar'} (${etiquetaRol(usuario?.roles[0])})`,
    `Navegador: ${navigator.userAgent}`,
  ].join('\n')

  async function copiar() {
    try {
      // La hora se toma al copiar: queda la del momento del reporte.
      await navigator.clipboard.writeText(`${datos}\nFecha y hora: ${new Date().toLocaleString('es-UY')}`)
      toast.success('Datos copiados.')
    } catch {
      toast.error('No se pudieron copiar los datos. Seleccioná el texto y copialo a mano.')
    }
  }

  return (
    <Popover>
      <ConTooltip activo={contraida} etiqueta="Ayuda">
        <PopoverTrigger
          aria-label="Ayuda"
          className={cn(
            'flex h-9 shrink-0 items-center gap-3 rounded-sm px-2 text-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:outline-2 focus-visible:outline-ring',
            contraida ? 'w-9' : 'w-full',
          )}
        >
          <Headset className="size-5 shrink-0" aria-hidden />
          {!contraida && <span className="truncate">Ayuda</span>}
        </PopoverTrigger>
      </ConTooltip>
      <PopoverContent side="right" align="end" className="w-80 space-y-3 p-4">
        <div className="space-y-1">
          <p className="font-semibold">¿Encontraste un problema?</p>
          <p className="text-sm text-muted-foreground">Copiá estos datos y enviáselos a soporte junto con lo que estabas haciendo.</p>
        </div>
        <pre className="max-h-40 overflow-auto whitespace-pre-wrap break-all rounded-sm bg-muted p-2 text-xs">{datos}</pre>
        <Button className="w-full" onClick={() => void copiar()}><Copy aria-hidden />Copiar datos</Button>
      </PopoverContent>
    </Popover>
  )
}

function ItemNavegacion({ item, contraida, cargando = false }: { item: ItemNav; contraida: boolean; cargando?: boolean }) {
  const { pathname } = useLocation()
  const activo = item.hijos?.some((hijo) => perteneceA(hijo, pathname)) ?? false
  const [abierto, setAbierto] = useState(activo)
  const [activoPrevio, setActivoPrevio] = useState(activo)
  // Al entrar a una subopción desde otro lado, su grupo se abre solo.
  if (activo !== activoPrevio) {
    setActivoPrevio(activo)
    if (activo) setAbierto(true)
  }

  if (!item.hijos || contraida) {
    return (
      <div className="flex shrink-0 flex-col gap-1">
        <EnlaceNav item={item} contraida={contraida} cargando={cargando} />
        {item.hijos?.map((hijo) => <EnlaceNav key={hijo.clave} item={hijo} contraida={contraida} subitem />)}
      </div>
    )
  }

  const { etiqueta, icono: Icono } = item
  const idGrupo = `grupo-${item.clave}`
  return (
    <div className="flex shrink-0 flex-col">
      <button
        type="button"
        aria-expanded={abierto}
        aria-controls={idGrupo}
        onClick={() => setAbierto((previo) => !previo)}
        className={cn(
          'flex h-9 w-full shrink-0 items-center gap-3 rounded-sm px-2 text-sm text-muted-foreground transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:outline-2 focus-visible:outline-ring',
          activo && 'text-foreground',
        )}
      >
        {cargando
          ? <CircleNotch className="size-5 shrink-0 animate-spin motion-reduce:animate-none" aria-hidden />
          : <Icono className="size-5 shrink-0" weight="regular" aria-hidden />}
        <span className="flex-1 truncate text-left">{etiqueta}{cargando && <span className="sr-only">: en curso</span>}</span>
        <CaretDown className={cn('size-3.5 shrink-0 transition-transform duration-200 ease-in-out motion-reduce:transition-none', abierto && 'rotate-180')} aria-hidden />
      </button>
      <div
        id={idGrupo}
        inert={!abierto}
        className={cn('grid transition-[grid-template-rows] duration-200 ease-in-out motion-reduce:transition-none', abierto ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]')}
      >
        <div className="min-h-0 overflow-clip">
          <div className="flex flex-col gap-1 pt-1">
            {item.hijos.map((hijo) => <EnlaceNav key={hijo.clave} item={hijo} contraida={false} subitem />)}
          </div>
        </div>
      </div>
    </div>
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

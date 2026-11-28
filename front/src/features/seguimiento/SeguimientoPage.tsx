import { Eye, Plus } from '@phosphor-icons/react'
import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero, formatearFecha } from '@/shared/lib/formato'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { BarraFiltros, CajaResultados, CampoBusqueda, EstadoResultados, FiltroSelect, SinResultados } from '@/shared/ui/BarraFiltros'
import { listarMuestras } from './api/seguimiento'
import { CrearMuestraPanel } from './components/CrearMuestraPanel'
import type { Muestra } from './types/seguimiento'
import {
  EstadoGeneracionMuestra,
  generacionEnCurso,
} from './components/EstadoGeneracionMuestra'

const DEFECTOS = { q: '', estado: '' }
const COLUMNAS = [
  'Muestra',
  'Padrones',
  'Cortes',
  'Último corte',
  'Estado',
  'Generación',
]
export function SeguimientoPage() {
  const { puede } = useAuth()
  const navegar = useNavigate()
  const [url, actualizar] = useEstadoUrl(DEFECTOS)
  const [busqueda, setBusqueda] = useState(url.q)
  const [qPrevia, setQPrevia] = useState(url.q)
  const [muestras, setMuestras] = useState<Muestra[]>([])
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [creando, setCreando] = useState(false)

  // Atrás o un enlace cambian `q` en la URL: el campo la sigue.
  if (qPrevia !== url.q) {
    setQPrevia(url.q)
    setBusqueda(url.q)
  }

  useEffect(() => {
  let vigente = true
  let temporizador: ReturnType<typeof setTimeout> | undefined

  const cargar = async () => {
    try {
      const filas = await listarMuestras()

      if (!vigente) return

      setMuestras(filas)
      setError(undefined)

      const hayGeneracionesActivas = filas.some(
        muestra => generacionEnCurso(
          muestra.estado_generacion
        )
      )

      if (hayGeneracionesActivas) {
        temporizador = setTimeout(cargar, 5000)
      }

    } catch (e: unknown) {
      if (!vigente) return

      setError(
        e instanceof Error
          ? e.message
          : 'No se pudieron cargar las muestras.'
      )

      temporizador = setTimeout(cargar, 5000)

    } finally {
      if (vigente) {
        setCargando(false)
      }
    }
  }

  void cargar()

  return () => {
    vigente = false

    if (temporizador !== undefined) {
      clearTimeout(temporizador)
    }
  }
}, [])

  // ponytail: filtro en el navegador porque la API devuelve todas las muestras; paginar en el backend si pasan de unos cientos.
  const texto = url.q.toLocaleLowerCase('es')
  const filas = muestras.filter(m => (!url.estado || m.estado === url.estado) && (!texto || m.nombre.toLocaleLowerCase('es').includes(texto) || (m.descripcion ?? '').toLocaleLowerCase('es').includes(texto)))
  const aplicados = [url.q && `«${url.q}»`, url.estado && (url.estado === 'activa' ? 'estado activa' : 'estado archivada')].filter(Boolean) as string[]
  const limpiar = () => { setBusqueda(''); actualizar({ q: '', estado: '' }) }

  return (
    <div className="space-y-4">
      <BarraFiltros>
        <CampoBusqueda consultaAplicada={url.q} valor={busqueda} onCambiar={setBusqueda} onBuscar={q => actualizar({ q })} ayuda="nombre o descripción de la muestra" />
        <FiltroSelect etiqueta="Estado" valor={url.estado} opciones={[{ valor: 'activa', texto: 'Activas' }, { valor: 'archivada', texto: 'Archivadas' }]} onCambiar={estado => actualizar({ estado })} />
        {puede('gestionar_seguimiento') && <Button className="h-10 rounded-lg" onClick={() => setCreando(true)}><Plus aria-hidden />Nueva muestra</Button>}
      </BarraFiltros>

      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}

      <CajaResultados etiqueta="Muestras" estado={<EstadoResultados cargando={cargando} total={filas.length} singular="muestra" plural="muestras" aplicados={aplicados} onLimpiar={limpiar} />}>
        {!cargando && filas.length === 0
          ? <SinResultados
              mensaje={muestras.length === 0 ? 'Todavía no hay muestras de seguimiento.' : 'No hay muestras que coincidan con los filtros.'}
              ayuda={muestras.length === 0 ? 'Creá una muestra para comparar la deuda antes y después de las gestiones.' : undefined}
              onLimpiar={aplicados.length > 0 ? limpiar : undefined}
            />
          : <div className="overflow-x-auto">
            <table className="w-full min-w-[44rem] border-collapse text-sm">
              <thead className="tabla-encabezado">
                <tr>
                  {COLUMNAS.map(titulo => <th key={titulo} scope="col" className="whitespace-nowrap px-3 py-2.5 text-left">{titulo}</th>)}
                  <th scope="col" className="px-3 py-2.5"><span className="sr-only">Acciones</span></th>
                </tr>
              </thead>
              <tbody>
                {cargando && Array.from({ length: 4 }).map((_, i) => (
                  <tr key={i} className="border-b border-border last:border-b-0">
                    {[...COLUMNAS, 'acciones'].map(c => <td key={c} className="px-3 py-3"><Skeleton className="h-3.5 w-full" /></td>)}
                  </tr>
                ))}
                {!cargando && filas.map(muestra => (
                  <tr key={muestra.id} className="border-b border-border transition-colors last:border-b-0 hover:bg-secondary/60">
                    <td className="px-3 py-3">
                      <Link className="font-medium underline-offset-2 hover:text-marca-texto hover:underline" to={`/seguimiento/${muestra.id}`}>{muestra.nombre}</Link>
                      <span className="block text-xs text-muted-foreground">
                      {muestra.criterio.tipo === 'cartera'
                        ? 'Toda la cartera pendiente'
                        : muestra.criterio.tipo === 'rango'
                          ? `Inicio de la mora: ${formatearFecha(muestra.criterio.desde)} a ${formatearFecha(muestra.criterio.hasta)}`
                          : 'Selección individual'}
                      </span>
                    </td>
                    <td className="px-3 py-3 tabular-nums">
                      {muestra.estado_generacion === 'completada'
                        ? formatearEntero(muestra.padrones_count)
                        : '—'}
                    </td>

                    <td className="px-3 py-3 tabular-nums">
                      {muestra.estado_generacion === 'completada'
                        ? formatearEntero(muestra.cortes_count)
                        : '—'}
                    </td>

                    <td className="px-3 py-3 tabular-nums">
                      {muestra.estado_generacion === 'completada'
                        ? formatearFecha(muestra.ultimo_corte)
                        : '—'}
                    </td>
                    <td className="px-3 py-3"><Badge variant={muestra.estado === 'activa' ? 'exito' : 'secondary'}>{muestra.estado === 'activa' ? 'Activa' : 'Archivada'}</Badge></td>
                    <td className="px-3 py-3">
                    <EstadoGeneracionMuestra
                      estado={muestra.estado_generacion}
                    />
                  </td>
                    <td className="px-3 py-3 text-right">
                      <Button variant="outline" size="sm" asChild>
                        <Link to={`/seguimiento/${muestra.id}`} aria-label={`Ver detalle de la muestra ${muestra.nombre}`}><Eye aria-hidden />Ver detalle</Link>
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>}
      </CajaResultados>

      {creando && <CrearMuestraPanel abierto onCerrar={() => setCreando(false)} onCreada={muestra => navegar(`/seguimiento/${muestra.id}`)} />}
    </div>
  )
}

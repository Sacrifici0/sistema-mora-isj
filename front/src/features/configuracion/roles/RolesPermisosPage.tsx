import { useEffect, useRef, useState } from 'react'
import { toast } from 'sonner'
import { ArrowClockwise, ArrowCounterClockwise, Check, CircleNotch } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { api, ApiError } from '@/shared/api/http'
import { etiquetaRol } from '@/shared/lib/etiquetas'
import { datosGuardado, type MatrizPermisos } from './matriz'
import { SkeletonConfiguracion } from '../SkeletonConfiguracion'

const ruta = '/configuracion/roles-permisos'

export function RolesPermisosPage() {
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ intento: number; matriz?: MatrizPermisos; error?: string }>()
  useEffect(() => {
    const controlador = new AbortController()
    api.get<{ data: MatrizPermisos }>(ruta, { signal: controlador.signal })
      .then(({ data }) => { if (!controlador.signal.aborted) setResultado({ intento, matriz: data }) })
      .catch(e => { if (!controlador.signal.aborted) setResultado({ intento, error: e instanceof Error ? e.message : 'No se pudieron cargar los permisos.' }) })
    return () => controlador.abort()
  }, [intento])
  const vigente = resultado?.intento === intento
  return <section className="space-y-5" aria-labelledby="titulo-roles-permisos">
    <h2 id="titulo-roles-permisos" className="text-lg font-semibold">Roles y permisos</h2>
    {!vigente ? <SkeletonConfiguracion mensaje="Cargando permisos…" columnas={(resultado?.matriz?.roles.length ?? 3) + 1} matriz /> : resultado.error ? <div role="alert" className="flex flex-wrap items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm"><span>{resultado.error}</span><Button variant="secondary" className="h-8 gap-1.5 rounded-sm" onClick={() => setIntento(n => n + 1)}><ArrowClockwise className="size-3.5" aria-hidden />Reintentar</Button></div>
      : resultado.matriz && <EditorMatriz key={intento} inicial={resultado.matriz} onRecargar={() => setIntento(n => n + 1)} />}
  </section>
}

function EditorMatriz({ inicial, onRecargar }: { inicial: MatrizPermisos; onRecargar: () => void }) {
  const [matriz, setMatriz] = useState(inicial)
  const [seleccion, setSeleccion] = useState<Record<number, string[]>>({})
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState('')
  const [conflicto, setConflicto] = useState(false)
  const ocupado = useRef(false)
  const datos = datosGuardado(matriz, seleccion)
  const cambios = JSON.stringify(datos.roles) !== JSON.stringify(datosGuardado(matriz, {}).roles)
  useEffect(() => {
    if (!cambios) return
    const advertir = (evento: BeforeUnloadEvent) => { evento.preventDefault(); evento.returnValue = '' }
    window.addEventListener('beforeunload', advertir)
    return () => window.removeEventListener('beforeunload', advertir)
  }, [cambios])
  async function guardar() {
    if (ocupado.current || conflicto || !cambios) return
    ocupado.current = true
    setGuardando(true)
    setError('')
    try {
      const { data } = await api.put<{ data: MatrizPermisos }>(ruta, datos)
      setMatriz(data)
      setSeleccion({})
      window.dispatchEvent(new Event('permisos-desactualizados'))
      toast.success('Permisos actualizados.')
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors).flat().join(' ') || e.message) : 'No se pudo guardar la matriz. Intentá nuevamente.')
      if (e instanceof ApiError && e.status === 409) setConflicto(true)
    } finally { ocupado.current = false; setGuardando(false) }
  }
  return <>
    <div className="overflow-x-auto border-y border-border">
      <table className="w-full text-left text-sm">
        <caption className="sr-only">Permisos por rol. Las casillas editables se guardan con el botón Guardar cambios.</caption>
        <thead className="tabla-encabezado"><tr><th scope="col" className="min-w-60 px-3 py-2.5">Permiso</th>
          {matriz.roles.map(rol => <th key={rol.id} scope="col" className="min-w-28 px-3 py-2.5 text-center">{etiquetaRol(rol.nombre)}{rol.protegido && <span className="block text-xs font-normal text-muted-foreground">Protegido</span>}</th>)}
        </tr></thead>
        <tbody>{matriz.permisos.map(permiso => <tr key={permiso.nombre} className="border-t border-border">
          <th scope="row" className="px-3 py-3 font-normal">{permiso.descripcion}{permiso.protegido && <span className="block text-xs text-muted-foreground">Exclusivo del Administrador</span>}</th>
          {matriz.roles.map(rol => {
            const marcado = (seleccion[rol.id] ?? rol.permisos).includes(permiso.nombre)
            const protegido = rol.protegido || permiso.protegido
            return <td key={rol.id} className="px-3 py-3 text-center">
              {protegido ? <span aria-label={`${permiso.descripcion}: ${etiquetaRol(rol.nombre)}, ${marcado ? 'permitido' : 'no permitido'}, protegido`} className="text-muted-foreground">{marcado ? 'Sí' : 'No'}</span>
                : <Checkbox className="mx-auto" checked={marcado} disabled={guardando || conflicto} aria-label={`${permiso.descripcion}: ${etiquetaRol(rol.nombre)}`}
                  onCheckedChange={valor => setSeleccion(actual => {
                    const permisos = actual[rol.id] ?? rol.permisos
                    return { ...actual, [rol.id]: valor === true ? [...permisos, permiso.nombre] : permisos.filter(p => p !== permiso.nombre) }
                  })} />}
            </td>
          })}
        </tr>)}</tbody>
      </table>
    </div>
    {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
    <div className="flex flex-wrap items-center justify-between gap-3">
      <p role="status" className="text-sm text-muted-foreground">{guardando ? 'Guardando permisos…' : cambios ? 'Tenés cambios sin guardar.' : 'No hay cambios pendientes.'}</p>
      <div className="flex flex-wrap gap-2">
        {conflicto ? <Button variant="outline" className="h-8 gap-1.5 rounded-sm" onClick={onRecargar}><ArrowClockwise className="size-3.5" aria-hidden />Descartar mis cambios y cargar la matriz actual</Button>
          : <Button variant="outline" className="h-8 gap-1.5 rounded-sm" disabled={guardando || !cambios} onClick={() => { setSeleccion({}); setError('') }}><ArrowCounterClockwise className="size-3.5" aria-hidden />Descartar cambios</Button>}
        <Button className="h-8 gap-1.5 rounded-sm" disabled={guardando || conflicto || !cambios} onClick={() => void guardar()}>{guardando ? <CircleNotch className="size-3.5 animate-spin motion-reduce:animate-none" aria-hidden /> : <Check className="size-3.5" aria-hidden />}Guardar cambios</Button>
      </div>
    </div>
  </>
}

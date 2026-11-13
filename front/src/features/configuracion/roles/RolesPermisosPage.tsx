import { useEffect, useRef, useState } from 'react'
import { toast } from 'sonner'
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
    <div><h2 id="titulo-roles-permisos" className="text-lg font-semibold">Roles y permisos</h2>
      <p className="mt-1 text-sm text-muted-foreground">Los cambios se aplican a todos los usuarios de cada rol. Si tienen varios roles, sus permisos se suman.</p>
    </div>
    {!vigente ? <SkeletonConfiguracion mensaje="Cargando permisos…" columnas={(resultado?.matriz?.roles.length ?? 3) + 1} matriz /> : resultado.error ? <div role="alert" className="space-y-3"><p className="text-sm text-destructive">{resultado.error}</p><Button variant="outline" onClick={() => setIntento(n => n + 1)}>Reintentar</Button></div>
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
    <p className="rounded-sm border border-border bg-muted/30 p-3 text-sm">El rol Administrador y los permisos para administrar usuarios y roles están protegidos y no se pueden modificar desde esta matriz.</p>
    <div className="overflow-x-auto border-y border-border">
      <table className="w-full text-left text-sm">
        <caption className="sr-only">Permisos por rol. Las casillas editables se guardan con el botón Guardar cambios.</caption>
        <thead className="bg-muted/50"><tr><th scope="col" className="min-w-60 px-3 py-3 font-medium">Permiso</th>
          {matriz.roles.map(rol => <th key={rol.id} scope="col" className="min-w-28 px-3 py-3 text-center font-medium">{etiquetaRol(rol.nombre)}{rol.protegido && <span className="block text-xs font-normal text-muted-foreground">Protegido</span>}</th>)}
        </tr></thead>
        <tbody>{matriz.permisos.map(permiso => <tr key={permiso.nombre} className="border-t border-border">
          <th scope="row" className="px-3 py-3 font-normal">{permiso.descripcion}{permiso.protegido && <span className="block text-xs text-muted-foreground">Exclusivo del Administrador</span>}</th>
          {matriz.roles.map(rol => {
            const marcado = (seleccion[rol.id] ?? rol.permisos).includes(permiso.nombre)
            const protegido = rol.protegido || permiso.protegido
            return <td key={rol.id} className="px-3 py-3 text-center">
              {protegido ? <span aria-label={`${permiso.descripcion}: ${etiquetaRol(rol.nombre)}, ${marcado ? 'permitido' : 'no permitido'}, protegido`} className="text-muted-foreground">{marcado ? 'Sí' : '—'}</span>
                : <Checkbox checked={marcado} disabled={guardando || conflicto} aria-label={`${permiso.descripcion}: ${etiquetaRol(rol.nombre)}`}
                  onCheckedChange={valor => setSeleccion(actual => {
                    const permisos = actual[rol.id] ?? rol.permisos
                    return { ...actual, [rol.id]: valor === true ? [...permisos, permiso.nombre] : permisos.filter(p => p !== permiso.nombre) }
                  })} />}
            </td>
          })}
        </tr>)}</tbody>
      </table>
    </div>
    {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
    <div className="flex flex-wrap items-center justify-between gap-3">
      <p role="status" className="text-sm text-muted-foreground">{guardando ? 'Guardando permisos…' : cambios ? 'Tenés cambios sin guardar.' : 'No hay cambios pendientes.'}</p>
      <div className="flex flex-wrap gap-2">
        {conflicto ? <Button variant="outline" onClick={onRecargar}>Descartar mis cambios y cargar la matriz actual</Button>
          : <Button variant="outline" disabled={guardando || !cambios} onClick={() => { setSeleccion({}); setError('') }}>Descartar cambios</Button>}
        <Button disabled={guardando || conflicto || !cambios} onClick={() => void guardar()}>Guardar cambios</Button>
      </div>
    </div>
  </>
}

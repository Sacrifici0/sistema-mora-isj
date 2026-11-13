import { useEffect, useRef, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Switch } from '@/components/ui/switch'
import { ApiError } from '@/shared/api/http'
import { cambiarEstado, listar, obtener, obtenerGeneral, type Clasificacion, type General, type Listado } from './api'
import { EditorClasificacion, type SeleccionEditor } from './EditorClasificacion'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { etiquetasRangos } from './formulario'

type EstadoFila = {
  pendiente?: boolean
  estado?: Clasificacion['estado']
  error?: string
  requiereActualizar?: boolean
}

export function ClasificacionesMoraPage() {
  const [pagina, setPagina] = useState(1)
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ pagina: number; intento: number; listado?: Listado; general?: General; error?: string } | null>(null)
  const [editor, setEditor] = useState<SeleccionEditor | null>(null)
  const [filas, setFilas] = useState<Record<number, EstadoFila>>({})
  const mutando = useRef(new Set<number>())
  // Una lectura iniciada antes de guardar no debe reemplazar una versión confirmada más reciente.
  const confirmadas = useRef(new Map<number, Clasificacion>())
  const vigente = resultado?.pagina === pagina && resultado.intento === intento
  const cargando = !vigente
  const listado = vigente ? resultado.listado : undefined
  const general = vigente ? resultado.general : undefined
  const error = vigente ? resultado.error : undefined

  useEffect(() => {
    const controlador = new AbortController()
    Promise.all([listar(pagina, controlador.signal), obtenerGeneral(controlador.signal)])
      .then(([listado, general]) => {
        if (controlador.signal.aborted) return
        if (pagina > listado.meta.last_page) { setPagina(listado.meta.last_page); return }
        setResultado({ pagina, intento, listado: { ...listado, data: listado.data.map(clase => {
          const confirmada = confirmadas.current.get(clase.id)
          return confirmada && confirmada.version > clase.version ? confirmada : clase
        }) }, general })
      })
      .catch(e => { if (!controlador.signal.aborted) setResultado({ pagina, intento, error: e instanceof Error ? e.message : 'No se pudieron cargar las clasificaciones.' }) })
    return () => controlador.abort()
  }, [pagina, intento])

  const recargar = () => setIntento(n => n + 1)
  const actualizarFila = (clase: Clasificacion) => {
    const previa = confirmadas.current.get(clase.id)
    if (previa && previa.version > clase.version) return
    confirmadas.current.set(clase.id, clase)
    setResultado(actual => actual?.listado ? {
      ...actual,
      listado: { ...actual.listado, data: actual.listado.data.map(fila =>
        fila.id === clase.id && fila.version <= clase.version ? clase : fila) },
    } : actual)
  }
  const actualizarEstadoFila = (id: number, estado: EstadoFila) => setFilas(actual => ({ ...actual, [id]: estado }))
  const recuperarFila = async (id: number) => {
    if (mutando.current.has(id)) return
    mutando.current.add(id)
    actualizarEstadoFila(id, { pendiente: true, requiereActualizar: true })
    try {
      actualizarFila(await obtener(id))
      actualizarEstadoFila(id, {})
    } catch {
      actualizarEstadoFila(id, { requiereActualizar: true, error: 'No se pudo recuperar el estado actual. Volvé a intentarlo.' })
    } finally { mutando.current.delete(id) }
  }
  const alternar = async (clase: Clasificacion) => {
    if (mutando.current.has(clase.id)) return
    mutando.current.add(clase.id)
    actualizarEstadoFila(clase.id, { pendiente: true, estado: clase.estado === 'activo' ? 'inactivo' : 'activo' })
    try {
      const nueva = await cambiarEstado(clase)
      actualizarFila(nueva)
      actualizarEstadoFila(clase.id, {})
      toast.success(nueva.estado === 'activo' ? 'Clasificación activada.' : 'Clasificación desactivada.')
    } catch (e) {
      if (e instanceof ApiError && e.status === 409) {
        actualizarEstadoFila(clase.id, { pendiente: true, requiereActualizar: true })
        try {
          actualizarFila(await obtener(clase.id))
          actualizarEstadoFila(clase.id, { error: 'Otra edición modificó esta clasificación. Se recuperó el estado actual; revisalo antes de volver a cambiarlo.' })
        } catch {
          actualizarEstadoFila(clase.id, { requiereActualizar: true, error: 'Otra edición modificó esta clasificación y no se pudo recuperar su estado. Actualizá esta fila para continuar.' })
        }
      } else {
        actualizarEstadoFila(clase.id, { error: e instanceof Error ? e.message : 'No se pudo cambiar el estado.' })
      }
    } finally { mutando.current.delete(clase.id) }
  }

  return <section className="space-y-5" aria-labelledby="titulo-clasificaciones">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <h2 id="titulo-clasificaciones" className="text-lg font-semibold">Clasificaciones de mora</h2>
      <Button id="nueva-clasificacion" onClick={() => setEditor('nuevo')} disabled={cargando || !general}>Nueva clasificación</Button>
    </div>
    {general && <div className="flex flex-wrap items-center justify-between gap-3 rounded-sm border border-border bg-muted/30 p-4">
      <div><h3 className="text-sm font-medium">Configuración general de respaldo</h3><p className="mt-1 text-sm text-muted-foreground">{etiquetasRangos(general).map((rango, i) => `${['Temprana', 'Inicial', 'Tardía'][i]}: ${rango} días`).join(' · ')}</p></div>
      <Button variant="outline" onClick={() => setEditor('general')}>Editar rangos generales</Button>
    </div>}
    {error && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 p-3 text-sm"><p>{error}</p><Button variant="outline" onClick={recargar}>Actualizar listado</Button></div>}
    <p className="text-sm text-muted-foreground">Cada regla combina PADTIPO con códigos incluidos o excluidos. Los límites son propios de cada clasificación o heredados de la configuración general.</p>
    {cargando ? <SkeletonConfiguracion mensaje="Cargando clasificaciones…" columnas={8} /> : <div className="overflow-x-auto border-y border-border">
      <table className="w-full border-collapse text-left text-sm">
        <caption className="sr-only">Clasificaciones, reglas de códigos y rangos de mora en días</caption>
        <thead className="bg-muted/50"><tr>{['Clasificación', 'PADTIPO', 'Regla y códigos', 'Temprana', 'Inicial', 'Tardía', 'Estado', 'Acciones'].map(etiqueta => <th key={etiqueta} scope="col" className="whitespace-nowrap px-3 py-3 font-medium">{etiqueta}</th>)}</tr></thead>
        <tbody>
          {!cargando && listado?.data.length === 0 && <tr><td colSpan={8} className="p-8 text-center text-muted-foreground">No hay clasificaciones. Agregá la primera para definir sus códigos y rangos.</td></tr>}
          {listado?.data.map(clase => {
            const rangos = clase.configuracion ?? general
            const fila = filas[clase.id]
            const activa = (fila?.estado ?? clase.estado) === 'activo'
            return <tr key={clase.id} className="border-t border-border align-top">
              <th scope="row" className="max-w-xs px-3 py-3 font-medium"><span className="block">{clase.nombre}</span><span className="text-xs font-normal text-muted-foreground">{clase.configuracion ? 'Rangos propios' : 'Rangos generales'}</span></th>
              <td className="px-3 py-3 font-mono">{clase.pad_tipo ?? 'Sin definir'}</td>
              <td className="min-w-48 max-w-sm px-3 py-3"><span className="block">{clase.modo_codigos === 'incluye' ? 'Incluye' : clase.modo_codigos === 'excluye' ? 'Todos excepto' : 'Regla pendiente de configurar'}</span><span className="break-words font-mono text-xs text-muted-foreground">{clase.codigos?.join(', ')}</span></td>
              {(rangos ? etiquetasRangos(rangos) : ['Sin definir', 'Sin definir', 'Sin definir']).map((rango, i) => <td key={i} className="whitespace-nowrap px-3 py-3 tabular-nums">{rango}</td>)}
              <td className="px-3 py-3">
                <div className="flex items-center gap-2">
                  <Switch id={`estado-clasificacion-${clase.id}`} checked={activa}
                    onCheckedChange={() => void alternar(clase)}
                    disabled={fila?.pendiente || fila?.requiereActualizar}
                    aria-label={`Estado de ${clase.nombre}`}
                    aria-busy={fila?.pendiente || undefined}
                    aria-describedby={fila?.error || fila?.pendiente ? `mensaje-estado-${clase.id}` : undefined} />
                  <label htmlFor={`estado-clasificacion-${clase.id}`} className="min-w-14 text-sm">{activa ? 'Activa' : 'Inactiva'}</label>
                </div>
                {fila?.pendiente && <p id={`mensaje-estado-${clase.id}`} role="status" className="mt-1 text-xs text-muted-foreground">{fila.requiereActualizar ? 'Actualizando…' : 'Guardando…'}</p>}
                {fila?.error && <div className="mt-2 max-w-64 space-y-2">
                  <p id={`mensaje-estado-${clase.id}`} role="alert" className="text-xs text-destructive">{fila.error}</p>
                  {fila.requiereActualizar && <Button variant="outline" size="sm" onClick={() => void recuperarFila(clase.id)}>Actualizar estado</Button>}
                </div>}
              </td>
              <td className="px-3 py-3"><div className="flex gap-2">
                <Button variant="outline" size="sm" onClick={() => setEditor(clase.id)} disabled={fila?.pendiente} aria-label={`Editar ${clase.nombre}`}>Editar</Button>
              </div></td>
            </tr>
          })}
        </tbody>
      </table>
    </div>}
    {listado && <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
      <p aria-live="polite">{listado.meta.total} clasificaciones · Página {pagina} de {listado.meta.last_page}</p>
      <div className="flex gap-2"><Button variant="outline" onClick={() => setPagina(p => p - 1)} disabled={pagina <= 1}>Anterior</Button><Button variant="outline" onClick={() => setPagina(p => p + 1)} disabled={pagina >= listado.meta.last_page}>Siguiente</Button></div>
    </div>}
    <PresenciaPanel>{editor !== null && <EditorClasificacion key={editor} seleccion={editor} onCerrar={() => setEditor(null)} onGuardado={() => {
      if (editor === 'nuevo') setPagina(1)
      setEditor(null)
      recargar()
    }} />}</PresenciaPanel>
  </section>
}
import { SkeletonConfiguracion } from '../SkeletonConfiguracion'

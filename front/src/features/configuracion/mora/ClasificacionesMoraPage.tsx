import { useEffect, useRef, useState } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { ApiError } from '@/shared/api/http'
import { cambiarEstado, listar, obtenerGeneral, type Clasificacion, type General, type Listado } from './api'
import { EditorClasificacion, type SeleccionEditor } from './EditorClasificacion'
import { PresenciaPanel } from '@/components/ui/presencia-panel'
import { etiquetasRangos } from './formulario'

export function ClasificacionesMoraPage() {
  const [pagina, setPagina] = useState(1)
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ pagina: number; intento: number; listado?: Listado; general?: General; error?: string } | null>(null)
  const [editor, setEditor] = useState<SeleccionEditor | null>(null)
  const [ocupada, setOcupada] = useState<number | null>(null)
  const mutando = useRef(false)
  const [errorAccion, setErrorAccion] = useState<string>()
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
        setResultado({ pagina, intento, listado, general })
      })
      .catch(e => { if (!controlador.signal.aborted) setResultado({ pagina, intento, error: e instanceof Error ? e.message : 'No se pudieron cargar las clasificaciones.' }) })
    return () => controlador.abort()
  }, [pagina, intento])

  const recargar = () => { setErrorAccion(undefined); setIntento(n => n + 1) }
  const alternar = async (clase: Clasificacion) => {
    if (mutando.current) return
    mutando.current = true
    setOcupada(clase.id)
    setErrorAccion(undefined)
    try {
      const nueva = await cambiarEstado(clase)
      toast.success(nueva.estado === 'activo' ? 'Clasificación activada.' : 'Clasificación desactivada.')
      recargar()
    } catch (e) {
      setErrorAccion(e instanceof ApiError && e.status === 409
        ? 'La clasificación fue modificada por otra edición. Actualizá el listado antes de cambiar su estado.'
        : e instanceof Error ? e.message : 'No se pudo cambiar el estado.')
    } finally { setOcupada(null); mutando.current = false }
  }

  return <section className="space-y-5" aria-labelledby="titulo-clasificaciones">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <h2 id="titulo-clasificaciones" className="text-lg font-semibold">Clasificaciones de mora</h2>
      <Button id="nueva-clasificacion" onClick={() => setEditor('nuevo')} disabled={cargando || !general || ocupada !== null}>Nueva clasificación</Button>
    </div>
    {general && <div className="flex flex-wrap items-center justify-between gap-3 rounded-sm border border-border bg-muted/30 p-4">
      <div><h3 className="text-sm font-medium">Configuración general de respaldo</h3><p className="mt-1 text-sm text-muted-foreground">{etiquetasRangos(general).map((rango, i) => `${['Temprana', 'Inicial', 'Tardía'][i]}: ${rango} días`).join(' · ')}</p></div>
      <Button variant="outline" onClick={() => setEditor('general')} disabled={ocupada !== null}>Editar rangos generales</Button>
    </div>}
    {(error || errorAccion) && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 border-l-2 border-destructive bg-destructive/10 p-3 text-sm"><p>{error ?? errorAccion}</p><Button variant="outline" onClick={recargar} disabled={ocupada !== null}>Actualizar listado</Button></div>}
    <p className="text-sm text-muted-foreground">Cada regla combina PADTIPO con códigos incluidos o excluidos. Los límites son propios de cada clasificación o heredados de la configuración general.</p>
    <div className="overflow-x-auto border-y border-border">
      <table className="w-full border-collapse text-left text-sm">
        <caption className="sr-only">Clasificaciones, reglas de códigos y rangos de mora en días</caption>
        <thead className="bg-muted/50"><tr>{['Clasificación', 'PADTIPO', 'Regla y códigos', 'Temprana', 'Inicial', 'Tardía', 'Estado', 'Acciones'].map(etiqueta => <th key={etiqueta} scope="col" className="whitespace-nowrap px-3 py-3 font-medium">{etiqueta}</th>)}</tr></thead>
        <tbody>
          {cargando && <tr><td colSpan={8} className="p-8 text-center" role="status">Cargando clasificaciones…</td></tr>}
          {!cargando && listado?.data.length === 0 && <tr><td colSpan={8} className="p-8 text-center text-muted-foreground">No hay clasificaciones. Agregá la primera para definir sus códigos y rangos.</td></tr>}
          {listado?.data.map(clase => {
            const rangos = clase.configuracion ?? general
            return <tr key={clase.id} className="border-t border-border align-top">
              <th scope="row" className="max-w-xs px-3 py-3 font-medium"><span className="block">{clase.nombre}</span><span className="text-xs font-normal text-muted-foreground">{clase.configuracion ? 'Rangos propios' : 'Rangos generales'}</span></th>
              <td className="px-3 py-3 font-mono">{clase.pad_tipo ?? 'Sin definir'}</td>
              <td className="min-w-48 max-w-sm px-3 py-3"><span className="block">{clase.modo_codigos === 'incluye' ? 'Incluye' : clase.modo_codigos === 'excluye' ? 'Todos excepto' : 'Regla pendiente de configurar'}</span><span className="break-words font-mono text-xs text-muted-foreground">{clase.codigos?.join(', ')}</span></td>
              {(rangos ? etiquetasRangos(rangos) : ['Sin definir', 'Sin definir', 'Sin definir']).map((rango, i) => <td key={i} className="whitespace-nowrap px-3 py-3 tabular-nums">{rango}</td>)}
              <td className="px-3 py-3">{clase.estado === 'activo' ? 'Activa' : 'Inactiva'}</td>
              <td className="px-3 py-3"><div className="flex gap-2">
                <Button variant="outline" size="sm" onClick={() => setEditor(clase.id)} disabled={ocupada !== null} aria-label={`Editar ${clase.nombre}`}>Editar</Button>
                <Button variant="ghost" size="sm" onClick={() => void alternar(clase)} disabled={ocupada !== null} aria-label={`${clase.estado === 'activo' ? 'Desactivar' : 'Activar'} ${clase.nombre}`}>{ocupada === clase.id ? 'Guardando…' : clase.estado === 'activo' ? 'Desactivar' : 'Activar'}</Button>
              </div></td>
            </tr>
          })}
        </tbody>
      </table>
    </div>
    {listado && <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
      <p aria-live="polite">{listado.meta.total} clasificaciones · Página {pagina} de {listado.meta.last_page}</p>
      <div className="flex gap-2"><Button variant="outline" onClick={() => setPagina(p => p - 1)} disabled={pagina <= 1 || ocupada !== null}>Anterior</Button><Button variant="outline" onClick={() => setPagina(p => p + 1)} disabled={pagina >= listado.meta.last_page || ocupada !== null}>Siguiente</Button></div>
    </div>}
    <PresenciaPanel>{editor !== null && <EditorClasificacion key={editor} seleccion={editor} onCerrar={() => setEditor(null)} onGuardado={() => {
      if (editor === 'nuevo') setPagina(1)
      setEditor(null)
      recargar()
    }} />}</PresenciaPanel>
  </section>
}

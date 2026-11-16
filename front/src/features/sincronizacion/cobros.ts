export type ResumenCobros = { paginas: number; recibidas: number; creadas: number; actualizadas: number; sin_cambios: number; rechazadas: number; con_incidencias: number }
export type TareaCobros = { origen: string; desde: string; hasta: string; filtros?: { cm: string; numero_padron?: string }; estado: string; resumen?: ResumenCobros | null; provisional?: boolean; error?: string | null }
export type CoberturaCobros = { origen: string; desde: string | null; hasta_exclusivo: string | null; dias_pendientes: number }
export type EjecucionCobros = { id: number; version: number; estado: string; modo: string; mensaje: string; fecha_inicio: string; fecha_fin: string | null; tareas: TareaCobros[]; cobertura?: CoberturaCobros[] }
export type EstadoCobros = { historial: EjecucionCobros[]; cobertura: CoberturaCobros[]; carga_prueba_id?: number | null; websocket_key?: string | null; sugerencia?: { desde: string; hasta: string; desde_30: string; hasta_maximo: string; dias_reconsulta: number } }

export const cobrosEnCurso = (e: EjecucionCobros) => e.estado === 'en_cola' || e.estado === 'en_curso'
export const periodoIncorporado = (t: TareaCobros) => (t.estado === 'ok' || t.estado === 'con_incidencias') && t.resumen?.rechazadas === 0 && t.provisional === false

export type FragmentoCobros = { ejecucion: EjecucionCobros; fragmento: number; fragmentos: number }
export function ensambladorCobros() {
  const pendientes = new Map<number, { version: number; partes: Map<number, EjecucionCobros>; total: number }>()
  return ({ ejecucion, fragmento, fragmentos }: FragmentoCobros): EjecucionCobros | undefined => {
    if (fragmentos === 1) return ejecucion
    let entrada = pendientes.get(ejecucion.id)
    if (entrada && entrada.version > ejecucion.version) return
    if (!entrada || entrada.version < ejecucion.version) {
      entrada = { version: ejecucion.version, partes: new Map(), total: fragmentos }
      pendientes.set(ejecucion.id, entrada)
      if (pendientes.size > 20) pendientes.delete(pendientes.keys().next().value!)
    }
    entrada.partes.set(fragmento, ejecucion)
    if (entrada.partes.size !== entrada.total) return
    const tareas = [...entrada.partes.entries()].sort(([a], [b]) => a - b).flatMap(([, e]) => e.tareas)
    pendientes.delete(ejecucion.id)
    return { ...ejecucion, tareas }
  }
}

/** Evita que una recuperación HTTP tardía retroceda el progreso o la cobertura. */
export function combinarCobros(previo: EstadoCobros, nuevo: Partial<EstadoCobros> & { historial: EjecucionCobros[] }): EstadoCobros {
  const filas = new Map(previo.historial.map(e => [e.id, e]))
  let obsoleto = false
  for (const e of nuevo.historial) {
    const anterior = filas.get(e.id)
    if (anterior && anterior.version > e.version) obsoleto = true
    if (!anterior || e.version >= anterior.version) filas.set(e.id, { ...anterior, ...e })
  }
  const maxNuevo = Math.max(0, ...nuevo.historial.map(e => e.id))
  if (previo.historial.some(e => e.id > maxNuevo)) obsoleto = true
  return { ...previo, ...nuevo, cobertura: obsoleto ? previo.cobertura : nuevo.cobertura ?? previo.cobertura,
    historial: [...filas.values()].sort((a, b) => b.id - a.id).slice(0, 20) }
}

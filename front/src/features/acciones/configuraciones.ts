import type { CanalResumen, ConfiguracionSegmento, Segmento, TipoAccion } from './types/tipoAccion.ts'

/** Reemplaza solo la celda editada y conserva todos los pares de las demás. */
export function cambiarConfiguracion(tipo: TipoAccion, segmentos: Segmento[], canales: CanalResumen[], rangoId: number, valor: string): ConfiguracionSegmento[] {
  const otras = tipo.segmentos.filter(s => s.rango_mora_id !== rangoId
    && segmentos.some(r => r.id === s.rango_mora_id)
    && (s.canal === null || canales.some(c => c.id === s.canal?.id)))
    .map(s => ({ rango_mora_id: s.rango_mora_id, canal_id: s.canal?.id ?? null }))
  return valor === 'no-aplica' ? otras : [...otras, { rango_mora_id: rangoId, canal_id: valor === 'sin-canal' ? null : Number(valor) }]
}

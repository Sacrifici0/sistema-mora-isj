import { useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { etiquetaOperacionAuditoria } from '@/shared/lib/etiquetas'
import { BarraFiltros, CajaResultados, CampoBusqueda, EstadoResultados, FiltroSelect } from '@/shared/ui/BarraFiltros'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { escribirEstadoUrl } from '@/shared/lib/estadoUrl'
import { Paginacion } from '@/shared/ui/Paginacion'
import { useAuditoria, useOpcionesAuditoria } from './api/useAuditoria'
import { TablaAuditoria } from './components/TablaAuditoria'
import { DetalleAuditoriaPanel } from './components/DetalleAuditoriaPanel'
import { FiltrosAuditoriaMenu } from './components/FiltrosAuditoria'
import type { FiltrosAuditoria } from './types/auditoria'

const DEFECTOS: FiltrosAuditoria = { q: '', desde: '', hasta: '', user_id: '', entidad: '', tipo_operacion: '', resultado: '', page: 1 }

export function AuditoriaPage() {
  const [filtros, actualizarUrl] = useEstadoUrl(DEFECTOS)
  const [busqueda, setBusqueda] = useState(filtros.q)
  const [qPrevia, setQPrevia] = useState(filtros.q)
  const { filas, meta, cargando, error } = useAuditoria(filtros)
  const opciones = useOpcionesAuditoria()
  const navegar = useNavigate()
  const { search } = useLocation()
  const id = Number(useParams().id)
  const registroId = Number.isInteger(id) && id > 0 ? id : null

  // Atrás o un enlace cambian `q` en la URL: el input la sigue.
  if (qPrevia !== filtros.q) {
    setQPrevia(filtros.q)
    setBusqueda(filtros.q)
  }

  /** Con el detalle abierto, filtrar o paginar lo cierra y vuelve a /auditoria con la nueva query. */
  const aplicar = (cambios: Partial<FiltrosAuditoria>) => {
    if (registroId === null) return actualizarUrl(cambios)
    const reinicio = 'page' in cambios ? {} : { page: DEFECTOS.page }
    const query = escribirEstadoUrl(new URLSearchParams(search), { ...filtros, ...reinicio, ...cambios }, DEFECTOS).toString()
    void navegar(`/auditoria${query ? `?${query}` : ''}`)
  }

  const masFiltros = [filtros.desde, filtros.hasta, filtros.entidad].filter(Boolean).length
  const usuario = opciones?.usuarios.find(u => String(u.id) === filtros.user_id)?.nombre
  const aplicados = [
    filtros.q && `«${filtros.q}»`,
    usuario && `usuario ${usuario}`,
    filtros.tipo_operacion && etiquetaOperacionAuditoria(filtros.tipo_operacion).toLowerCase(),
    filtros.resultado && (filtros.resultado === 'EXITOSA' ? 'resultado exitoso' : 'resultado fallido'),
    masFiltros > 0 && (masFiltros === 1 ? '1 filtro más' : `${masFiltros} filtros más`),
  ].filter(Boolean) as string[]
  const limpiar = () => {
    setBusqueda('')
    aplicar({ q: '', desde: '', hasta: '', user_id: '', entidad: '', tipo_operacion: '', resultado: '' })
  }

  return (
    <div className="space-y-4">
      <BarraFiltros>
        <CampoBusqueda consultaAplicada={filtros.q} valor={busqueda} onCambiar={setBusqueda} onBuscar={q => aplicar({ q })} ayuda="Acción, usuario o registro" maxLength={100} />
        <FiltroSelect etiqueta="Usuario" valor={filtros.user_id} opciones={opciones?.usuarios.map(u => ({ valor: String(u.id), texto: u.nombre })) ?? []} onCambiar={v => aplicar({ user_id: v })} />
        <FiltroSelect etiqueta="Operación" valor={filtros.tipo_operacion} opciones={(opciones?.tipos_operacion ?? []).map(t => ({ valor: t, texto: etiquetaOperacionAuditoria(t) }))} onCambiar={v => aplicar({ tipo_operacion: v })} />
        <FiltroSelect etiqueta="Resultado" valor={filtros.resultado} opciones={[{ valor: 'EXITOSA', texto: 'Exitosa' }, { valor: 'FALLIDA', texto: 'Fallida' }]} onCambiar={v => aplicar({ resultado: v })} />
        <FiltrosAuditoriaMenu filtros={filtros} activos={masFiltros} opciones={opciones} onAplicar={aplicar} />
      </BarraFiltros>
      {error && (
        <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">
          {error}
        </p>
      )}
      <CajaResultados
        etiqueta="Operaciones"
        estado={<EstadoResultados cargando={cargando} total={meta?.total} singular="operación" plural="operaciones" aplicados={aplicados} onLimpiar={limpiar} />}
      >
        <TablaAuditoria filas={filas} cargando={cargando} onVerDetalle={idFila => navegar(`/auditoria/${idFila}${search}`)} />
      </CajaResultados>
      {meta && meta.total > 0 && (
        <Paginacion meta={meta} sustantivo="operaciones" cargando={cargando} onCambiar={page => aplicar({ page })} />
      )}
      <DetalleAuditoriaPanel registroId={registroId} onCerrar={() => navegar(`/auditoria${search}`)} />
    </div>
  )
}

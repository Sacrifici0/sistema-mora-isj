import { useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { useEstadoUrl } from '@/shared/lib/useEstadoUrl'
import { etiquetaEstado } from '@/shared/lib/etiquetas'
import { Paginacion } from '@/shared/ui/Paginacion'
import { BarraFiltros, CajaResultados, CampoBusqueda, EstadoResultados, FiltroSelect } from '@/shared/ui/BarraFiltros'
import { useGestiones, useOpcionesFiltros } from './api/useGestiones'
import { TablaGestiones } from './components/TablaGestiones'
import { DetalleGestionPanel } from './components/DetalleGestionPanel'
import { FiltrosGestionesMenu } from './components/FiltrosGestiones'
import type { FiltrosGestiones } from './types/gestiones'

const DEFECTOS: FiltrosGestiones = { q: '', desde: '', hasta: '', user_id: '', tipo_accion_id: '', canal_id: '', estado: '', page: 1 }
const SIN_FILTROS: Partial<FiltrosGestiones> = { q: '', desde: '', hasta: '', user_id: '', tipo_accion_id: '', canal_id: '', estado: '' }

export function HistorialGestionesPage() {
  const [filtros, actualizar] = useEstadoUrl(DEFECTOS)
  const [busqueda, setBusqueda] = useState(filtros.q)
  const [qPrevia, setQPrevia] = useState(filtros.q)
  const { id } = useParams()
  const { search } = useLocation()
  const navigate = useNavigate()
  const { filas, meta, cargando, error, recargar } = useGestiones(filtros)
  const opciones = useOpcionesFiltros()

  // Atrás o un enlace cambian `q` en la URL: el campo la sigue.
  if (qPrevia !== filtros.q) {
    setQPrevia(filtros.q)
    setBusqueda(filtros.q)
  }

  const nombre = (lista: { id: number; nombre: string }[] | undefined, valor: string) => lista?.find(o => String(o.id) === valor)?.nombre
  const masFiltros = [filtros.desde, filtros.hasta, filtros.canal_id].filter(Boolean).length
  const aplicados = [
    filtros.q && `«${filtros.q}»`,
    filtros.user_id && nombre(opciones?.usuarios, filtros.user_id) && `responsable ${nombre(opciones?.usuarios, filtros.user_id)}`,
    filtros.tipo_accion_id && nombre(opciones?.tipos_accion, filtros.tipo_accion_id)?.toLowerCase(),
    filtros.estado && `estado ${etiquetaEstado(filtros.estado).toLowerCase()}`,
    masFiltros > 0 && (masFiltros === 1 ? '1 filtro más' : `${masFiltros} filtros más`),
  ].filter(Boolean) as string[]

  return (
    <div className="space-y-4">
      <BarraFiltros>
        <CampoBusqueda consultaAplicada={filtros.q} valor={busqueda} onCambiar={setBusqueda} onBuscar={q => actualizar({ q })} ayuda="Contribuyente, documento o padrón" />
        <FiltroSelect etiqueta="Responsable" valor={filtros.user_id} opciones={(opciones?.usuarios ?? []).map(u => ({ valor: String(u.id), texto: u.nombre }))} onCambiar={v => actualizar({ user_id: v })} />
        <FiltroSelect etiqueta="Acción" valor={filtros.tipo_accion_id} opciones={(opciones?.tipos_accion ?? []).map(t => ({ valor: String(t.id), texto: t.nombre }))} onCambiar={v => actualizar({ tipo_accion_id: v })} />
        <FiltroSelect etiqueta="Estado" valor={filtros.estado} opciones={(opciones?.estados ?? []).map(e => ({ valor: e, texto: etiquetaEstado(e) }))} onCambiar={v => actualizar({ estado: v })} />
        <FiltrosGestionesMenu filtros={filtros} activos={masFiltros} opciones={opciones} onAplicar={actualizar} />
      </BarraFiltros>
      {error && <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error}</p>}
      <CajaResultados
        etiqueta="Gestiones"
        estado={<EstadoResultados cargando={cargando} total={meta?.total} singular="gestión" plural="gestiones" aplicados={aplicados} onLimpiar={() => { setBusqueda(''); actualizar(SIN_FILTROS) }} />}
      >
        <TablaGestiones filas={filas} cargando={cargando} onVerDetalle={gestion => navigate(`/gestiones/${gestion}${search}`)} />
      </CajaResultados>
      {meta && meta.total > 0 && (
        <Paginacion meta={meta} sustantivo="gestiones" cargando={cargando} onCambiar={page => actualizar({ page })} />
      )}
      <DetalleGestionPanel gestionId={id ? Number(id) : null} onCerrar={() => navigate(`/gestiones${search}`)} onActualizada={recargar} />
    </div>
  )
}

import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link, useParams } from 'react-router'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero, formatearFecha } from '@/shared/lib/formato'
import { cambiarEstadoMuestra, cambiarPeriodicidad, generarCorte, listarCortes, obtenerMuestra } from './api/seguimiento'
import { ComparacionPanel } from './components/ComparacionPanel'
import { SelectorPeriodicidad } from './components/CrearMuestraPanel'
import { cortesAnteriores, cortesDeVista, parPorDefecto, type VistaCortes } from './cortes'
import type { Corte, Muestra } from './types/seguimiento'

const mensajeDeError = (e: unknown) => e instanceof Error ? e.message : 'No se pudo completar la operación.'

const etiquetaCorte = (corte: Corte) => `${formatearFecha(corte.fecha_corte)} · ${corte.tipo === 'automatico' ? 'Automático' : 'Manual'} · #${corte.id}`

export function MuestraPage() {
  const id = Number(useParams().id)
  const { puede } = useAuth()
  const puedeGestionar = puede('gestionar_seguimiento')
  const [muestra, setMuestra] = useState<Muestra | null>(null)
  const [cortes, setCortes] = useState<Corte[]>([])
  const [error, setError] = useState<string>()
  const [cargando, setCargando] = useState(true)
  const [ocupado, setOcupado] = useState(false)
  const [vista, setVista] = useState<VistaCortes>('mensual')
  const [par, setPar] = useState<{ desde?: number; hasta?: number }>({})

  const visibles = useMemo(() => cortesDeVista(cortes, vista), [cortes, vista])
  const anteriores = par.hasta === undefined ? [] : cortesAnteriores(visibles, par.hasta)

  const cargar = useCallback(async () => {
    const [datosMuestra, datosCortes] = await Promise.all([obtenerMuestra(id), listarCortes(id)])
    setMuestra(datosMuestra)
    setCortes(datosCortes)
  }, [id])

  useEffect(() => {
    setCargando(true)
    cargar().catch((e: unknown) => setError(mensajeDeError(e))).finally(() => setCargando(false))
  }, [cargar])

  useEffect(() => {
    setPar(parPorDefecto(visibles))
  }, [visibles])

  const cambiarHasta = (valor: string) => {
    const hasta = Number(valor)
    const opciones = cortesAnteriores(visibles, hasta)
    setPar(previo => ({ hasta, desde: opciones.some(c => c.id === previo.desde) ? previo.desde : opciones[0]?.id }))
  }

  const ejecutar = async (accion: () => Promise<unknown>, exito: string) => {
    setOcupado(true)
    try {
      await accion()
      await cargar()
      toast.success(exito)
    } catch (e) {
      toast.error(mensajeDeError(e))
    } finally {
      setOcupado(false)
    }
  }

  if (cargando) return <div role="status" aria-label="Cargando muestra" className="space-y-3"><Skeleton className="h-5 w-64" /><Skeleton className="h-40 w-full" /></div>
  if (error || !muestra) return <p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error ?? 'No se encontró la muestra.'}</p>

  const activa = muestra.estado === 'activa'

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link to="/seguimiento" className="text-xs text-muted-foreground underline-offset-2 hover:underline">Volver a las muestras</Link>
          <h2 className="mt-1 flex items-center gap-2 text-lg font-semibold">
            {muestra.nombre}
            {!activa && <Badge variant="outline" className="rounded-sm">Archivada</Badge>}
          </h2>
          {muestra.descripcion && <p className="text-sm text-muted-foreground">{muestra.descripcion}</p>}
          <p className="text-xs text-muted-foreground">
            {formatearEntero(muestra.padrones_count)} padrones · {muestra.criterio.tipo === 'rango'
              ? `Inicio de la mora entre ${formatearFecha(muestra.criterio.desde)} y ${formatearFecha(muestra.criterio.hasta)}`
              : 'Selección individual'}
            {' · '}{muestra.periodicidad_meses === 4 ? 'Corte automático cada 4 meses' : 'Corte automático mensual'}
          </p>
        </div>
        {puedeGestionar && (
          <div className="flex flex-wrap items-center gap-2">
            <div className="w-72">
              <Label htmlFor="periodicidad-muestra" className="sr-only">Corte automático</Label>
              <SelectorPeriodicidad
                id="periodicidad-muestra"
                valor={muestra.periodicidad_meses}
                deshabilitado={ocupado}
                onCambiar={valor => ejecutar(() => cambiarPeriodicidad(id, valor), 'Periodicidad actualizada.')}
              />
            </div>
            <Button variant="ghost" disabled={ocupado} onClick={() => ejecutar(() => cambiarEstadoMuestra(id, activa ? 'archivada' : 'activa'), activa ? 'Muestra archivada.' : 'Muestra reactivada.')}>
              {activa ? 'Archivar' : 'Reactivar'}
            </Button>
            {activa && <Button disabled={ocupado} onClick={() => ejecutar(() => generarCorte(id), 'Corte generado.')}>{ocupado ? 'Procesando…' : 'Generar corte'}</Button>}
          </div>
        )}
      </div>

      <section className="space-y-4">
        <h2 className="text-sm font-semibold">Comparar cortes</h2>
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="space-y-1.5">
            <Label htmlFor="vista-cortes">Períodos</Label>
            <Select value={vista} onValueChange={valor => setVista(valor as VistaCortes)}>
              <SelectTrigger id="vista-cortes" className="w-full"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="mensual">Todos los cortes</SelectItem>
                <SelectItem value="cuatrimestral">Cierres de cuatrimestre</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="corte-desde">Corte inicial</Label>
            <Select value={par.desde === undefined ? '' : String(par.desde)} onValueChange={valor => setPar(previo => ({ ...previo, desde: Number(valor) }))} disabled={anteriores.length === 0}>
              <SelectTrigger id="corte-desde" className="w-full"><SelectValue placeholder="Sin cortes anteriores" /></SelectTrigger>
              <SelectContent>{anteriores.map(c => <SelectItem key={c.id} value={String(c.id)}>{etiquetaCorte(c)}</SelectItem>)}</SelectContent>
            </Select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="corte-hasta">Corte final</Label>
            <Select value={par.hasta === undefined ? '' : String(par.hasta)} onValueChange={cambiarHasta} disabled={visibles.length < 2}>
              <SelectTrigger id="corte-hasta" className="w-full"><SelectValue placeholder="Sin cortes" /></SelectTrigger>
              <SelectContent>{visibles.slice(0, -1).map(c => <SelectItem key={c.id} value={String(c.id)}>{etiquetaCorte(c)}</SelectItem>)}</SelectContent>
            </Select>
          </div>
        </div>
        {par.desde !== undefined && par.hasta !== undefined
          ? <ComparacionPanel key={`${par.desde}-${par.hasta}`} muestra={id} desde={par.desde} hasta={par.hasta} />
          : <p className="text-sm text-muted-foreground">
              {vista === 'cuatrimestral'
                ? 'Todavía no hay dos cierres de cuatrimestre para comparar.'
                : 'Se necesitan al menos dos cortes para comparar.'}
            </p>}
      </section>
    </div>
  )
}

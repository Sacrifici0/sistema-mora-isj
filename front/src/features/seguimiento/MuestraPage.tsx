import { useCallback, useEffect, useState } from 'react'
import { useParams } from 'react-router'
import { useVolver } from '@/shared/lib/useVolver'
import { toast } from 'sonner'
import { Archive, ArrowCounterClockwise, ArrowLeft, Camera, CircleNotch } from '@phosphor-icons/react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearEntero, formatearFecha } from '@/shared/lib/formato'
import { cambiarEstadoMuestra, cambiarPeriodicidad, generarCorte, listarCortes, obtenerMuestra } from './api/seguimiento'
import { SelectorPeriodicidad } from './components/CrearMuestraPanel'
import { TableroMuestra } from './components/TableroMuestra'
import type { Corte, Muestra } from './types/seguimiento'

const mensajeDeError = (e: unknown) => e instanceof Error ? e.message : 'No se pudo completar la operación.'

export function MuestraPage() {
  const regresar = useVolver('/seguimiento')
  const id = Number(useParams().id)
  const { puede } = useAuth()
  const puedeGestionar = puede('gestionar_seguimiento')
  const [muestra, setMuestra] = useState<Muestra | null>(null)
  const [cortes, setCortes] = useState<Corte[]>([])
  const [error, setError] = useState<string>()
  const [cargando, setCargando] = useState(true)
  const [ocupado, setOcupado] = useState(false)

  const cargar = useCallback(async () => {
    const [datosMuestra, datosCortes] = await Promise.all([obtenerMuestra(id), listarCortes(id)])
    setMuestra(datosMuestra)
    setCortes(datosCortes)
  }, [id])

  useEffect(() => {
    setCargando(true)
    cargar().catch((e: unknown) => setError(mensajeDeError(e))).finally(() => setCargando(false))
  }, [cargar])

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

  const volver = <Button onClick={regresar} className="font-semibold"><ArrowLeft aria-hidden />Volver</Button>

  if (cargando) return <div role="status" aria-label="Cargando muestra" className="space-y-3">{volver}<Skeleton className="h-5 w-64" /><Skeleton className="h-40 w-full" /></div>
  if (error || !muestra) return <div className="space-y-4">{volver}<p role="alert" className="border-l-2 border-destructive bg-destructive/10 px-3 py-2 text-sm">{error ?? 'No se encontró la muestra.'}</p></div>

  const activa = muestra.estado === 'activa'

  return (
    <article className="w-full max-w-7xl space-y-6">
      {volver}
      <header className="flex flex-wrap items-end justify-between gap-4">
        <div className="space-y-1">
          <h2 className="flex items-center gap-2 font-heading text-2xl font-semibold">
            {muestra.nombre}
            <Badge variant={activa ? 'exito' : 'secondary'}>{activa ? 'Activa' : 'Archivada'}</Badge>
          </h2>
          {muestra.descripcion && <p className="text-sm text-muted-foreground">{muestra.descripcion}</p>}
          <p className="text-sm text-muted-foreground">
            {formatearEntero(muestra.padrones_count)} padrones · {muestra.criterio.tipo === 'rango'
              ? `Inicio de la mora entre ${formatearFecha(muestra.criterio.desde)} y ${formatearFecha(muestra.criterio.hasta)}`
              : 'Selección individual'}
            {' · '}{formatearEntero(muestra.cortes_count)} {muestra.cortes_count === 1 ? 'corte' : 'cortes'}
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
            <Button variant="outline" disabled={ocupado} onClick={() => ejecutar(() => cambiarEstadoMuestra(id, activa ? 'archivada' : 'activa'), activa ? 'Muestra archivada.' : 'Muestra reactivada.')}>
              {activa ? <Archive aria-hidden /> : <ArrowCounterClockwise aria-hidden />}
              {activa ? 'Archivar' : 'Reactivar'}
            </Button>
            {activa && <Button disabled={ocupado} onClick={() => ejecutar(() => generarCorte(id), 'Corte generado.')}>
              {ocupado ? <CircleNotch className="animate-spin motion-reduce:animate-none" aria-hidden /> : <Camera aria-hidden />}
              {ocupado ? 'Procesando…' : 'Generar corte'}
            </Button>}
          </div>
        )}
      </header>

      <TableroMuestra muestra={id} cortes={cortes} />
    </article>
  )
}

import { useState, type ComponentType, type ReactNode } from 'react'
import {
  ArrowCounterClockwise, At, Broadcast, ChatText, CircleNotch, Envelope, Minus,
  PencilSimple, Phone, TrashSimple, WhatsappLogo, type IconProps,
} from '@phosphor-icons/react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'
import { formatearEntero } from '@/shared/lib/formato'
import { actualizarTipoAccion, darDeBajaTipoAccion, guardarSegmentos } from '../api/tiposAccion'
import type { CanalResumen, Segmento, TipoAccion } from '../types/tipoAccion'
import { cambiarConfiguracion } from '../configuraciones'

const NO_APLICA = 'no-aplica'
const SIN_CANAL = 'sin-canal'

const ICONOS_CANAL: Record<string, ComponentType<IconProps>> = {
  WhatsApp: WhatsappLogo, Carta: Envelope, Email: At, Llamada: Phone, SMS: ChatText,
}
const iconoDeCanal = (nombre: string) => ICONOS_CANAL[nombre] ?? Broadcast

const mensajeDeError = (e: unknown) =>
  e instanceof Error ? e.message : 'No se pudo completar la operación.'

/** Valor del selector de una celda: no aplica, cualquier canal o el id del canal. */
const valorDeCelda = (tipo: TipoAccion, rangoMoraId: number): string => {
  if (tipo.segmentos.filter(s => s.rango_mora_id === rangoMoraId).length > 1) return 'multiples'
  const config = tipo.segmentos.find((s) => s.rango_mora_id === rangoMoraId)
  if (!config) return NO_APLICA
  return config.canal ? String(config.canal.id) : SIN_CANAL
}

type OpcionCanalProps = {
  icono: ComponentType<IconProps>
  etiqueta: string
}
function OpcionCanal({ icono: Icono, etiqueta }: OpcionCanalProps) {
  return (
    <span className="flex items-center gap-1.5">
      <Icono className="size-3.5 shrink-0" aria-hidden />
      {etiqueta}
    </span>
  )
}

/** Botones de texto: azul institucional para editar, negro para restaurar, rojo de peligro para eliminar. */
const TONOS = {
  neutro: 'text-foreground hover:bg-foreground/10',
  marca: 'text-marca-texto hover:bg-marca-texto/10',
  peligro: 'text-peligro hover:bg-peligro/10',
} as const

type BotonAccionProps = {
  etiqueta: string
  tono: keyof typeof TONOS
  onClick: () => void
  disabled?: boolean
  children: ReactNode
}
function BotonAccion({ etiqueta, tono, onClick, disabled, children }: BotonAccionProps) {
  return (
    <Button type="button" size="sm" className={cn('h-8 gap-1.5 rounded-sm border-transparent bg-transparent px-2 text-sm leading-none font-normal', TONOS[tono])} aria-label={etiqueta} onClick={onClick} disabled={disabled}>
      {children}
    </Button>
  )
}

type FilaTipoAccionProps = {
  tipo: TipoAccion
  segmentos: Segmento[]
  canales: CanalResumen[]
  onEditar: () => void
  onActualizado: (t: TipoAccion) => void
}
export function FilaTipoAccion({ tipo, segmentos, canales, onEditar, onActualizado }: FilaTipoAccionProps) {
  const [ocupado, setOcupado] = useState(false)
  const inactivo = tipo.estado === 'inactivo'

  async function cambiarCelda(rangoMoraId: number, valor: string) {
    if (ocupado || inactivo) return

    const configuraciones = cambiarConfiguracion(tipo, segmentos, canales, rangoMoraId, valor)

    setOcupado(true)
    try {
      const r = await guardarSegmentos(tipo.id, configuraciones)
      onActualizado(r)
      toast.success('Cambios guardados.')
    } catch (e) {
      toast.error(mensajeDeError(e))
    } finally {
      setOcupado(false)
    }
  }

  async function darDeBaja() {
    setOcupado(true)
    try {
      await darDeBajaTipoAccion(tipo.id)
      onActualizado({ ...tipo, estado: 'inactivo' })
      toast.success('Tipo de acción eliminado.')
    } catch (e) {
      toast.error(mensajeDeError(e))
    } finally {
      setOcupado(false)
    }
  }

  async function reactivar() {
    setOcupado(true)
    try {
      const resultado = await actualizarTipoAccion(tipo.id, {
        nombre: tipo.nombre,
        descripcion: tipo.descripcion,
        estado: 'activo',
      })
      onActualizado(resultado)
      toast.success('Tipo de acción restaurado.')
    } catch (e) {
      toast.error(mensajeDeError(e))
    } finally {
      setOcupado(false)
    }
  }

  return (
    <tr className={cn('border-b border-border last:border-b-0', inactivo && 'text-muted-foreground')}>
      <td className="px-3 py-2.5">
        <div className="font-medium">{tipo.nombre}</div>
        {tipo.descripcion && <div className="text-xs text-muted-foreground">{tipo.descripcion}</div>}
      </td>
      {segmentos.map((segmento) => {
        const valor = valorDeCelda(tipo, segmento.id)
        return (
          <td key={segmento.id} className="px-3 py-2.5">
            <Select value={valor} onValueChange={(v) => void cambiarCelda(segmento.id, v)} disabled={inactivo || ocupado}>
              <SelectTrigger
                aria-label={`${tipo.nombre} en el segmento ${segmento.nombre}`}
                className={cn('mx-auto h-8 w-40 text-xs', valor === NO_APLICA && 'border-transparent bg-transparent text-muted-foreground hover:border-border focus-visible:border-border')}
              >
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {valor === 'multiples' && <SelectItem value="multiples" disabled>Varios canales</SelectItem>}
                <SelectItem value={NO_APLICA}><OpcionCanal icono={Minus} etiqueta="No aplica" /></SelectItem>
                <SelectItem value={SIN_CANAL}><OpcionCanal icono={Broadcast} etiqueta="Cualquier canal" /></SelectItem>
                {canales.map((canal) => (
                  <SelectItem key={canal.id} value={String(canal.id)}>
                    <OpcionCanal icono={iconoDeCanal(canal.nombre)} etiqueta={canal.nombre} />
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
            {valor === 'multiples' && <p className="mt-1 text-xs text-muted-foreground">{tipo.segmentos.filter(s => s.rango_mora_id === segmento.id).map(s => s.canal?.nombre ?? 'Cualquier canal').join(' · ')}. Elegir una opción reemplaza estos canales.</p>}
          </td>
        )
      })}
      <td className="px-3 py-2.5">
        <span className={cn('inline-block whitespace-nowrap rounded-sm border px-1.5 text-xs leading-5', inactivo ? 'border-border text-muted-foreground' : 'border-border-strong text-foreground')}>
          {inactivo ? 'Eliminado' : 'Activo'}
        </span>
        {tipo.cantidad_acciones > 0 && (
          <div className="mt-0.5 text-xs text-muted-foreground">
            {tipo.cantidad_acciones === 1 ? '1 acción registrada' : `${formatearEntero(tipo.cantidad_acciones)} acciones registradas`}
          </div>
        )}
      </td>
      <td className="px-3 py-2.5">
        <div className="flex items-center justify-end gap-1 whitespace-nowrap">
          {ocupado && <CircleNotch className="mr-1 size-4 animate-spin text-muted-foreground motion-reduce:animate-none" aria-label="Guardando" />}
          {/* Un tipo eliminado solo se puede restaurar; se edita una vez restaurado. */}
          {inactivo ? (
            <BotonAccion etiqueta={`Restaurar ${tipo.nombre}`} tono="neutro" onClick={() => void reactivar()} disabled={ocupado}><ArrowCounterClockwise className="size-3.5" aria-hidden />Restaurar</BotonAccion>
          ) : (
            <>
              <BotonAccion etiqueta={`Editar ${tipo.nombre}`} tono="marca" onClick={onEditar} disabled={ocupado}><PencilSimple className="size-3.5" aria-hidden />Editar</BotonAccion>
              <BotonAccion etiqueta={`Eliminar ${tipo.nombre}`} tono="peligro" onClick={() => void darDeBaja()} disabled={ocupado}><TrashSimple className="size-3.5" aria-hidden />Eliminar</BotonAccion>
            </>
          )}
        </div>
      </td>
    </tr>
  )
}

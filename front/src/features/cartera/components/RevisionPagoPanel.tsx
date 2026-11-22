import { useState, type FormEvent } from 'react'
import { ArrowCounterClockwise, ArrowsClockwise, Check, CircleNotch, ListChecks } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Checkbox } from '@/components/ui/checkbox'
import { api } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'
import { formatearFechaHora } from '@/shared/lib/formato'
import { fechaVisible } from '@/shared/lib/fecha'
import { formatearSinMoneda } from '@/shared/lib/decimal'
import type { DetalleDeuda } from '../types/cartera'

const estados: Record<string, string> = {
  en_cola: 'En cola', en_curso: 'Consultando', pago_informado: 'Pago informado',
  sin_coincidencias: 'Sin coincidencias', requiere_interpretacion: 'Requiere interpretación',
  fallida: 'Consulta fallida', cancelada: 'Consulta cancelada',
}

export function RevisionPagoPanel({ detalle, onActualizar }: { detalle: DetalleDeuda; onActualizar: () => void }) {
  const { puede } = useAuth()
  const [ocupado, setOcupado] = useState(false)
  const [error, setError] = useState('')
  const [observaciones, setObservaciones] = useState('')
  const [verificado, setVerificado] = useState(false)
  const [motivo, setMotivo] = useState('')
  const revision = detalle.revisiones_pendientes.find(r => r.estado === 'abierta') ?? detalle.revisiones_pendientes[0]
  const consulta = revision?.consultas_cobros[0]
  const enCurso = consulta && ['en_cola', 'en_curso'].includes(consulta.estado)
  const pago = consulta?.estado === 'pago_informado' ? consulta.intentos_detalle.flatMap(i => i.estado === 'pago_informado' ? i.evidencias : [])
    .find(e => e.datos.MOTIVO_ANULACION === 'PAGO' && ['creadas', 'actualizadas', 'sin_cambios'].includes(e.resultado)) : undefined
  const autorizada = puede('confirmar_pagos')
  const vigente = revision?.estado === 'abierta' && detalle.ausencia_detectada_en !== null && detalle.confirmacion_pago_id === null

  async function enviar(ruta: string, cuerpo: object = {}) {
    setOcupado(true); setError('')
    try { await api.post(ruta, cuerpo); onActualizar() }
    catch (e) { setError(e instanceof Error ? e.message : 'No se pudo completar la operación.') }
    finally { setOcupado(false) }
  }
  function confirmar(e: FormEvent) {
    e.preventDefault()
    if (!revision || !pago) return
    void enviar(`/revisiones-pendientes/${revision.id}/confirmar-pago`, { observacion_cobro_id: pago.id, verificado_en_origen: verificado, observaciones })
  }
  if (!revision && detalle.confirmaciones_pago.length === 0) return null

  return <section aria-label="Revisión de cobros y pago" className={`space-y-3 border-l-4 p-4 text-sm ${revision?.estado === 'abierta' ? 'border-amber-600 bg-amber-500/10' : 'border-primary bg-primary/5'}`}>
    <h3 className="flex items-center gap-2 font-heading text-lg font-semibold"><ListChecks className="size-4" aria-hidden />Revisión de cobros y pago</h3>
    <p className="text-xs text-muted-foreground">La ausencia y los cobros no confirman el pago automáticamente. Revisá el historial, las fechas y los importes antes de decidir. La confirmación es manual y conserva el usuario, la fecha y la evidencia utilizada.</p>
    {error && <p role="alert" className="text-destructive">{error}</p>}
    {revision && <>
      <p>{consulta ? estados[consulta.estado] ?? consulta.estado : 'Todavía no se consultaron cobros para este caso.'}</p>
      <div className="flex flex-wrap gap-2">
        <Button size="sm" variant="outline" disabled={ocupado} onClick={onActualizar}><ArrowsClockwise aria-hidden />Actualizar consulta</Button>
        {autorizada && vigente && <Button size="sm" variant="outline" disabled={ocupado || Boolean(enCurso)} onClick={() => void enviar(`/revisiones-pendientes/${revision.id}/consultar-cobros`)}>{ocupado ? <CircleNotch className="animate-spin" aria-hidden /> : <ArrowsClockwise aria-hidden />}Consultar cobros</Button>}
      </div>
      {revision.consultas_cobros.map(c => <details key={c.id} open={c.id === consulta?.id} className="border-l-2 border-border pl-3">
        <summary className="cursor-pointer text-xs">{formatearFechaHora(c.solicitada_en)} · {estados[c.estado] ?? c.estado} · {c.intentos} intentos</summary>
        {c.error && <p className="mt-2 text-xs">{c.error}</p>}
        {c.intentos_detalle.map(intento => <div key={intento.id} className="mt-3 space-y-2 text-xs">
          <p className="font-medium">Intento {intento.numero} · {estados[intento.estado] ?? intento.estado}</p>
          {intento.error && <p>{intento.error}</p>}
          {intento.evidencias.map(e => <div key={e.id} className="space-y-1 rounded-sm bg-muted p-3">
            <p>Cobro n.º {e.datos.NUMERO_COBRO ?? 'Sin número'} · {fechaVisible(e.datos.FECHA_COBRO ?? '') || 'Sin fecha válida'}</p>
            <p>Importe: {formatearSinMoneda(e.datos.IMPORTE_TOTAL ?? null)} · Motivo: {e.datos.MOTIVO_ANULACION ?? 'No informado'}</p>
            <p>CM {e.datos.CM ?? 'No informado'} · Padrón {e.datos.NUMERO_PADRON ?? 'No informado'}</p>
            {e.incidencias.map((incidencia, i) => <p key={i}>{incidencia}</p>)}
          </div>)}
        </div>)}
      </details>)}
      {autorizada && vigente && (pago ? <form onSubmit={confirmar} className="space-y-3 rounded-sm border border-border p-3">
        <Label htmlFor="observaciones-pago">Observaciones de la revisión</Label>
        <textarea id="observaciones-pago" className="min-h-20 w-full rounded-lg border-[1.5px] border-border-strong bg-background px-3 py-2 text-sm focus-visible:outline-ring" required maxLength={2000} value={observaciones} onChange={e => setObservaciones(e.target.value)} />
        <div className="flex items-start gap-2"><Checkbox id="pago-verificado" checked={verificado} onCheckedChange={valor => setVerificado(valor === true)} required /><Label htmlFor="pago-verificado" className="text-xs">Revisé la ausencia en pendientes y los cobros asociados, y confirmo esta deuda como pagada.</Label></div>
        <Button type="submit" size="sm" disabled={ocupado || !verificado || !observaciones.trim()}>{ocupado ? <CircleNotch className="animate-spin" aria-hidden /> : <Check aria-hidden />}Confirmar como pagada</Button>
      </form> : <p className="text-xs text-muted-foreground">Se mantiene en revisión. Para confirmar el pago se requiere una consulta completa con un cobro coincidente de motivo PAGO.</p>)}
    </>}
    {detalle.confirmaciones_pago.map(c => <details key={c.id} open={c.id === detalle.confirmacion_pago_id} className="space-y-2">
      <summary className="cursor-pointer font-medium">Confirmación de pago n.º {c.id} · {formatearFechaHora(c.confirmada_en)}</summary>
      <p className="text-xs">Confirmada por {c.usuario_nombre}. {c.observaciones}</p>
      <p className="text-xs">Evidencia: observación de cobro n.º {c.observacion_cobro_id}.</p>
      {c.revertida_en && <p className="text-xs">Revertida por {c.reversion_usuario_nombre ?? 'Usuario no disponible'}: {formatearFechaHora(c.revertida_en)}. {c.motivo_reversion}</p>}
      <details><summary className="cursor-pointer text-xs underline underline-offset-2">Ver evidencia utilizada</summary><pre tabIndex={0} aria-label={`Evidencia de la confirmación ${c.id}`} className="mt-2 max-h-64 overflow-auto whitespace-pre-wrap break-all rounded-sm bg-muted p-3 text-xs">{c.evidencia_json}</pre></details>
      {c.reaparecida_en && <p className="text-xs">La deuda reapareció el {formatearFechaHora(c.reaparecida_en)} y volvió a Activas para revisión.</p>}
      {autorizada && c.id === detalle.confirmacion_pago_id && <form className="space-y-2" onSubmit={e => { e.preventDefault(); void enviar(`/confirmaciones-pago/${c.id}/revertir`, { motivo }) }}>
        <Label htmlFor="motivo-reversion">Motivo de la reversión</Label>
        <textarea id="motivo-reversion" className="min-h-20 w-full rounded-lg border-[1.5px] border-border-strong bg-background px-3 py-2 text-sm focus-visible:outline-ring" required maxLength={2000} value={motivo} onChange={e => setMotivo(e.target.value)} />
        <Button type="submit" variant="outline" size="sm" disabled={ocupado || !motivo.trim()}>{ocupado ? <CircleNotch className="animate-spin" aria-hidden /> : <ArrowCounterClockwise aria-hidden />}Revertir confirmación</Button>
      </form>}
    </details>)}
  </section>
}

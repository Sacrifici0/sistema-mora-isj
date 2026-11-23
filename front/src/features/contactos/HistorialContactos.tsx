import { useEffect, useState } from 'react'
import { Dialog } from 'radix-ui'
import { ArrowClockwise, ArrowCounterClockwise, CircleNotch, ClockCounterClockwise, X } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { api, ApiError } from '@/shared/api/http'
import { formatearFechaHora } from '@/shared/lib/formato'

type Registro = { id: number; valor: string; estado: string; creador: string; eventos: { id: number; fecha: string; responsable: string; accion: string; motivo: string | null }[] }

export function HistorialContactos({ ruta, editable }: { ruta: string; editable: boolean }) {
  const [abierto, abrir] = useState(false)
  const [datos, setDatos] = useState<Registro[]>()
  const [error, setError] = useState('')
  const [ocupado, setOcupado] = useState<number | null>(null)
  const [revision, actualizar] = useState(0)
  useEffect(() => {
    if (!abierto) return
    const abort = new AbortController()
    api.get<Registro[]>(`${ruta}/historial`, { signal: abort.signal }).then(r => { if (!abort.signal.aborted) setDatos(r) }, () => { if (!abort.signal.aborted) setError('No se pudo cargar el historial.') })
    return () => abort.abort()
  }, [abierto, ruta, revision])
  async function reactivar(id: number) {
    setOcupado(id); setError('')
    try {
      await api.post(`/contactos/${id}/reactivar`, {})
      window.dispatchEvent(new Event('contactos-actualizados'))
      setDatos(undefined); actualizar(n => n + 1)
    } catch (e) { setError(e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : 'No se pudo reactivar el contacto.') }
    finally { setOcupado(null) }
  }
  return <Dialog.Root open={abierto} onOpenChange={v => { if (ocupado !== null) return; if (v) { setDatos(undefined); setError('') }; abrir(v) }}>
    <Dialog.Trigger asChild><Button size="sm" variant="ghost"><ClockCounterClockwise aria-hidden />Historial</Button></Dialog.Trigger>
    <Dialog.Portal><Dialog.Overlay className="panel-fondo fixed inset-0 z-50 bg-black/50" />
      <Dialog.Content className="panel-superficie panel-centrado fixed left-1/2 top-1/2 z-50 max-h-[90dvh] w-[calc(100%-2rem)] max-w-2xl -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-lg border bg-card p-5 shadow-lg">
        <div className="flex items-center justify-between gap-2"><Dialog.Title className="font-heading text-lg font-semibold">Historial de contactos</Dialog.Title><Dialog.Close asChild><Button size="sm" variant="ghost" disabled={ocupado !== null}><X aria-hidden />Cerrar</Button></Dialog.Close></div>
        <Dialog.Description className="mb-4 text-sm text-muted-foreground">Altas y cambios registrados para este contribuyente.</Dialog.Description>
        {error && <p role="alert" className="text-sm text-destructive">{error} {!datos && <Button size="sm" variant="outline" onClick={() => { setError(''); actualizar(n => n + 1) }}><ArrowClockwise aria-hidden />Reintentar</Button>}</p>}
        {!datos && !error && <p role="status">Cargando historial…</p>}
        {datos?.length === 0 && <p>Sin contactos registrados.</p>}
        {datos?.map(c => <section key={c.id} className="space-y-2 border-t py-4 text-sm">
          <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="break-all font-semibold">{c.valor}</h3><span>{c.estado === 'activo' ? 'Activo' : 'Dado de baja'}</span></div>
          <p>Alta: {c.creador}</p>
          {!c.eventos.length && <p className="text-muted-foreground">Sin movimientos registrados.</p>}
          <ol className="space-y-2 border-l pl-3">{c.eventos.map(e => <li key={e.id}><strong>{e.accion}</strong> · {e.responsable} · {formatearFechaHora(e.fecha)}{e.motivo && <p>Motivo: {e.motivo}</p>}</li>)}</ol>
          {editable && c.estado === 'baja' && <Button size="sm" variant="outline" disabled={ocupado !== null} onClick={() => void reactivar(c.id)}>{ocupado === c.id ? <CircleNotch className="animate-spin" aria-hidden /> : <ArrowCounterClockwise aria-hidden />}Reactivar</Button>}
        </section>)}
      </Dialog.Content></Dialog.Portal>
  </Dialog.Root>
}

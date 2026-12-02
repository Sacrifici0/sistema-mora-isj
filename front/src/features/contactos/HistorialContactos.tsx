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
      <Dialog.Content className="panel-superficie panel-centrado fixed left-1/2 top-1/2 z-50 flex max-h-[90dvh] w-[calc(100%-2rem)] max-w-2xl -translate-x-1/2 -translate-y-1/2 flex-col overflow-hidden rounded-lg border bg-card shadow-lg">
        <header className="flex shrink-0 items-start justify-between gap-3 bg-marca px-5 py-5 text-white sm:px-6">
          <div><Dialog.Title className="font-heading text-xl font-semibold tracking-tight">Historial de contactos</Dialog.Title>
            <Dialog.Description className="mt-1 text-sm text-white/90">Contactos activos y dados de baja del contribuyente.</Dialog.Description></div>
          <Dialog.Close asChild><Button size="sm" variant="ghost" className="text-white hover:bg-white/15 hover:text-white focus-visible:outline-white" disabled={ocupado !== null}><X aria-hidden />Cerrar</Button></Dialog.Close>
        </header>
        <div className="min-h-0 overflow-y-auto px-5 py-1 sm:px-6 [&>p]:py-4">
        {error && <p role="alert" className="text-sm text-destructive">{error} {!datos && <Button size="sm" variant="outline" onClick={() => { setError(''); actualizar(n => n + 1) }}><ArrowClockwise aria-hidden />Reintentar</Button>}</p>}
        {!datos && !error && <p role="status">Cargando historial…</p>}
        {datos?.length === 0 && <p>Sin contactos registrados.</p>}
        {datos?.map(c => {
          const baja = c.estado === 'baja' ? c.eventos.filter(e => e.accion === 'Baja').pop() : undefined
          return <section key={c.id} className="space-y-4 border-b py-5 text-sm last:border-b-0">
          <div className="flex flex-wrap items-center justify-between gap-2"><h3 className="min-w-0 font-heading text-lg font-semibold leading-snug [overflow-wrap:anywhere]">{c.valor}</h3>
            <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${c.estado === 'activo' ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'}`}>{c.estado === 'activo' ? 'Activo' : 'Dado de baja'}</span></div>
          <dl className="grid gap-x-5 gap-y-3 sm:grid-cols-2"><div><dt className="text-xs text-muted-foreground">Origen del alta</dt><dd className="mt-1 font-medium">{c.creador}</dd></div>
            {baja && <div><dt className="text-xs text-muted-foreground">Última baja</dt><dd className="mt-1 font-medium tabular-nums">{formatearFechaHora(baja.fecha)}</dd></div>}
          </dl>
          {baja?.motivo && <div className="border-l-2 border-amber-500 bg-muted/60 px-3 py-2"><p className="text-xs text-muted-foreground">Motivo de la baja</p><p className="mt-1 [overflow-wrap:anywhere]">{baja.motivo}</p></div>}
          {editable && c.estado === 'baja' && <div className="flex justify-end"><Button size="sm" disabled={ocupado !== null} onClick={() => void reactivar(c.id)}>{ocupado === c.id ? <CircleNotch className="animate-spin" aria-hidden /> : <ArrowCounterClockwise aria-hidden />}Reactivar contacto</Button></div>}
        </section>})}
        </div>
      </Dialog.Content></Dialog.Portal>
  </Dialog.Root>
}

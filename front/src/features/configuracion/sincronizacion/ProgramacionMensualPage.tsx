import { useEffect, useRef, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Input } from '@/components/ui/input'
import { Switch } from '@/components/ui/switch'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api, ApiError } from '@/shared/api/http'
import { useAuth } from '@/shared/auth/useAuth'
import type { Ejecucion } from '@/features/sincronizacion/ejecuciones'
import { EstadoImportacion } from '@/features/sincronizacion/components/ResumenOrigen'

type Programacion = {
  activa: boolean; dia: number; hora: string; version: number; zona_horaria: string
  proxima_ejecucion: string | null; pendiente: boolean; otra_ejecucion_activa: boolean
  ultima_ejecucion: Ejecucion | null; actualizada_en: string | null; actualizada_por: string | null
}
const ruta = '/configuracion/sincronizacion'
const fechaUruguay = new Intl.DateTimeFormat('es-UY', { timeZone: 'America/Montevideo', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
const fecha = (valor: string) => fechaUruguay.format(new Date(valor))

export function ProgramacionMensualPage() {
  const [intento, setIntento] = useState(0)
  const [resultado, setResultado] = useState<{ intento: number; datos?: Programacion; error?: string }>()
  useEffect(() => {
    const controlador = new AbortController()
    api.get<{ data: Programacion }>(ruta, { signal: controlador.signal })
      .then(({ data }) => { if (!controlador.signal.aborted) setResultado({ intento, datos: data }) })
      .catch(e => { if (!controlador.signal.aborted) setResultado({ intento, error: e instanceof Error ? e.message : 'No se pudo cargar la programación.' }) })
    return () => controlador.abort()
  }, [intento])
  const vigente = resultado?.intento === intento
  return <section className="space-y-6" aria-labelledby="titulo-programacion">
    <header><h2 id="titulo-programacion" className="text-lg font-semibold">Sincronización mensual</h2>
      <p className="mt-1 max-w-2xl text-sm text-muted-foreground">Programá la carga completa de pendientes: primero Geo Tributo y después SUCIVE.</p></header>
    {!vigente ? <p role="status" className="text-sm">Cargando programación…</p> : resultado.error ? <div role="alert" className="space-y-3"><p className="text-sm text-destructive">{resultado.error}</p><Button variant="outline" onClick={() => setIntento(v => v + 1)}>Reintentar</Button></div>
      : resultado.datos && <EditorProgramacion key={intento} inicial={resultado.datos} onActualizar={() => setIntento(v => v + 1)} />}
  </section>
}

function EditorProgramacion({ inicial, onActualizar }: { inicial: Programacion; onActualizar: () => void }) {
  const { puede } = useAuth()
  const [guardada, setGuardada] = useState(inicial)
  const [activa, setActiva] = useState(inicial.activa)
  const [dia, setDia] = useState(String(inicial.dia))
  const [hora, setHora] = useState(inicial.hora)
  const [guardando, setGuardando] = useState(false)
  const [error, setError] = useState('')
  const [conflicto, setConflicto] = useState(false)
  const ocupado = useRef(false)
  const cambios = activa !== guardada.activa || Number(dia) !== guardada.dia || hora !== guardada.hora
  async function guardar(evento: FormEvent) {
    evento.preventDefault()
    if (ocupado.current || conflicto || !cambios) return
    ocupado.current = true
    setGuardando(true)
    setError('')
    try {
      const { data } = await api.put<{ data: Programacion }>(ruta, { activa, dia: Number(dia), hora, version: guardada.version })
      setGuardada(data)
      toast.success('Programación guardada.')
    } catch (e) {
      setError(e instanceof ApiError ? Object.values(e.errors).flat().join(' ') || e.message : 'No se pudo guardar la programación.')
      if (e instanceof ApiError && e.status === 409) setConflicto(true)
    } finally { ocupado.current = false; setGuardando(false) }
  }
  const ultima = guardada.ultima_ejecucion
  return <div className="grid gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
    <form onSubmit={guardar} className="space-y-6">
      <div className="flex items-start gap-3 rounded-sm border border-border p-4">
        <Switch id="programacion-activa" checked={activa} onCheckedChange={setActiva} disabled={guardando} />
        <div className="space-y-1"><Label htmlFor="programacion-activa">Sincronización automática activada</Label>
          <p className="text-xs text-muted-foreground">Al desactivarla, las ejecuciones ya encoladas o iniciadas continúan.</p></div>
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-2"><Label htmlFor="programacion-dia">Día del mes</Label>
          <Select value={dia} onValueChange={setDia} disabled={guardando}><SelectTrigger id="programacion-dia" className="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>{Array.from({ length: 31 }, (_, i) => <SelectItem key={i + 1} value={String(i + 1)}>{i + 1}</SelectItem>)}</SelectContent></Select>
        </div>
        <div className="space-y-2"><Label htmlFor="programacion-hora">Hora de Uruguay (HH:mm)</Label>
          <Input id="programacion-hora" value={hora} onChange={e => setHora(e.target.value)} disabled={guardando} required maxLength={5} pattern="([01][0-9]|2[0-3]):[0-5][0-9]" placeholder="02:00" aria-describedby="zona-programacion" />
        </div>
      </div>
      <p id="zona-programacion" className="text-xs text-muted-foreground">Zona horaria: America/Montevideo. Si el día elegido no existe en un mes, se utiliza su último día.</p>
      <div className="space-y-2 border-l-2 border-marca/40 pl-4 text-sm text-muted-foreground">
        <p>Los períodos ya registrados no se repiten al cambiar el horario.</p>
        <p>Si el horario del mes actual ya pasó y ese período está pendiente, se iniciará en la próxima comprobación. Si hay otra carga en curso, esperará a que termine.</p>
      </div>
      {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" disabled={guardando || conflicto || !cambios}>{guardando ? 'Guardando…' : 'Guardar programación'}</Button>
        <Button type="button" variant="outline" disabled={guardando} onClick={onActualizar}>{cambios ? 'Descartar y actualizar' : 'Actualizar estado'}</Button>
      </div>
    </form>
    <aside aria-label="Estado de la programación guardada" className="space-y-6 border-t border-border pt-6 lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
      <div className="space-y-2"><h3 className="font-semibold">Próxima ejecución</h3>
        {!guardada.activa ? <p className="text-sm text-muted-foreground">Programación desactivada.</p> : <>
          <p className="text-lg font-medium tabular-nums">{guardada.proxima_ejecucion && fecha(guardada.proxima_ejecucion)}</p>
          <p className="text-xs text-muted-foreground">Hora de Uruguay{guardada.pendiente ? guardada.otra_ejecucion_activa ? '. Pendiente: espera a que termine la carga en curso.' : '. Pendiente para la próxima comprobación.' : '.'}</p>
        </>}
        {cambios && <p className="text-xs text-muted-foreground">Este resumen corresponde a la configuración guardada.</p>}
      </div>
      <div className="space-y-2 border-t border-border pt-5"><h3 className="font-semibold">Última ejecución mensual</h3>
        {ultima ? <><p className="text-sm">Ejecución #{ultima.id} · Período {ultima.periodo}</p><EstadoImportacion estado={ultima.estado} /><p className="text-sm text-muted-foreground">{ultima.mensaje}</p><p className="text-xs text-muted-foreground">Registrada el {fecha(ultima.fecha_inicio)}{ultima.fecha_fin && `. Finalizada el ${fecha(ultima.fecha_fin)}`}</p></> : <p className="text-sm text-muted-foreground">Todavía no hay ejecuciones mensuales registradas.</p>}
        {puede('ver_sincronizacion') && <Link to="/sincronizacion" className="inline-block text-sm underline underline-offset-4 focus-visible:outline-ring">Ver sincronización e historial</Link>}
      </div>
      {guardada.actualizada_en && <p className="text-xs text-muted-foreground">Último cambio: {fecha(guardada.actualizada_en)} por {guardada.actualizada_por ?? 'Usuario no disponible'}.</p>}
    </aside>
  </div>
}

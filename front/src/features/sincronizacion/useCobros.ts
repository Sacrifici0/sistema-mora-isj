import { useCallback, useEffect, useRef, useState } from 'react'
import Pusher from 'pusher-js'
import { api, RAIZ } from '@/shared/api/http'
import { combinarCobros, ensambladorCobros, type FragmentoCobros, type EjecucionCobros, type EstadoCobros } from './cobros'

export function useCobros() {
  const [datos, setDatos] = useState<EstadoCobros>({ historial: [], cobertura: [] })
  const [conectado, setConectado] = useState(false)
  const [cargando, setCargando] = useState(true)
  const [error, setError] = useState<string>()
  const [intento, setIntento] = useState(0)
  const refrescar = useRef<() => void>(() => {})
  const recibir = useCallback((e: EjecucionCobros) => setDatos(previo => combinarCobros(previo, { historial: [e], ...(e.cobertura ? { cobertura: e.cobertura } : {}) })), [])
  useEffect(() => {
    const abort = new AbortController()
    const ensamblar = ensambladorCobros()
    let socket: Pusher | undefined
    const recuperar = async () => {
      try {
        const snapshot = await api.get<EstadoCobros>('/sincronizacion/cobros', { signal: abort.signal })
        if (abort.signal.aborted) return
        setDatos(previo => combinarCobros(previo, snapshot))
        setError(undefined)
        return snapshot
      } catch (e) {
        if (!abort.signal.aborted) setError(e instanceof Error ? e.message : 'No se pudo recuperar la importación de cobros.')
      } finally {
        if (!abort.signal.aborted) setCargando(false)
      }
    }
    refrescar.current = () => { void recuperar() }
    void recuperar().then(snapshot => {
      if (!snapshot || abort.signal.aborted) return
      if (!snapshot.websocket_key) { setError('No está configurada la conexión en tiempo real.'); return }
      socket = new Pusher(snapshot.websocket_key, {
        cluster: 'mt1', wsHost: window.location.hostname, wsPath: RAIZ.slice(0, -1),
        wsPort: Number(window.location.port || 80), wssPort: Number(window.location.port || 443),
        forceTLS: window.location.protocol === 'https:', enabledTransports: ['ws', 'wss'], enableStats: false,
        channelAuthorization: { customHandler: ({ socketId, channelName }, callback) => {
          void api.post<{ auth: string }>('/broadcasting/auth', { socket_id: socketId, channel_name: channelName })
            .then(r => { if (!abort.signal.aborted) callback(null, r) })
            .catch(() => { if (!abort.signal.aborted) callback(new Error('No se pudo autorizar el canal privado.'), null) })
        } },
      })
      socket.connection.bind('state_change', ({ current }: { current: string }) => { if (!abort.signal.aborted && current !== 'connected') setConectado(false) })
      const canal = socket.subscribe('private-sincronizacion')
      canal.bind('pusher:subscription_succeeded', () => { if (!abort.signal.aborted) { setConectado(true); void recuperar() } })
      canal.bind('pusher:subscription_error', () => { if (!abort.signal.aborted) { setConectado(false); setError('No se pudo autorizar la conexión en tiempo real. Revisá tu sesión.') } })
      canal.bind('sincronizacion.actualizada', ({ ejecucion }: { ejecucion: { estado: string } }) => {
        if (!abort.signal.aborted && ['ok', 'con_incidencias'].includes(ejecucion.estado)) void recuperar()
      })
      canal.bind('cobros.actualizados', (fragmento: FragmentoCobros) => {
        if (abort.signal.aborted) return
        const ejecucion = ensamblar(fragmento)
        if (ejecucion) recibir(ejecucion)
      })
    })
    return () => { abort.abort(); socket?.disconnect() }
  }, [intento, recibir])
  return { ...datos, conectado, cargando, error, recibir, actualizar: () => refrescar.current(), reconectar: () => { setConectado(false); setIntento(i => i + 1) } }
}

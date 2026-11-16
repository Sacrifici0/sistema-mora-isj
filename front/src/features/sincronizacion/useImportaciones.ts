import { createContext, useContext, useCallback, useEffect, useRef, useState } from 'react'
import Pusher from 'pusher-js'
import { api, RAIZ } from '@/shared/api/http'
import { combinarEjecuciones, type Ejecucion } from './ejecuciones'

type Estado = { historial: Ejecucion[]; websocket_key: string | null; permite_carga_limitada: boolean }

export const ImportacionesContext = createContext<ReturnType<typeof useEstadoImportaciones> | null>(null)

export function useImportaciones() {
  const estado = useContext(ImportacionesContext)
  if (!estado) throw new Error('Falta el proveedor de importaciones.')
  return estado
}

export function useEstadoImportaciones(habilitado: boolean) {
  const [historial, setHistorial] = useState<Ejecucion[]>([])
  const [conectado, setConectado] = useState(false)
  const [error, setError] = useState<string>()
  const [cargando, setCargando] = useState(true)
  const [permiteCargaLimitada, setPermiteCargaLimitada] = useState(false)
  const [intento, setIntento] = useState(0)
  const refrescar = useRef<() => void>(() => {})
  const recibir = useCallback((filas: Ejecucion[]) => setHistorial((previas) => combinarEjecuciones(previas, filas)), [])

  useEffect(() => {
    if (!habilitado) return
    const abort = new AbortController()
    let socket: Pusher | undefined
    let recuperando = false
    const recuperar = async () => {
      if (recuperando || abort.signal.aborted) return
      recuperando = true
      try {
        const datos = await api.get<Estado>('/sincronizacion/importaciones', { signal: abort.signal })
        if (abort.signal.aborted) return
        recibir(datos.historial)
        setPermiteCargaLimitada(datos.permite_carga_limitada === true)
        setError(undefined)
        return datos
      } catch (e) {
        if (!abort.signal.aborted) setError(e instanceof Error ? e.message : 'No se pudo recuperar el estado de la importación.')
      } finally {
        recuperando = false
        if (!abort.signal.aborted) setCargando(false)
      }
    }
    refrescar.current = () => { void recuperar() }
    let intervalo: number | undefined
    const iniciarPolling = () => {
      if (abort.signal.aborted || intervalo !== undefined) return
      intervalo = window.setInterval(() => { void recuperar() }, 15000)
    }
    const detenerPolling = () => {
      window.clearInterval(intervalo)
      intervalo = undefined
    }
    // Consulta periódicamente solo mientras el canal no esté disponible.
    iniciarPolling()
    void recuperar().then((datos) => {
      if (!datos || abort.signal.aborted) return
      if (!datos.websocket_key) {
        setError('No está configurada la conexión de actualizaciones en tiempo real.')
        return
      }
      socket = new Pusher(datos.websocket_key, {
        cluster: 'mt1', wsHost: window.location.hostname, wsPath: RAIZ.slice(0, -1),
        wsPort: Number(window.location.port || 80), wssPort: Number(window.location.port || 443),
        forceTLS: window.location.protocol === 'https:',
        enabledTransports: ['ws', 'wss'], enableStats: false,
        channelAuthorization: {
          customHandler: ({ socketId, channelName }, callback) => {
            void api.post<{ auth: string }>('/broadcasting/auth', { socket_id: socketId, channel_name: channelName })
              .then((respuesta) => { if (!abort.signal.aborted) callback(null, respuesta) })
              .catch(() => { if (!abort.signal.aborted) callback(new Error('No se pudo autorizar el canal privado.'), null) })
          },
        },
      })
      socket.connection.bind('state_change', ({ current }: { current: string }) => {
        if (!abort.signal.aborted && current !== 'connected') {
          setConectado(false)
          iniciarPolling()
        }
      })
      const canal = socket.subscribe('private-sincronizacion')
      canal.bind('pusher:subscription_succeeded', () => {
        if (abort.signal.aborted) return
        setConectado(true)
        detenerPolling()
        // Una lectura por suscripción/reconexión cierra el intervalo sin eventos.
        void recuperar()
      })
      canal.bind('pusher:subscription_error', () => {
        if (abort.signal.aborted) return
        setConectado(false)
        iniciarPolling()
        setError('No se pudo autorizar la conexión en tiempo real. Revisá tu sesión y reintentá.')
      })
      canal.bind('sincronizacion.actualizada', ({ ejecucion }: { ejecucion: Ejecucion }) => {
        if (!abort.signal.aborted) recibir([ejecucion])
      })
    })
    return () => {
      detenerPolling()
      abort.abort()
      socket?.disconnect()
    }
  }, [intento, recibir, habilitado])

  return {
    historial, conectado, error, cargando, recibir, permiteCargaLimitada,
    actualizar: () => refrescar.current(),
    reconectar: () => { setConectado(false); setIntento((valor) => valor + 1) },
  }
}

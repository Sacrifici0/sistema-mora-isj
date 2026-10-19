import { useEffect, useRef } from 'react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'

export default function NotificacionesPruebaPage() {
  const notificaciones = useRef(new Set<string | number>())
  const temporizadores = useRef(new Set<ReturnType<typeof setTimeout>>())

  useEffect(() => {
    const ids = notificaciones.current
    const timers = temporizadores.current
    return () => {
      timers.forEach(clearTimeout)
      ids.forEach((id) => toast.dismiss(id))
      timers.clear()
      ids.clear()
    }
  }, [])

  function registrar(id: string | number) {
    notificaciones.current.add(id)
    return id
  }

  function esperar(accion: () => void) {
    const timer = setTimeout(() => {
      temporizadores.current.delete(timer)
      accion()
    }, 1800)
    temporizadores.current.add(timer)
  }

  function limpiar() {
    temporizadores.current.forEach(clearTimeout)
    temporizadores.current.clear()
    notificaciones.current.forEach((id) => toast.dismiss(id))
    notificaciones.current.clear()
  }

  function probarCarga() {
    const id = registrar(toast.loading('Probando conexión…'))
    esperar(() => toast.success('Conexión correcta.', { id }))
  }

  function probarPromesa(falla: boolean) {
    const id = registrar(`prueba-promesa-${crypto.randomUUID()}`)
    const promesa = new Promise<string>((resolve, reject) => {
      esperar(() => falla
        ? reject(new Error('No se pudo completar la operación de prueba.'))
        : resolve('Los datos de prueba se procesaron correctamente.'),
      )
    })
    toast.promise(promesa, {
      id,
      loading: 'Procesando datos de prueba…',
      success: (mensaje) => mensaje,
      error: (error: Error) => error.message,
      duration: falla ? 10000 : 4500,
    })
  }

  const pruebas = [
    {
      nombre: 'Normal',
      detalle: 'Mensaje neutro sin estado especial.',
      ejecutar: () => registrar(toast('Esta es una notificación de prueba.')),
    },
    {
      nombre: 'Éxito',
      detalle: 'El mismo tipo que usa la prueba de conexión.',
      ejecutar: () => registrar(toast.success('Conexión correcta.')),
    },
    {
      nombre: 'Error',
      detalle: 'Permanece diez segundos y se puede cerrar manualmente.',
      ejecutar: () => registrar(toast.error('No se pudo conectar con el servicio.', { duration: 10000 })),
    },
    {
      nombre: 'Información',
      detalle: 'Información adicional para el usuario.',
      ejecutar: () => registrar(toast.info('Hay nuevos datos disponibles para consultar.')),
    },
    {
      nombre: 'Advertencia',
      detalle: 'Una situación que requiere atención.',
      ejecutar: () => registrar(toast.warning('Revisá la configuración antes de continuar.')),
    },
    {
      nombre: 'Con descripción',
      detalle: 'Título y texto secundario, con tildes y ñ.',
      ejecutar: () => registrar(toast.message('Configuración actualizada.', {
        description: 'La próxima sincronización utilizará la nueva configuración. ¿Necesitás revisar algo más?',
      })),
    },
    {
      nombre: 'Carga → éxito',
      detalle: 'Spinner que se transforma en éxito después de 1,8 segundos.',
      ejecutar: probarCarga,
    },
    {
      nombre: 'Promesa exitosa',
      detalle: 'Sonner sigue automáticamente el estado de una operación simulada.',
      ejecutar: () => probarPromesa(false),
    },
    {
      nombre: 'Promesa con error',
      detalle: 'Carga seguida de un error simulado.',
      ejecutar: () => probarPromesa(true),
    },
    {
      nombre: 'Con acción',
      detalle: 'Acción y cancelación sin efectos sobre datos reales.',
      ejecutar: () => registrar(toast('¿Querés continuar con la prueba?', {
        duration: 10000,
        action: {
          label: 'Continuar',
          onClick: () => registrar(toast.success('Acción de prueba ejecutada.')),
        },
        cancel: { label: 'Cancelar', onClick: () => {} },
      })),
    },
    {
      nombre: 'Persistente',
      detalle: 'No desaparece hasta que la cierres.',
      ejecutar: () => registrar(toast.info('Notificación persistente de prueba.', { duration: Infinity })),
    },
    {
      nombre: 'Personalizada',
      detalle: 'Contenido React propio, con el mismo estilo de la aplicación.',
      ejecutar: () => registrar(toast.custom((id) => (
        <div className="w-full rounded-lg border border-border bg-popover p-4 text-popover-foreground shadow-md">
          <p className="text-sm font-medium">Notificación personalizada</p>
          <p className="mt-1 text-xs text-muted-foreground">Este contenido es solo una demostración.</p>
          <Button variant="secondary" size="sm" className="mt-3" onClick={() => toast.dismiss(id)}>
            Cerrar notificación
          </Button>
        </div>
      ))),
    },
  ]

  return (
    <section className="mx-auto max-w-4xl space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">Solo desarrollo</p>
          <h2 className="mt-1 text-xl font-semibold">Pruebas de notificaciones</h2>
          <p className="mt-2 max-w-xl text-sm text-muted-foreground">
            Probá los tipos y variantes disponibles en Sonner. En la aplicación, por ahora se usan
            éxito y error. Cambiá el tema desde la cabecera para revisar ambos modos.
          </p>
        </div>
        <Button variant="outline" onClick={limpiar}>Limpiar pruebas</Button>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {/* oxlint-disable-next-line react/refs -- Las refs solo se leen al ejecutar eventos, no al renderizar las tarjetas. */}
        {pruebas.map(({ nombre, detalle, ejecutar }) => (
          <div key={nombre} className="flex flex-col items-start gap-3 rounded-sm border border-border bg-card p-4">
            <h3 className="text-sm font-medium">{nombre}</h3>
            <p className="flex-1 text-xs text-muted-foreground">{detalle}</p>
            <Button variant="secondary" onClick={() => ejecutar()}>Probar {nombre.toLowerCase()}</Button>
          </div>
        ))}
      </div>

      <p className="text-xs text-muted-foreground">
        No se realizan peticiones al backend ni se modifican datos. Las notificaciones de prueba
        se cierran al salir de esta página.
      </p>
    </section>
  )
}

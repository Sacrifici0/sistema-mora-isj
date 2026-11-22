import { useState, type ComponentProps } from 'react'
import { Dialog as DialogPrimitive } from 'radix-ui'
import { cn } from '@/shared/lib/utils'
import { usePresenciaPanel } from './presencia-panel-context'

export function Sheet(props: ComponentProps<typeof DialogPrimitive.Root>) {
  const presencia = usePresenciaPanel()
  return <DialogPrimitive.Root {...props} open={presencia?.abierto ?? props.open} />
}

type SheetContentProps = ComponentProps<typeof DialogPrimitive.Content> & {
  centrado?: boolean
  superpuesto?: boolean
}

export function SheetContent({ className, children, centrado = false, superpuesto = false, onAnimationEnd, onCloseAutoFocus, ...props }: SheetContentProps) {
  const presencia = usePresenciaPanel()
  const [focoAnterior] = useState(() => document.activeElement as HTMLElement | null)
  return <DialogPrimitive.Portal>
    <DialogPrimitive.Overlay className={cn('panel-fondo fixed inset-0 bg-black/40', superpuesto ? 'z-[60]' : 'z-50')} />
    <DialogPrimitive.Content
      {...props}
      className={cn('panel-superficie fixed flex w-full flex-col bg-card text-card-foreground shadow-xl outline-none',
        centrado ? 'panel-centrado left-1/2 top-1/2 max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-lg border border-border' : 'inset-y-3 right-3 w-[calc(100%-1.5rem)] max-w-xl overflow-hidden rounded-2xl border border-border shadow-2xl',
        superpuesto ? 'z-[60]' : 'z-50', className)}
      onCloseAutoFocus={evento => {
        onCloseAutoFocus?.(evento)
        if (!evento.defaultPrevented && focoAnterior?.isConnected) {
          evento.preventDefault()
          focoAnterior.focus()
        }
      }}
      onAnimationEnd={evento => {
        onAnimationEnd?.(evento)
        if (evento.target === evento.currentTarget && evento.currentTarget.dataset.state === 'closed') presencia?.finalizar()
      }}
    >
      {children}
    </DialogPrimitive.Content>
  </DialogPrimitive.Portal>
}

export function SheetTitle({ className, ...props }: ComponentProps<typeof DialogPrimitive.Title>) {
  return <DialogPrimitive.Title className={cn('text-lg font-semibold', className)} {...props} />
}

export function SheetDescription({ className, ...props }: ComponentProps<typeof DialogPrimitive.Description>) {
  return <DialogPrimitive.Description className={cn('text-sm text-muted-foreground', className)} {...props} />
}

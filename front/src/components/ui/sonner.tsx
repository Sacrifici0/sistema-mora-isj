import { Toaster as Sonner, type ToasterProps } from 'sonner'
import { useTheme } from '@/shared/theme/useTheme'

export function Toaster(props: ToasterProps) {
  const { tema } = useTheme()

  return (
    <Sonner
      theme={tema}
      position="top-right"
      offset={{ top: 72, right: 24 }}
      mobileOffset={{ top: 72, right: 16, left: 16 }}
      closeButton
      containerAriaLabel="Notificaciones"
      toastOptions={{
        duration: 4500,
        closeButtonAriaLabel: 'Cerrar notificación',
        classNames: {
          toast: 'mora-toast !rounded-md !bg-popover !text-popover-foreground !font-sans !shadow-sm',
          description: '!text-muted-foreground',
          closeButton: '!top-0 !right-0 !left-auto ![transform:translate(35%,-35%)] !border-border !bg-popover !text-popover-foreground',
        },
      }}
      {...props}
    />
  )
}

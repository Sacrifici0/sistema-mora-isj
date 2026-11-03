import type { ComponentProps } from 'react'
import { Switch as SwitchPrimitive } from 'radix-ui'
import { cn } from '@/shared/lib/utils'

export function Switch({ className, ...props }: ComponentProps<typeof SwitchPrimitive.Root>) {
  return <SwitchPrimitive.Root
    className={cn('inline-flex h-6 w-11 shrink-0 items-center rounded-full border border-border-strong bg-muted transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background disabled:cursor-wait disabled:opacity-60 data-[state=checked]:border-marca data-[state=checked]:bg-marca motion-reduce:transition-none', className)}
    {...props}
  >
    <SwitchPrimitive.Thumb className="pointer-events-none block size-4 rounded-full bg-foreground shadow-sm transition-transform data-[state=unchecked]:translate-x-1 data-[state=checked]:translate-x-6 data-[state=checked]:bg-white motion-reduce:transition-none" />
  </SwitchPrimitive.Root>
}

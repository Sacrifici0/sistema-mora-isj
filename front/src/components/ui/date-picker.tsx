import { useState } from 'react'
import { CalendarBlank } from '@phosphor-icons/react'
import { Button } from '@/components/ui/button'
import { Calendar } from '@/components/ui/calendar'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { fechaDesdeApi, fechaParaApi, fechaVisible } from '@/shared/lib/fecha'
import { cn } from '@/shared/lib/utils'

type DatePickerProps = {
  id: string
  etiqueta: string
  value: string
  onChange: (valor: string) => void
  disabled?: boolean
  despuesDe?: string
  hasta?: string
  'aria-describedby'?: string
  'aria-invalid'?: boolean
  className?: string
}

export function DatePicker({
  id,
  etiqueta,
  value,
  onChange,
  disabled = false,
  despuesDe,
  hasta,
  'aria-describedby': descripcion,
  'aria-invalid': invalido,
  className,
}: DatePickerProps) {
  const [abierto, setAbierto] = useState(false)
  const fecha = fechaDesdeApi(value)
  const limite = despuesDe ? fechaDesdeApi(despuesDe) : undefined
  const maximo = hasta ? fechaDesdeApi(hasta) : undefined

  return (
    <Popover open={abierto && !disabled} onOpenChange={setAbierto}>
      <PopoverTrigger asChild>
        <Button
          id={id}
          type="button"
          variant="outline"
          disabled={disabled}
          aria-label={`${etiqueta}: ${fechaVisible(value) || 'sin seleccionar'}`}
          aria-describedby={descripcion}
          aria-invalid={invalido}
          className={cn('h-10 w-full justify-start rounded-lg border-[1.5px] font-normal', !fecha && 'text-muted-foreground', className)}
        >
          <CalendarBlank className="size-4 text-muted-foreground" aria-hidden />
          {fecha ? fechaVisible(value) : 'Seleccioná una fecha'}
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-auto p-0" aria-label={etiqueta}>
        <Calendar
          mode="single"
          required
          autoFocus
          selected={fecha}
          defaultMonth={fecha ?? limite}
          disabled={disabled ? true : [
            ...(limite ? [{ before: new Date(limite.getFullYear(), limite.getMonth(), limite.getDate() + 1) }] : []),
            ...(maximo ? [{ after: maximo }] : []),
          ]}
          onSelect={(seleccionada) => {
            onChange(fechaParaApi(seleccionada))
            setAbierto(false)
          }}
        />
      </PopoverContent>
    </Popover>
  )
}

import { useState, type ChangeEvent, type ComponentProps } from 'react'
import { format } from 'date-fns'
import { es } from 'date-fns/locale'
import { DayPicker, getDefaultClassNames, type DropdownProps } from 'react-day-picker'
import { buttonVariants } from '@/components/ui/button'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { cn } from '@/shared/lib/utils'

export function Calendar({
  className,
  classNames,
  locale = es,
  weekStartsOn = 1,
  showOutsideDays = true,
  captionLayout = 'dropdown',
  labels,
  components,
  ...props
}: ComponentProps<typeof DayPicker>) {
  const defaults = getDefaultClassNames()
  const [finNavegacion] = useState(() => new Date(new Date().getFullYear() + 10, 11))
  const idioma = { ...es, ...locale }

  return (
    <DayPicker
      locale={idioma}
      weekStartsOn={weekStartsOn}
      showOutsideDays={showOutsideDays}
      captionLayout={captionLayout}
      startMonth={new Date(1900, 0)}
      endMonth={finNavegacion}
      className={cn('w-fit p-3', className)}
      classNames={{
        root: defaults.root,
        months: 'relative flex flex-col gap-4 sm:flex-row',
        month: 'flex w-full flex-col gap-3',
        month_caption: 'flex h-8 items-center justify-center px-8',
        caption_label: 'inline-flex items-center gap-1 text-sm font-medium capitalize',
        dropdowns: 'flex items-center justify-center gap-1',
        nav: 'pointer-events-none absolute inset-x-0 top-0 flex justify-between',
        button_previous: cn(buttonVariants({ variant: 'ghost', size: 'icon' }), 'pointer-events-auto size-8'),
        button_next: cn(buttonVariants({ variant: 'ghost', size: 'icon' }), 'pointer-events-auto size-8'),
        chevron: 'size-4 fill-current',
        month_grid: 'w-full border-collapse',
        weekdays: 'flex',
        weekday: 'flex size-9 items-center justify-center text-xs font-normal text-muted-foreground',
        week: 'mt-1 flex w-full',
        day: 'relative size-9 p-0 text-center text-sm',
        day_button: cn(buttonVariants({ variant: 'ghost', size: 'icon' }), 'size-9 rounded-md p-0 font-normal'),
        selected: 'rounded-md [&>button]:bg-primary [&>button]:text-primary-foreground [&>button]:hover:bg-primary/90',
        today: 'rounded-md bg-muted text-foreground',
        outside: 'text-muted-foreground/60',
        disabled: 'pointer-events-none opacity-30',
        hidden: 'invisible',
        ...classNames,
      }}
      labels={{
        labelNav: () => 'Navegación del calendario',
        labelPrevious: () => 'Ir al mes anterior',
        labelNext: () => 'Ir al mes siguiente',
        labelMonthDropdown: () => 'Elegir mes',
        labelYearDropdown: () => 'Elegir año',
        labelDayButton: (fecha, modificadores) => [
          format(fecha, 'PPPP', { locale: idioma }),
          modificadores.today ? 'hoy' : '',
          modificadores.selected ? 'seleccionado' : '',
        ].filter(Boolean).join(', '),
        ...labels,
      }}
      components={{ Dropdown: CalendarDropdown, ...components }}
      {...props}
    />
  )
}

function CalendarDropdown({ options, value, onChange, disabled, 'aria-label': etiqueta }: DropdownProps) {
  return (
    <Select
      value={String(value)}
      disabled={disabled}
      onValueChange={(seleccion) => {
        // DayPicker consume únicamente target.value para navegar al mes/año elegido.
        onChange?.({ target: { value: seleccion } } as ChangeEvent<HTMLSelectElement>)
      }}
    >
      <SelectTrigger aria-label={etiqueta} className="gap-1 px-1.5 capitalize">
        <SelectValue />
      </SelectTrigger>
      <SelectContent align="center">
        {options?.map((opcion) => (
          <SelectItem key={opcion.value} value={String(opcion.value)} disabled={opcion.disabled} className="capitalize">
            {opcion.label}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  )
}

Al trabajar en el frontend, consultar `docs/shadcn/llms.txt` para encontrar
la documentación de shadcn/ui. Revisar `components.json` y los componentes
existentes en `src/components/ui/` antes de agregar otros.

No usar el atributo HTML `title` para ayudas de interfaz. Usar los componentes
`Tooltip`, `TooltipTrigger` y `TooltipContent` de `src/components/ui/tooltip.tsx`,
manteniendo etiquetas accesibles y soporte de teclado. Para controles
deshabilitados, envolver el control en un elemento enfocable como disparador.

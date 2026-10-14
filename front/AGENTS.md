Al trabajar en el frontend, consultar `docs/shadcn/llms.txt` para encontrar
la documentación de shadcn/ui. Revisar `components.json` y los componentes
existentes en `src/components/ui/` antes de agregar otros.

No usar el atributo HTML `title` para ayudas de interfaz. Usar los componentes
`Tooltip`, `TooltipTrigger` y `TooltipContent` de `src/components/ui/tooltip.tsx`,
manteniendo etiquetas accesibles y soporte de teclado. Para controles
deshabilitados, envolver el control en un elemento enfocable como disparador.

Todo texto visible para el usuario debe estar escrito en español con ortografía
correcta, usando UTF-8. No omitir tildes, ñ ni signos de apertura (¿, ¡) cuando
correspondan. Incluir etiquetas, mensajes, tooltips y textos de accesibilidad.
Mantener el voseo y no modificar identificadores técnicos, rutas ni claves de API.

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

## Calendarios y selección de fechas

Al agregar selección de fechas a una vista, reutilizar `DatePicker` de
`src/components/ui/date-picker.tsx`. Para calendarios visibles sin desplegable,
usar `Calendar` de `src/components/ui/calendar.tsx`. Ambos son componentes
compartidos: no duplicarlos en módulos ni usar `<input type="date">` o el
calendario nativo del navegador como alternativa.

Conservar el idioma español, la semana desde el lunes, los selectores de mes y
año con `Select`, la compatibilidad con ambos temas y el soporte de teclado.
Mostrar fechas como `dd/mm/aaaa` y enviarlas a la API como `aaaa-mm-dd`, usando
las funciones de `src/shared/lib/fecha.ts` sin conversiones a UTC. Configurar
los límites de fechas según la regla de cada formulario.

## Íconos en controles

Todo botón de acción lleva un ícono de `@phosphor-icons/react`, antes del texto
(salvo Siguiente, que lo lleva después). Peso `regular` (el de defecto); sin
`size-*` dentro de `Button`, que ya lo ajusta (`size-4`, o `size-3.5` en `sm`);
fuera de un botón, `size-4`. Siempre `aria-hidden`. Un botón solo con ícono
lleva `aria-label` y `Tooltip`. Mientras procesa, el ícono se reemplaza por
`CircleNotch` con `animate-spin`. Para notas aclaratorias, usar `Ayuda`
(`src/shared/ui/Ayuda.tsx`: ícono `Info` con `Tooltip`) en vez de párrafos.

| Acción | Ícono |
| --- | --- |
| Buscar | `MagnifyingGlass` |
| Filtros / Limpiar filtros | `Funnel` / `FunnelX` |
| Aplicar, Confirmar | `Check` |
| Guardar, Registrar | `FloppyDisk` |
| Agregar, Nuevo | `Plus` |
| Editar | `PencilSimple` |
| Eliminar | `Trash` |
| Cancelar, Cerrar | `X` |
| Reintentar | `ArrowClockwise` |
| Actualizar, Sincronizar | `ArrowsClockwise` |
| Reconectar | `PlugsConnected` |
| Ver detalle | `Eye` |
| Gestionar | `NotePencil` |
| Descargar, Exportar | `DownloadSimple` |
| Volver | `ArrowLeft` |
| Anterior / Siguiente | `CaretLeft` / `CaretRight` |
| Ingresar / Cerrar sesión | `SignIn` / `SignOut` |
| Cambiar contraseña | `Key` |
| Ir al inicio | `House` |

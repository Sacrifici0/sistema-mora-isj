# Clasificaciones de mora — Iteración 5: integración

## Cambios

- El detalle deja de consultar y mostrar `historial_mora`. Los registros existentes
  se conservan; la mora actual continúa calculándose al consultar.
- El catálogo de tipos de acción usa la misma selección de referencias generales,
  activas y vigentes que `MoraActual::idRangoSql`, por nivel lógico (1–3).
  La validación rechaza referencias anteriores o futuras.
- Al sincronizar acciones se conservan las configuraciones de referencias anteriores
  y canales inactivos. El editor envía las configuraciones editables y conserva
  todos los pares de las celdas no modificadas. Si una celda tiene varios canales,
  los muestra y explica que elegir una opción los reemplaza.
- Registrar una gestión vuelve a consultar listado y resumen de Cartera.
- El botón Gestionar exige `registrar_acciones`; los selectores del formulario
  tienen nombres accesibles explícitos.
- Se ajusta la cuadrícula del resumen para pantallas angostas.

## Verificación

- 22 pruebas frontend aprobadas, incluyendo regresión de múltiples canales.
- 22 pruebas backend focalizadas (`TiposAccionTest|CarteraTest`) aprobadas,
  con 104 aserciones. Cubren selección vigente, rechazo de referencias anteriores,
  preservación de configuraciones históricas y retiro del historial del contrato.
- La ejecución inicial de la suite completa tuvo 246 pruebas aprobadas y una
  expectativa antigua de historial fallida; se adaptó esa prueba al contrato nuevo
  y se volvió a ejecutar el conjunto afectado indicado arriba.
- Compilación TypeScript/Vite aprobada. Lint sin errores y con las cinco
  advertencias previas. Persisten las advertencias de Vite sobre configuración y
  tamaño del paquete.
- Recorrido automatizado en Edge mediante Playwright: Configuración → apertura
  del editor → Escape → Cartera → detalle multiclase → acción → registro de gestión
  → nueva lectura de Cartera. Comprueba ausencia del historial, dos segmentos por
  clase, envío del identificador de deuda y ausencia de errores JavaScript.
- Inspección del detalle a 390 × 844 en tema oscuro, con navegación contraída.

## Reproducción del navegador

`front/tests/mora-browser.cjs` usa Edge instalado y Playwright disponible mediante
`NODE_PATH`. Requiere la aplicación local en `http://localhost:8080`.

```powershell
$env:NODE_PATH='C:\ruta\a\node_modules'
$env:MORA_SCREENSHOT='C:\ruta\a\mora-mobile.png'
node front/tests/mora-browser.cjs
```

Las respuestas HTTP se simulan en el navegador; el registro no modifica datos
institucionales. Esta evidencia verifica integración de interfaz, no persistencia
contra la API real. La validación con datos institucionales, edición concurrente
desde dos sesiones y cierre de tareas en Notion quedan para la iteración 6.

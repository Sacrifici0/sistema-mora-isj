# Demostración de la API institucional

> Documento histórico. La sección temporal **Pruebas de API**, su explorador y
> los endpoints `/api/pruebas-api/*` fueron retirados el 03/11/2026.
> El recorrido descrito a continuación ya no está disponible en la aplicación.
> La integración vigente se utiliza desde **Sincronización** y **Cartera**.

## Objetivo

Explorar los seis endpoints de GeoPagos y SUCIVE desde `/pruebas-api` para
contrastar con la Intendencia los datos disponibles y las definiciones pendientes.
Los listados consultan el servicio en el momento. La cartera local sigue siendo
independiente: estas consultas no importan ni actualizan sus registros.

## Preparación

1. Iniciar el entorno con `docker compose up -d`.
2. Comprobar `docker compose exec api php artisan migrate:status`. La base debe
   estar alineada con el código para iniciar sesión. El 26/10 se aplicaron las
   cuatro migraciones pendientes; antes se verificó que `auditorias` estaba vacía,
   porque la migración de auditoría recrea esa tabla.
3. Verificar que las credenciales institucionales estén configuradas en `back/.env`.
4. Ingresar con un administrador activo con permiso `sincronizar` y abrir
   **Pruebas de API**. En el entorno de demostración existen los usuarios del README.
5. Seleccionar 10 registros por página para comenzar.

El límite local predeterminado es 30 consultas/minuto por usuario, compartido entre
los seis listados. `INSTITUCIONAL_CONSULTAS_POR_MINUTO` permite ajustarlo;
es una decisión técnica local, no una capacidad garantizada por la Intendencia.
El mensaje 429 indica cuánto esperar. No hace falta consultar automáticamente.

## Recorrido sugerido (5–10 minutos)

1. **GeoPagos → Contribuyentes**: consultar una página, abrir el detalle y mostrar
   la distinción entre CM y número de padrón, los contactos de Personas/GeoPagos
   y los valores vacíos o nulos. Probar Siguiente/Anterior.
2. Tomar un CM de esa respuesta e ingresarlo en **CM exacto**. Cambiar a
   **Deudas pendientes**: el origen y el CM se conservan. Mostrar importe agregado,
   vencimientos, tributos y años. No presentar el total como importe por tributo.
3. Cambiar a **Cobros / facturas canceladas**. Seleccionar un intervalo; explicar
   que el inicio se incluye y el final se excluye. Un resultado vacío es válido.
   Para una consulta con movimientos verificados, limpiar el filtro CM y usar
   del **28/03/2026 al 29/03/2026**. Ver número, fecha e importe del cobro.
4. **SUCIVE → Contribuyentes**: el cambio de origen limpia los filtros. Elegir
   un CM propio de SUCIVE. Mostrar matrícula y ausencia posible de titular.
5. Pasar a **Deudas pendientes** del mismo CM. Una deuda puede existir sin
   datos personales; eso no implica que el registro sea inválido.
6. **SUCIVE → Cobros / facturas canceladas**: usar el mismo intervalo de marzo,
   limpiando CM si no hay movimientos. Abrir detalle y explicar los campos de
   procedencia personal cuando estén presentes.

El endpoint de canceladas entrega el último cobro por padrón dentro del período,
no todos sus pagos. Un cobro no implica saldo cero. Los datos cambian: no esperar
siempre las mismas cantidades ni utilizar los ejemplos ficticios como datos reales.

## Preguntas para cerrar en la reunión

- ¿Existe un identificador estable de contribuyente? ¿Se puede exponer en los seis endpoints?
- ¿Un contribuyente puede tener varios padrones? ¿Hay cotitulares y cuál devuelve la API?
- ¿Cómo interpretar tipo, unicidad y ausencia del documento?
- ¿Cómo identificar cambios de titular y a quién corresponde la deuda anterior?
- ¿Qué significan `ORIGEN_DATOS_PERSONALES` y `CM_CONVENIO_DATOS_PERSONALES`?
- ¿Qué prioridad tienen los contactos de Personas, GeoPagos y los datos corregidos localmente?
- ¿Qué significa que un padrón deje de aparecer en pendientes?
- ¿Cómo evitar duplicar importes de convenios y cobros compartidos?

## Evidencia del 26/10/2026

### API real desde el cliente del backend

Una consulta por endpoint, `page=1`, `per_page=1`, `include_total=true`.
Para canceladas: `fecha_desde=2026-03-28`, `fecha_hasta=2026-03-29`.
Se validaron los registros y metadatos con el mismo método del explorador;
solo se conservaron cantidades, tiempos y nombres de campos, no datos personales.

| Origen | Consulta | Registros recibidos | Total informado | Duración |
| --- | --- | ---: | ---: | ---: |
| GeoPagos | Contribuyentes | 1 | 71.889 | 4,27 s |
| GeoPagos | Pendientes | 1 | 23.119 | 2,61 s |
| GeoPagos | Canceladas | 1 | 137 | 0,61 s |
| SUCIVE | Contribuyentes | 1 | 161.256 | 1,56 s |
| SUCIVE | Pendientes | 1 | 119.939 | 5,74 s |
| SUCIVE | Canceladas | 1 | 346 | 3,67 s |

Es una muestra de conectividad y formato, no una prueba de carga, garantía de
tiempos ni validación de todos los registros o combinaciones de filtros.

### Navegador con backend y servicio reales

- Sesión de administrador y límite configurable visibles.
- GeoPagos: contribuyentes (10 filas), segunda página y pendientes filtrados por
  un CM de la primera página (1 fila).
- SUCIVE: contribuyentes (10 filas) y pendientes del mismo CM dentro de SUCIVE (1 fila).
- Canceladas de ambos orígenes: consultas filtradas por esos CM con el intervalo
  inicial de un día; ambas devolvieron correctamente cero registros.
- Conteos locales antes y después: 60 contribuyentes, 60 padrones, 60 deudas,
  40 contactos, 0 pagos informados y 0 sincronizaciones. No hubo importación.

### Casos simulados y automatizados

Los conteos siguientes corresponden a la validación previa a retirar «Probar
endpoint». Luego se eliminaron sus pruebas específicas y se trasladó la cobertura
de reintentos a los listados del explorador.

- 50 pruebas del módulo backend, 498 aserciones: permisos de los seis listados,
  filtros, fechas, paginación, vacíos, respuestas inválidas, errores sanitizados,
  timeout, configuración ausente y límite compartido por usuario.
- 10 pruebas frontend; incluye precisión decimal, fechas locales y cancelación HTTP.
- Navegador con respuestas simuladas: descarte de respuesta tardía al cambiar
  origen, distinción nulo/vacío, error 502 conservando el resultado previo y
  mensaje 429 con tiempo de espera.
- Compilación aprobada; lint sin errores, con cuatro advertencias preexistentes.

Comandos para repetir las verificaciones automatizadas:

```sh
docker compose exec api php artisan test --filter=PruebasApiInstitucionalTest
docker compose exec front npm test
docker compose exec front npm run build
docker compose exec front npm run lint
```

La importación persistente y las reglas de identidad siguen pendientes de la reunión.

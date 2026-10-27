# Cobros informados — Iteración 4: Cartera y contribuyentes

## Consulta en la interfaz

El detalle lateral de deuda incluye **Cobros informados**. En el detalle del
contribuyente, cada padrón tiene una sección desplegable que carga los cobros al
abrirse. Ambas vistas reutilizan el mismo componente.

- Fecha y hora informadas, número de cobro, importe exacto con `$`, origen y
  fecha de consulta. Los importes desconocidos se muestran como `n/d`.
- Orden descendente por fecha, hora e identificador, con diez registros por página.
- Aviso cuando la misma referencia aparece en otros padrones del mismo origen.
  El importe no se distribuye entre ellos ni se presenta como total recaudado.
- Incidencias del cobro y de la última observación del padrón, incluidos registros
  rechazados que no se incorporaron a la lista.
- Última consulta del origen, período consultado y estados provisional, en curso
  o fallido cuando corresponda.
- Estados de carga, error con reintento y vacíos diferenciados: sin origen,
  sin consultas o sin cobros incorporados.

La fecha de consulta de pendientes se muestra separadamente junto al saldo.
La interfaz explica que canceladas devuelve el último cobro por padrón dentro
del período consultado y que la lista puede no contener todos los pagos.
Un estado vacío no significa que el contribuyente no haya pagado.

## Contrato de lectura

`GET /api/padrones/{padron}/cobros?page=1` requiere autenticación, usuario activo
y permiso `ver_cartera`. Valida la página y devuelve una respuesta `no-store`.

La asociación se consulta por **origen + CM**, incluso cuando `padron_id` todavía
no está guardado en el cobro. La lectura no persiste vínculos ni modifica deudas.
La referencia compartida se identifica por origen, número de cobro y fecha;
se informa la cantidad de otros CM, sin exponer sus titulares.

La respuesta conserva importes y números de cobro como cadenas, los valores nulos
y la hora informada sin conversión de zona. Incluye paginación, fuente, última
consulta del origen y última observación del padrón. No expone documentos ni
los datos originales del titular.

Los cobros no descuentan saldos ni cancelan deudas. Pendientes sigue siendo la
fuente del saldo; tampoco se infiere el pago de deudas anteriores.

## Validación

- Backend completo: **181 pruebas y 1.323 aserciones aprobadas**.
- Frontend: **17 pruebas aprobadas** y build satisfactorio.
- Lint: cero errores y cuatro advertencias preexistentes.
- Pint aprobado en el controlador, recurso y pruebas afectados.
- Las cuatro pruebas nuevas verifican permisos, aislamiento por origen/CM,
  precisión, nulos, negativos, paginación, incidencias y lectura sin mutaciones.

### Navegador con datos reales

Se verificó el estado vacío en Cartera y en el contribuyente. Las 868 asociaciones
importadas actualmente no coinciden con la muestra local de 201 padrones de
pendientes; por eso esas vistas todavía no muestran cobros reales asociados.

### Navegador con respuestas simuladas

Se probaron listas positivas en ambas vistas mediante interceptación HTTP,
sin insertar registros financieros sintéticos en las tablas de negocio:

- Importe exacto `$ 9.007.199.254.740.993,12`, importe nulo y negativo.
- Referencias compartidas, incidencias y observación rechazada.
- Cambio de página y carga al desplegar el padrón del contribuyente.
- Error HTTP 500 y reintento exitoso contra la API real.
- Detalle lateral a 390 px de ancho sin desbordamiento horizontal.

Las interceptaciones se retiraron y se restauró la visualización de datos reales.
La validación integrada de aceptación corresponde a la siguiente iteración.

# Validación integral de pendientes — Iteración 7

## Alcance

La validación se concentra en pendientes, conforme al acuerdo posterior al plan mensual. El volumen de referencia adoptado es **120.000 registros por origen** (240.000 entre GeoPagos y SUCIVE), configurable al ejecutar el escenario. Las canceladas quedan para una validación posterior.

Se mantienen las herramientas «Traer 10», «Traer 10 c/u» y «Consultar cobros de la carga de prueba», con sus restricciones existentes. Su retirada sigue siendo una tarea de cierre previa a producción.

## Herramientas incorporadas

- `back/tests/Support/PaginaPendientesSintetica.php`: generador determinista por página. Incluye identidades distintas con dígito verificador válido, compartidas entre orígenes, contactos en el 10 % de los padrones, campos opcionales y decimales exactos. Son datos sintéticos, no una copia institucional.
- `back/tests/Feature/ValidacionIntegralPendientesTest.php`: regresión del ciclo completo multipágina y del reintento después de una paginación inconsistente. Comprueba entidades, consultas, versiones, revisiones y saldos, utilizando el job y los servicios del circuito operativo.
- `back/tests/manual/pendientes/validar.php`: ejecutor reproducible, fuera de la suite habitual, sobre una base exclusiva. Inicia una API HTTP local y procesos PHP independientes que consumen la cola real de PostgreSQL.

El simulador solo admite endpoints de pendientes. Las consultas de revisión generadas por ausencias se conservan en la base y sus trabajos se trasladan a `validacion-canceladas` antes de iniciar el siguiente worker. No se consumen en esta validación.

## Ejecución

Requiere los servicios de desarrollo, dependencias de Composer y PHP con soporte de señales en el contenedor. Cada ejecución requiere una base nueva: el ejecutor aplica las migraciones y rechaza bases con datos funcionales. No borra ni reinicia bases automáticamente.

Ejemplo con el usuario PostgreSQL `mora` del entorno local:

```powershell
docker compose exec -T db createdb -U mora mora_validacion_pendientes_volumen
docker compose exec -T -e APP_ENV=testing -e DB_DATABASE=mora_validacion_pendientes_volumen -e DB_URL= api php tests/manual/pendientes/validar.php volumen 120000

docker compose exec -T db createdb -U mora mora_validacion_pendientes_recuperacion
docker compose exec -T -e APP_ENV=testing -e DB_DATABASE=mora_validacion_pendientes_recuperacion -e DB_URL= api php tests/manual/pendientes/validar.php recuperacion 2001
```

Para una comprobación corta del circuito de volumen se puede usar `2001` en otra base nueva. El nombre debe empezar por `mora_validacion_pendientes_` y el entorno debe ser `testing`. La configuración de Laravel no debe estar cacheada. El simulador usa un puerto libre de loopback y credenciales sintéticas, reemplazando la configuración institucional únicamente en los procesos de validación.

Opcionalmente, el tercer argumento indica el directorio de salida dentro del contenedor. Por defecto se utiliza `back/storage/app/validacion-pendientes-AAAAMMDD-HHMMSS/`, accesible también desde el host. Cada corrida conserva la base y los informes para inspección posterior.

Pruebas automatizadas:

```powershell
docker compose exec -T api php artisan test --filter=ValidacionIntegralPendientesTest
docker compose exec -T api php artisan test
```

## Escenarios y aserciones

### Volumen

1. Primera carga completa manual de ambos orígenes.
2. Repetición mensual idéntica: dos procesos de programación concurrentes deben encolar una sola ejecución del período. La carga manual previa no acredita el período.
3. Cambio del importe en los CM múltiplos de 100: solo esos registros generan versiones nuevas.
4. Ausencia del último 1 % de registros por origen: apertura de revisiones y conservación de los saldos.
5. Reaparición: finalización de las revisiones y reutilización de la evidencia ya conocida.

Todas las etapas comprueban que una solicitud manual adicional no puede superponerse. Con 120.000 registros por origen se esperan al finalizar **240.000 deudas, 120.000 contribuyentes, 242.400 versiones, 1.197.600 observaciones y 2.400 revisiones finalizadas por reaparición**.

### Interrupciones y recuperación

- El simulador establece una barrera al recibir la segunda página. Para entonces la primera página está confirmada en PostgreSQL.
- Se inicia un segundo worker para comprobar que no consume el trabajo reservado y se termina el primero mediante `SIGKILL`, sin ejecutar su tratamiento normal de errores.
- Se adelanta exclusivamente el vencimiento persistido de esa ejecución, evitando esperar quince minutos. La recuperación debe ser idempotente y conservar las páginas confirmadas.
- Se repite el caso con GeoPagos y SUCIVE. Si GeoPagos ya terminó, el reintento solo puede incluir SUCIVE; cada origen reintentado empieza en la página 1.
- Se simulan HTTP 401 y JSON inválido en la segunda página de SUCIVE, con posterior reintento.
- Se comprueba que los fallos no generan ausencias ni duplican versiones o deudas.

Los trabajos interrumpidos quedan reservados en `validacion-interrumpidos` como evidencia. La indisponibilidad temporal del scheduler, los errores transitorios, las cargas limitadas, los permisos y la configuración se cubren además con las suites existentes de sincronización y configuración.

## Métricas y límites de interpretación

`informe.json` contiene por etapa:

- Resultado, contadores y evaluación de ausencias por origen.
- Tiempo del worker y pico de memoria asignada por PHP.
- Cantidad de consultas SQL, sentencias de escritura y tiempo acumulado de SQL.
- Secuencia exacta de peticiones HTTP por origen y página.
- Cantidad de filas y tamaño físico con índices de las tablas relevantes, antes y después.

Las sentencias SQL no equivalen a filas modificadas ni a escrituras físicas en disco. El tamaño físico incluye espacio reutilizable de PostgreSQL. La memoria medida corresponde al proceso del worker, no al servidor HTTP ni a PostgreSQL; un worker terminado con `SIGKILL` no produce métricas finales. El tiempo corresponde a una API local sintética, sin la latencia del proveedor.

No hay un objetivo de rendimiento aprobado. Los resultados sirven como referencia del entorno utilizado, no como garantía de duración en producción. Para comparar mejoras, repetir sobre otra base nueva y con recursos/carga de máquina equivalentes.

## Resultados obtenidos el 16/11/2026

Entorno: Docker Desktop, 20 CPU lógicas y aproximadamente 11,6 GiB de RAM asignada al motor; PHP 8.4.27 y PostgreSQL 17.10. Los servicios habituales de desarrollo permanecieron activos. Parte de la medición coincidió con pruebas automatizadas en otra base, por lo que no constituye una medición de rendimiento en una máquina dedicada.

### Recuperación: aprobada

Corrida final: `back/storage/app/validacion-pendientes-20261116-212433/informe.json`, con 2.001 pendientes por origen y workers independientes.

| Escenario | Resultado comprobado | Tiempo del worker posterior |
| --- | --- | --- |
| Interrupción durante GeoPagos | Conserva 1.000 observaciones; reintenta ambos orígenes desde la página 1 | 18,03 s |
| Interrupción durante SUCIVE | Conserva GeoPagos y la primera página de SUCIVE; reintenta solo SUCIVE | 10,26 s |
| HTTP 401 en SUCIVE | Finaliza con error, conserva páginas y admite reintento de SUCIVE | 10,16 s |
| JSON inválido en SUCIVE | Finaliza con error, conserva páginas y admite reintento de SUCIVE | 10,10 s |

El segundo worker no consumió el trabajo reservado. La recuperación fue idempotente, no se generaron ausencias y se conservaron exactamente 4.002 deudas y 4.002 versiones. Los procesos que finalizaron utilizaron entre 48 y 52 MiB de memoria PHP máxima.

### Volumen: aprobado

Informe: `back/storage/app/validacion-pendientes-20261116-212213/informe.json`. Ejecución completa entre las 21:22:14 y las 22:37:36 UTC (75 minutos y 22 segundos), con **120.000 registros por origen**. Todas las aserciones de las cinco etapas fueron aprobadas.

| Etapa | Tiempo del worker | Pico PHP | Peticiones | Consultas SQL | Sentencias de escritura | Versiones acumuladas | Observaciones acumuladas |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Inicial | 910,64 s | 196 MiB | 240 | 1.898.943 | 1.128.739 | 240.000 | 240.000 |
| Repetición mensual | 911,38 s | 196 MiB | 240 | 1.970.939 | 720.737 | 240.000 | 480.000 |
| Cambios | 900,94 s | 196 MiB | 240 | 1.970.941 | 720.737 | 242.400 | 720.000 |
| Ausencias | 898,16 s | 196 MiB | 238 | 1.970.441 | 723.131 | 242.400 | 957.600 |
| Reapariciones | 898,79 s | 196 MiB | 240 | 1.975.745 | 723.137 | 242.400 | 1.197.600 |

Resultado final: 240.000 deudas, 240.000 padrones, 120.000 contribuyentes, 24.000 contactos y 2.400 revisiones finalizadas por reaparición. La repetición no creó versiones nuevas; el cambio del 1 % agregó exactamente 2.400. La ausencia conservó los saldos y la reaparición reutilizó versiones.

Las versiones con índices ocuparon 216,30 MiB inicialmente y 218,06 MiB después de los cambios. Las observaciones con índices crecieron de 47,59 a 256,64 MiB. La repetición sin cambios sigue realizando escrituras de consulta, presencia y actualización institucional: reutilizar el JSON no elimina ese trabajo. El throughput observado fue de aproximadamente 264 a 267 registros por segundo, contando ambos orígenes.

### Ajuste operativo derivado de la medición

El contenedor tenía un límite PHP predeterminado de **128 MiB**, inferior al pico medido. La prueba utilizó explícitamente 512 MiB. Se actualizó el comando de `worker-institucional` en `compose.yaml` y `compose.prod.yaml` para usar `php -d memory_limit=512M` y `--memory=256`. Este último es el umbral de reciclado de Laravel entre trabajos, no el límite de memoria de un trabajo en curso; Docker reinicia el worker al salir. Ambos archivos Compose se validaron correctamente.

Para activar el ajuste en desarrollo, con las importaciones detenidas:

```powershell
docker compose up -d --force-recreate worker-institucional
```

En producción, usar el archivo Compose de ese despliegue. No hay migraciones nuevas. La recreación del worker de la aplicación queda a cargo del despliegue; la validación se realizó exclusivamente con workers independientes en bases de prueba.

### Pruebas automatizadas

Suite completa de backend aprobada: **304 pruebas y 6.838 aserciones**, en 143,58 segundos. Las dos pruebas integrales nuevas se ejecutan en procesos aislados para no acumular sus respuestas HTTP simuladas con la memoria de las otras suites. Formato PHP verificado con Pint.

### Frontend

26 pruebas aprobadas; compilación TypeScript/Vite correcta; lint sin errores y con las siete advertencias preexistentes. La compilación conserva las advertencias existentes sobre el cargador de configuración y el tamaño del bundle.

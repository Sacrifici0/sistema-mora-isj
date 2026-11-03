# Clasificaciones de mora — Iteración 1

## Alcance

Base de configuración para GM-22, GM-23 y GM-24: reglas administrables por
PADTIPO y códigos, y límites por clase. Las siguientes iteraciones incorporan
la API, el motor dinámico y la pestaña de Configuración.

## Modelo

- `clases_deudor` conserva sus IDs, relaciones y campos heredados. Agrega
  `codigo` estable opcional, `modo_codigos` (`incluye` / `excluye`) y `codigos`
  JSONB. Las clases heredadas pueden conservar una regla nula.
- Los códigos se validan como dígitos, se normalizan quitando ceros iniciales,
  se deduplican y se ordenan. PADTIPO se normaliza a mayúsculas sin espacios
  exteriores. La combinación PADTIPO + modo + códigos es única, incluso para
  clases inactivas; corresponde reactivar una regla en vez de duplicarla.
- `configuraciones_mora` tiene una fila por clase y una fila general con
  `clase_deudor_id = NULL`. La unicidad incluye ese NULL en PostgreSQL.
- Se guardan solamente `temprana_hasta` e `inicial_hasta`: temprana comienza
  en cero, inicial comienza al día siguiente y tardía no tiene límite superior.
  Así no se pueden representar huecos ni superposiciones. Ambos límites son
  enteros no negativos, y el segundo debe superar al primero.
- La ausencia de perfil específico permite usar el general en el futuro motor.
  El seeder crea perfiles independientes para las seis clases actuales.

## Compatibilidad con acciones y Cartera

`rangos_mora` y `configuracion_accion_mora` mantienen sus IDs y referencias.
No se insertan rangos por clase allí: el motor actual seleccionaría uno sin
conocer su ámbito. Los perfiles nuevos describen los límites; el `nivel`
1/2/3 identifica los segmentos lógicos temprana/inicial/tardía.

La integración posterior debe resolver las acciones por segmento lógico y
clase, no por coincidencia del nombre ni el primer rango disponible. También
debe adaptar filtros y totales a múltiples clases sin duplicar el saldo.

Esta entrega no conecta los perfiles nuevos con las consultas actuales.
El perfil nuevo usa **0–90, 91–364, desde 365**; los rangos heredados siguen
siendo los que consulta el motor anterior hasta la iteración 3. No se cambian
configuraciones existentes ni saldos desde esta migración o este seeder.

El historial de mora no recibe nuevas transiciones. Su revisión de interfaz
corresponde a la integración posterior.

## Carga inicial

```sh
docker compose exec api php artisan migrate
docker compose exec api php artisan db:seed --class=ClasificacionesMoraSeeder
```

El seeder también está incluido en `DatabaseSeeder`. Puede repetirse: conserva
reglas, nombres, estados y límites editados. Usa una transacción y un lock para
serializar cargas simultáneas. Carga CIU, CIR, Ley 12.700, Concesiones, Piscina
Fraternidad y Hogar estudiantil; CNV sigue pendiente de contrato institucional.

## Verificación

`ConfiguracionMoraTest` cubre carga repetible, conservación de ediciones y
relaciones, nuevas clases, normalización, duplicados, límites inválidos y
restricciones de base. La regresión de Cartera y acciones debe seguir pasando.

```sh
docker compose exec -T api php artisan test --filter="ConfiguracionMoraTest|ClasificacionDeudorTest|MoraActualTest|TiposAccionTest"
```

Verificación de esta entrega: **32 pruebas y 230 aserciones aprobadas**, incluyendo
también `HistorialMoraServiceTest`. Pint aprobó los modelos, la migración, el seeder
nuevo y sus pruebas. Migración aplicada y carga inicial ejecutada en el entorno
local de desarrollo.

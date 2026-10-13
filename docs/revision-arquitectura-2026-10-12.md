# Revision de arquitectura

**Sistema de Gestion de Morosidad — Intendencia de San Jose**
**Fecha:** 12/10/2026 · **Commit revisado:** `5a245da` · **Tamanio:** 3.328 lineas entre `back/app` y `front/src`

## 1. Por que se hizo

El Sprint 1 cerro y sobre el codigo actual van a caer seis sprints de funcionalidad: endpoints
de contribuyentes y padrones, detalle de deuda, clasificacion de mora, CRUD de tipos de accion,
ejecucion de gestiones, trazabilidad, auditoria, notificaciones, ingesta real de la API
institucional y permisos finos.

El argumento de oportunidad es el tamanio: con 3.328 lineas el reacomodo es abarcable, y no lo
va a ser en noviembre. El argumento de urgencia es que **solo hay dos funcionalidades construidas
y estan hechas distinto**: `features/cartera/` usa subcarpetas `api/`, `types/` y `components/`,
mientras que `features/sincronizacion/` es un archivo unico con los tipos adentro. La tercera
pantalla va a copiar una de las dos, y la mas facil de copiar es la peor.

## 2. Metodo y vocabulario

La revision se hizo con la skill `improve-codebase-architecture`, que busca **oportunidades de
profundizacion**: convertir modulos superficiales en profundos. El vocabulario es deliberado y
se usa con sentido exacto:

| Termino | Significado |
| --- | --- |
| Modulo | Cualquier cosa con interfaz e implementacion: una funcion, una clase, un paquete. |
| Interfaz | Todo lo que un llamador debe saber para usarlo bien: la firma, pero tambien invariantes, modos de error y configuracion requerida. |
| Profundidad | Cuanto comportamiento se obtiene por unidad de interfaz que hay que aprender. Un modulo es **profundo** si esconde mucho detras de poco, y **superficial** si su interfaz es casi tan compleja como su implementacion. |
| Costura | El lugar donde se puede alterar el comportamiento sin editar ahi mismo. Donde vive la interfaz. |
| Adaptador | Algo concreto que satisface una interfaz en una costura. |
| Apalancamiento | Lo que ganan los llamadores con la profundidad. |
| Localidad | Lo que ganan los que mantienen: el cambio se concentra en un lugar. |

Criterios de admision aplicados a cada candidato:

- **Test de borrado**: si se borra el modulo, la complejidad se concentra de nuevo en N llamadores,
  o simplemente se muda de lugar. Solo el primer caso justifica el modulo.
- **Un adaptador es una costura hipotetica; dos son una costura real.** No se introduce una costura
  si nada varia a traves de ella.
- Cada candidato se clasifica como **Fuerte**, **Vale explorar** o **Especulativo**. Los
  especulativos se documentan, no se construyen.

Las decisiones `ARQ-01` a `ARQ-05` de [arquitectura.md](modelado/arquitectura.md) son de
infraestructura y ninguna restringe la forma de los modulos de aplicacion, asi que esta revision
no las reabre.

## 3. Candidatos

| # | Candidato | Fuerza | Decision del 12/10 |
| --- | --- | --- | --- |
| A | Filtro de cartera como costura real | Fuerte | Despues del Sprint 2 |
| B | Estados del dominio como modulo | Fuerte | Despues del Sprint 2 |
| C | Una sola costura de salida de la API | Fuerte | Despues del Sprint 2 |
| D | Profundizar la superficie de prueba | Fuerte | **Hecho el 12/10** |
| E | Manejo de errores como modulo | Fuerte | Despues del Sprint 2 |
| F | Contrato tipado que hoy no verifica nada | Fuerte | **Hecho el 12/10** |
| G | Bloques de pantalla que ya se duplican | Fuerte | Despues del Sprint 2 |
| H | Profundizar el cliente HTTP | Fuerte | Despues del Sprint 2 |
| I | El permiso como dato de la navegacion | Fuerte | Despues del Sprint 2 |
| J | Clave natural de `deudas` | Vale explorar | **Resuelto el 12/10** |
| K | Indices de claves foraneas | Vale explorar | Ya es la tarea GM-12 |
| L | Clasificacion de mora | Vale explorar | Con su sprint |
| M | Eventos, jobs y policies | Especulativo | No construir |

### A · El filtro de cartera como costura real

`app/Services/Cartera/CarteraService.php:106-163`

Los 9 filtros de cartera estan en un metodo **privado** que ya tiene dos consumidores internos
(`listar` en `:27`, `resumen` en `:57`). Tres sprints mas lo necesitan desde afuera: detalle de
deuda, exportacion y gestiones por segmento. Cada uno va a copiar el bloque o ensanchar
`CarteraService` con metodos que no son de cartera.

Ademas el modulo declara recibir `array $filtros` pero lee el request global en `:52`
(`->appends(request()->query())`), asi que **no se puede llamar desde un job ni desde un comando**,
que es justo lo que la sincronizacion va a querer hacer.

### B · Los estados del dominio como modulo

13 archivos · `CarteraService.php:17,141,146` · `DatabaseSeeder.php` · las 7 migraciones

38 literales de estado sueltos, `'activo'` solo 27 veces. Dos convenciones de mayusculas
conviviendo: `facturas.estado` tiene default `'PENDIENTE'` y `deudas.estado` default `'vigente'`.
Ese default **no lo escribe nadie**: tanto el seeder (`:242`) como la prueba (`CarteraTest:36`)
escriben `'vencida'`.

Las reglas del dominio existen como texto repetido: "contacto vigente" son 3 literales
`where('estado','activo')`, "convenio vigente" otros 3. Y `CarteraIndexRequest.php:21` acepta
`'estado' => 'nullable|string|max:40'`, asi que **un typo en el filtro devuelve lista vacia en vez
de 422**.

Los enums nativos de PHP 8.1 resuelven esto sin agregar dependencias.

### C · Una sola costura de salida de la API

`Http/Resources/CarteraResource.php` · `CarteraController.php:31` · `SincronizacionController.php:74-90` · `AuthController.php:57-69`

```mermaid
flowchart TD
  L["GET /cartera"] --> R["CarteraResource"]
  S["GET /cartera/resumen"] --> A1["array a mano"]
  D["GET /cartera/{deuda}"] --> E["modelo Eloquent crudo"]
  Z["GET /sincronizacion/estado"] --> A2["fila privada"]
  M["GET /me"] --> A3["perfil privado"]
  classDef leak stroke:#dc2626,stroke-width:2px,fill:#fef2f2;
  class E,A1,A2,A3 leak
```

**1 de 7 endpoints usa un Resource.** Consecuencia medible: `importe_vencido` sale como numero en
`/cartera` y `/cartera/resumen`, y como string `"10000.00"` en `/cartera/{deuda}`, porque ese
ultimo devuelve el modelo Eloquent crudo con 10 relaciones cargadas. El frontend lo tipa `number`
y hoy no se rompe solo porque nadie consume ese endpoint todavia.

Ya existen dos adaptadores escritos a mano (`SincronizacionController::fila()` y
`AuthController::perfil()`), asi que la costura es real, no hipotetica.

Decidir de paso: el eje `rango_mora` se expone como `segmento` en la salida
(`CarteraResource.php:30`) pero el filtro de entrada se llama `rango_mora_id` y el resumen tambien.
Dos nombres para un concepto del dominio, en la misma respuesta.

### D · Profundizar la superficie de prueba

`database/factories/UserFactory.php` · `tests/Feature/CarteraTest.php:17-42`

**Una factory para 22 modelos.** Solo `User` tiene el trait `HasFactory`, y esa factory es la del
esqueleto de Laravel: ni siquiera define `estado`, que es la columna que `AuthController.php:28`
consulta para rechazar usuarios inactivos.

Consecuencia directa: `CarteraTest::cargarCartera()` son 26 lineas de setup manual, duplicadas
conceptualmente con `DatabaseSeeder.php:198-304`. Para probar el endpoint de gestiones del Sprint 5
hay que crear a mano 8 entidades con unos 25 campos literales.

El principio que aplica es **la interfaz es la superficie de prueba**: hoy la unica superficie
disponible es HTTP contra Postgres, porque no hay objetos de dominio que probar en aislamiento ni
`CarteraService` es instanciable sin un request vivo.

### E · El manejo de errores como modulo

`bootstrap/app.php:18-20` · `SincronizacionController.php:48-71` · `ProbarApiInstitucional.php:25-32`

El `withExceptions` esta vacio. `GET /api/cartera/999` devuelve
`"No query results for model [App\Models\Deuda] 999."`, y el cliente HTTP del frontend lee esa
misma clave y la muestra: mensaje en ingles con el nombre completo de la clase, directo a la
pantalla de una intendencia.

El mapeo tipo de excepcion → codigo HTTP vive duplicado en el controlador y en el comando. Y lo
que no esta contemplado se fuga: ver el bug 2 de la seccion 5.

### F · El contrato tipado que hoy no verifica nada

`front/tsconfig.app.json`

No declara `strict` ni `strictNullChecks` ni `noImplicitAny`. Verificado con
`npx tsc -p tsconfig.app.json --showConfig`. Lo que si hay es cosmetico: `noUnusedLocals`,
`noUnusedParameters`, `noFallthroughCasesInSwitch`.

Entonces todos los `| null` escritos en `features/cartera/types/cartera.ts` **son decorativos**.
El backend devuelve `'cm' => $this->padron->cm ?? null` y el frontend lo tipa `cm: string`. La
prueba de que alguien ya lo intuia esta en `TablaCartera.tsx:82`: un `fila.pad_tipo ?? SIN_DATO`
aplicado sobre un tipo declarado no-nullable.

Es la base sobre la que se van a escribir ocho pantallas mas.

### G · Los bloques de pantalla que ya se duplican

`features/cartera/components/TablaCartera.tsx` · `features/sincronizacion/SincronizacionPage.tsx`

Siete bloques identicos entre las dos unicas pantallas con tabla: contenedor con scroll, fila
sticky de cabecera, clases del `th`, filas de skeleton, estado vacio, el array `COLUMNAS` y el
badge por categoria via `Record<K, string>`.

El cartel de error existe **tres veces en dos variantes** (`CarteraPage.tsx:91`,
`LoginPage.tsx:135`, `SincronizacionPage.tsx:91`), y la de sincronizacion no lleva `role="alert"`.

Dato adicional: `components/ui/table.tsx` y `badge.tsx` estan instalados y **ninguna pantalla los
usa**. Puede ser deliberado, porque la densidad del diseno no entra en los defaults de shadcn,
pero no esta documentado en ningun lado.

### H · Profundizar el cliente HTTP

`shared/api/http.ts:57-61` · `shared/auth/AuthContext.tsx:27-33`

Solo expone `get` y `post`. Los Sprints 3 y 7 son CRUD, asi que faltan `put`, `patch` y `delete`.

No hay manejo global del 401: `AuthContext` consulta `/me` una sola vez al montar, de modo que si
la sesion vence durante el uso, queda el cartel rojo para siempre y nunca vuelve al login.

`ApiError` ya tipa correctamente el 422 de Laravel con su mapa `errors`, y **el unico consumidor es
el login**: `useCartera.ts:33` y `SincronizacionPage.tsx:33` hacen `e instanceof Error ? e.message`
y descartan `.errors` y `.status`. La pieza esta escrita y sin usar.

### I · El permiso como dato de la navegacion

`app/layout/navegacion.ts:16-21` · `app/App.tsx:42-45` · `shared/auth/AuthContext.tsx:50`

`puede()` esta implementado y se usa **en un unico lugar de 2.035 lineas**. `ItemNav` no tiene campo
de permiso, asi que los 11 items se dibujan sin filtrar. Las rutas se protegen por sesion, no por
permiso.

Esto no es hipotetico: el seeder no le da `ver_sincronizacion` a ANALISTA, NOTIFICADOR ni APROBADOR,
asi que **tres de los cuatro roles sembrados** ven el icono de Sincronizacion, hacen clic, y
reciben *"This action is unauthorized"* en ingles sobre una tabla vacia que dice "Todavia no se
registraron sincronizaciones". Parece una pantalla rota, no una denegacion.

El backend si esta correctamente cerrado con `can:`, asi que esto es presentacion, no seguridad.

### J · Clave natural de `deudas`

`database/migrations/2026_10_06_160001_create_cartera_tables.php:60-74`

No hay `unique` sobre ninguna combinacion de `padron_id` / `tributo_id` / `fuente_id`. `Deuda` es
el agregado que la API institucional va a refrescar, y hoy nada impide dos filas para el mismo
padron y tributo. `facturas` si tiene su `unique(deuda_id, numero_factura)`.

Sin esa restriccion, la ingesta de GM-14 y GM-15 resuelve la deduplicacion con logica en PHP en vez
de con una restriccion de la base. **Hay que decidir la clave antes de escribir la ingesta.**

### K · Indices de claves foraneas

Postgres **no crea indice para la columna referenciante** cuando se declara
`foreignId(...)->constrained(...)`, a diferencia de MySQL. Faltan en `deudas.rango_mora_id`,
`tributo_id`, `fuente_id` y `padron_id`, y en `convenios.contribuyente_id`: justo los filtros de la
pantalla de cartera y el join del resumen por segmento.

Con las 60 filas del seeder es invisible. Con la cartera real de una intendencia, el resumen por
segmento es un *seq scan*.

**Esto ya es la tarea GM-12** ("Relaciones contribuyente → padron → deuda + indices"). No necesita
un refactor aparte: necesita que quien la tome sepa este detalle de Postgres.

### L · Clasificacion de mora

`database/seeders/DatabaseSeeder.php:228-233`

La regla "que rango de mora corresponde a N dias" ya existe, y su unico hogar es un seeder de demo,
resuelta con un `first()` sobre rangos que el esquema permite solapar: `rangos_mora` no tiene
restriccion de no-solapamiento ni unique sobre `(tributo_id, nivel, version)`. La columna `version`
existe y no hay logica de versionado en ninguna parte.

`RangoMora` no tiene ni un scope ni un metodo que exprese la regla. El sprint de clasificacion la va
a reimplementar.

### M · Eventos, jobs y policies — especulativo, no construir

Reverb esta instalado, configurado y activado por defecto (`BROADCAST_CONNECTION=reverb`), y
**no hay un solo evento**: `app/Events/` tiene solo `.gitkeep` y el frontend no tiene `laravel-echo`
ni `pusher-js` instalados. Las colas estan configuradas con driver `database` y `app/Jobs/` esta
vacio. `app/Policies/` tambien.

Es tentador construir las tres costuras ahora, y la respuesta es no: **nada varia todavia a traves
de ellas**. Una costura con un solo adaptador es hipotetica. Se construyen cuando llegue el sprint
que las necesite — notificaciones para los eventos, ingesta para los jobs, permisos finos para las
policies.

Queda registrado aca para que una revision futura no lo vuelva a proponer sin este contexto.

## 4. Decision tomada el 12/10

El Sprint 2 vence el 18/10 y quedan seis tareas abiertas (GM-10 a GM-15). Cuatro se apoyan
directamente sobre lo diagnosticado:

- **GM-10** (pantalla de cartera, incluye *detalle*) consume `GET /cartera/{deuda}`, que es el
  endpoint sin contrato del candidato C.
- **GM-11** (endpoints de contribuyentes y padrones) va a duplicar el bloque `filtrar()` del
  candidato A.
- **GM-13** (pantalla de sincronizacion) seria la cuarta pantalla eligiendo entre dos convenciones,
  candidato G. Verificar ademas si conserva alcance, porque se solapa con lo entregado en GM-4.
- **GM-14 y GM-15** (ingesta y persistencia) necesitan la clave natural del candidato J.

Por eso **no se difiere todo al cierre del sprint**: hacerlo significaria escribir seis tareas sobre
el cimiento viejo y despues refactorizar mas superficie de la que hay hoy. Pero tampoco entra todo
ahora, porque eso consumiria la capacidad del sprint.

**Se hace ahora**, porque se paga dentro del propio Sprint 2:

1. **D**, las factories: GM-11, GM-14 y GM-15 necesitan pruebas y hoy cada archivo arranca con 26
   lineas de setup a mano.
2. **F**, `strict` en TypeScript: son tres lineas, y GM-10 y GM-13 son dos pantallas nuevas que de
   otro modo se escriben sin verificacion de nulos.
3. **La decision de J**, no su implementacion: definir la clave natural antes de que se escriba la
   ingesta.

**Se difiere a la planificacion posterior al sprint:** A, B, C, E, G, H, I.

### Resultado de lo ejecutado el 12/10

**F — `strict` encendido.** `tsconfig.app.json` suma `strict` y `noUncheckedIndexedAccess`. Destapo
un unico error y era real: `iniciales()` en `AppLayout.tsx` indexaba `partes[0][0]` sobre un nombre
que podia ser solo espacios. Corregido.

Precision importante: `strict` **no detecta por si solo la divergencia con el backend**, porque los
tipos se afirman en `api.get<T>()` y TypeScript confia en lo declarado. Lo que si garantiza es que
los nulos declarados se manejen. Atrapar la divergencia real requeriria validacion en runtime en el
borde del fetch, lo que significa una dependencia nueva: queda anotado, no se construyo.

**D — 13 factories** (antes habia 1), con estados nombrados por el dominio: `Deuda::factory()->vencida(400, 12345)`,
`RangoMora::factory()->tardia()`, `Contacto::factory()->principal()`, `Convenio::factory()->incumplido()`.
El setup de `CarteraTest` paso de 26 lineas a 3, y con eso se escribio la cobertura que antes era
demasiado cara: `tiene_contacto` y `tiene_convenio` (el falso negativo silencioso de la seccion C),
las dos ramas del filtro `con_contacto`, y `ultima_gestion`. La suite paso de 12 pruebas y 36
aserciones a **15 y 48**; `CarteraTest` de 3 a 7.

Quedaron sin factory, por no tener ningun consumidor todavia: `HistorialMora`, `RevisionAccion`,
`ConfiguracionAccionMora`, `PagoInformado` y `Auditoria`.

**J — resuelto.** Al revisar el contrato en detalle, la decision resulto ser de dominio y no de
esquema: `facturas/pendientes` devuelve **una fila por padron**, con `TRIBUTOS_DEUDA` como texto
separado por comas y un unico `IMPORTE_DEUDA`, mientras que `deudas.tributo_id` era NOT NULL. Con
el contrato actual la ingesta no podia insertar una deuda sin inventar un tributo.

Se adopto modelar el grano que entrega la fuente: `tributo_id` pasa a opcional y la clave natural es
`UNIQUE NULLS NOT DISTINCT (padron_id, fuente_id)`, migracion
`2026_10_12_120000_clave_natural_de_deudas`. El `NULLS NOT DISTINCT` es necesario porque, sin el,
Postgres trata cada NULL como distinto y las deudas de carga local podrian duplicarse. Registrado en
el registro de pendientes bajo DOM-06 y DOM-07.

Consecuencia funcional a comunicar: **la deuda sincronizada no va a aparecer en el filtro por tributo
de la pantalla de cartera** hasta que se amplie el contrato (INT-08) o se acuerde otra regla de
atribucion con el cliente.

Hallazgo adicional sin resolver: nuestro esquema declara `padrones.cm` como `unique()`, y la
documentacion de la API advierte que **no esta garantizado que `CM` sea unico por respuesta**, ni se
sabe si GeoPagos y GeoPat comparten espacio de identificadores. Es un supuesto a verificar antes de
GM-14.

**No se construye:** M.

Los bugs de la seccion 5 se tratan aparte, sin esperar ninguna ventana de refactor.

## 5. Bugs encontrados de paso

No son arquitectura y no deberian entrar en el refactor.

1. **Filtro booleano roto, visible para el usuario.** `front/src/features/cartera/api/cartera.ts:15`
   descarta los `false` antes de serializar, de modo que los chips CONTACTO y CONVENIO en su tercer
   estado se pintan como activos (`aria-pressed`) y no filtran nada. El backend si soporta el caso
   con `whereDoesntHave` (`CarteraService.php:138-160`). El filtro existe en los dos extremos y el
   serializador lo corta en el medio. Afecta a GM-10.
2. **`ConnectionException` se fuga** de los dos `catch` de `SincronizacionController`. Un timeout del
   lado institucional no es `RequestException`, asi que cae al handler vacio: devuelve 500 con traza
   en vez del 502/503 disenado, **y no registra la fila de `Sincronizacion`**. Es el camino de error
   mas probable de una integracion con una API institucional lenta.
3. **`/api/health` siempre devuelve 200**, incluso con la base caida: el fallo va dentro del cuerpo
   junto a `"status":"ok"`. Y expone `$e->getMessage()` de PDO **sin autenticacion**, que
   tipicamente incluye host, puerto, base y usuario. Es lo mas parecido a una filtracion de
   informacion que hay en la API, y contrasta con el cuidado explicito de `ClienteInstitucional`
   por no filtrar cuerpos de error.
4. **`/api/login` sin rate limiting.** `bootstrap/app.php` no llama `throttleApi()` y Laravel 12 no
   lo trae por defecto en el grupo `api`. Fuerza bruta sin limite contra cuentas de funcionarios.
5. **`pagos_informados` sin clave primaria ni timestamps** (`..._160005_...:29-39`), pero
   `App\Models\PagoInformado` asume ambos. El primer `create()` va a fallar.
6. **El `{mensaje}` de logout es inalcanzable** para el frontend, que lee `message`
   (`AuthController.php:48` contra `shared/api/http.ts`).

## 6. Que queda sin resolver

- La matriz recurso/accion/rol sigue sin validar (`USR-01`), y la asignacion actual contradice los
  casos de uso: `exportar` esta solo en ADMINISTRADOR aunque "Exportar cartera" es del ANALISTA.
- Seis tablas y siete modelos no tienen ningun uso real todavia (`auditorias`, `historial_mora`,
  `revisiones_accion`, `configuracion_accion_mora`, `pagos_informados`, `clases_deudor`,
  `convenio_factura`). El esquema se adelanto a los sprints a proposito; el primer sprint que las
  toque va a encontrar los defectos de J, L y el bug 5.
- `deudas.clase_deudor_id` nunca se escribe pero `CarteraService::ficha()` lo carga: siempre `null`.
- No existe `GLOSSARY.md`. El vocabulario del dominio vive en
  [modelo-dominio.md](modelado/modelo-dominio.md) y no hay un lugar donde los nombres del dominio
  nombren costuras del codigo.

# Modelo de dominio

**Sistema de Gestion de Morosidad — Intendencia de San Jose de Mayo**

Modelo de entidades, atributos y relaciones del sistema. Es una base de diseño
para el esquema relacional de PostgreSQL (ver [arquitectura.md](arquitectura.md));
las relaciones y reglas sujetas a verificacion no son un esquema definitivo aprobado.

Este archivo es la **exportacion en texto** del diagrama de clases contenido en
`uml.drawio.xml` (bloque PlantUML). El diagrama sigue siendo la fuente editable; este
archivo existe para que el modelo sea legible y diffeable fuera de draw.io.

## Estado de validacion y dependencias

**Revision documental: 02/10/2026.** El bloque PlantUML conserva el diseño existente.
Sus supuestos se siguen en el [registro central](../definiciones-pendientes.md).
Antes de convertirlos en migraciones, resolver o adoptar explicitamente un criterio
para los puntos «Base» afectados. Las propuestas del registro tampoco estan adoptadas
por su sola inclusion en la documentacion.

| Parte del modelo | Supuesto o limite que debe verificarse | IDs del registro |
| --- | --- | --- |
| Contribuyente, Padron y Deuda | Identidad, titularidad, cardinalidades y unidad de gestion; origen + CM aun requiere validacion. | DOM-01 a DOM-05 |
| Tributo, ClaseDeudor y Fuente | Una clase/tributo por deuda no resuelve por si sola la respuesta agregada multitributo ni la relacion entre origenes. | DOM-06, DOM-07 |
| Factura y PagoInformado | La API actual no entrega facturas individuales ni relacion cobro–factura; posicionSecuencia no tiene criterio confirmado. | PAG-01 a PAG-04, INT-08 |
| RangoMora e HistorialMora | Configuracion por tributo en el diagrama frente a rangos comunes iniciales de la politica; unidad, fecha base y limites abiertos. | MOR-01 a MOR-04 |
| Convenio y ConvenioFactura | Relacion con facturas y contribuyente, cardinalidades, estados y restauracion pendientes; CONVENIO=SI no implica cumplimiento. | CNV-01 a CNV-04 |
| Contacto | Principal global/por canal, representacion de terceros, procedencias multiples, versiones y validez sin cerrar. | CON-01 a CON-05, INT-06 |
| TipoAccion, Canal, ConfiguracionAccionMora y Accion | Canal obligatorio y usuario humano por accion no cubren necesariamente actuaciones sin canal o ejecuciones automaticas. Faltan reglas de estados, destinatario historico, intentos y evidencias. | GES-01 a GES-04, MOR-05, SEG-01, SEG-03 |
| RevisionAccion, Usuario, Rol y Permiso | Multirrol y matriz editable implementados con administración protegida; autenticación local por Sanctum y ciclo de cuentas descritos en arquitectura. Persisten definiciones institucionales de revisión, alcance de permisos e identidad. | USR-01 a USR-03 |
| Sincronizacion y Auditoria | Referencias externas, errores por registro, snapshots, correlacion, retencion e integridad necesitan diseño detallado. | INT-02 a INT-07, SEG-01, SEG-02 |
| Capacidades no representadas completamente | Adjuntos, estados de entrega, avisos internos y actuaciones requieren evaluar ampliaciones segun el incremento. | SEG-03, NOT-01, OPS-04, LEG-01 a LEG-04, DOC-02 |

Al adoptar un cambio, actualizar `uml.drawio.xml` y su exportacion en conjunto,
referenciando la resolucion del registro. La nota del diagrama que dice que facturas
anteriores «pueden» considerarse pagadas no vuelve opcional la regla confirmada en
la minuta: sigue pendiente como aplicarla con datos suficientes (`PAG-01`).

## Enumeraciones y roles

Extraidas de las notas del diagrama; se adelantan aca porque son las que mas se citan.

| Enumeracion | Valores |
| :--- | :--- |
| Roles de usuario | ADMINISTRADOR, NOTIFICADOR, APROBADOR, ANALISTA |
| Fuentes de datos | SUCIVE, Intendencia, App Padrones, App Tributaria, Terceros, API institucional |
| Canales de contacto | SMS, WhatsApp, Email, Carta, Llamada |
| Estados de revision de una accion | VALIDADA, OBSERVADA |
| Estados de factura | PENDIENTE, VENCIDA, PAGADA, CONVENIO, ANULADA |

No existe una entidad `Deudor`: se considera deudor a un contribuyente a partir de una
deuda vencida, y su clasificacion sale del PADTIPO del padron y del tributo.

## Diagrama de clases

```plantuml
@startuml

title MODELO DE DOMINIO - GESTIÓN DE MOROSIDAD Y COBRANZA
subtitle Intendencia de San José - UML de entidades, atributos y relaciones

left to right direction

skinparam classAttributeIconSize 0
skinparam shadowing false
skinparam linetype ortho

' ============================================================
' 1. NÚCLEO DE CARTERA
' ============================================================

class Contribuyente {
    +id : Long <<PK>>
    +codigoContribuyente : String
    +nombre : String
    +tipoPersona : String
    +documento : String
    +estado : String
    +fechaAlta : DateTime
    +fechaActualizacion : DateTime
}

class Padron {
    +id : Long <<PK>>
    +cm : String
    +contribuyenteId : Long <<FK>>
    +padTipo : String
    +estado : String
    +fechaAlta : DateTime
    +fechaActualizacion : DateTime
}

class Tributo {
    +id : Long <<PK>>
    +codigo : String
    +nombre : String
    +descripcion : String
    +estado : String
}

class ClaseDeudor {
    +id : Long <<PK>>
    +nombre : String
    +padTipo : String
    +tributoId : Long <<FK>>
    +descripcion : String
    +estado : String
}

class Fuente {
    +id : Long <<PK>>
    +nombre : String
    +tipo : String
    +descripcion : String
    +estado : String
}

class Deuda {
    +id : Long <<PK>>
    +padronId : Long <<FK>>
    +tributoId : Long <<FK>>
    +fuenteId : Long <<FK>>
    +claseDeudorId : Long <<FK>>
    +estado : String
    +importeTotal : Decimal
    +importeVencido : Decimal
    +fechaPrimeraVencida : Date
    +diasMora : Integer
    +rangoMoraId : Long <<FK>>
    +fechaAlta : DateTime
    +fechaActualizacion : DateTime
}

class Factura {
    +id : Long <<PK>>
    +deudaId : Long <<FK>>
    +numeroFactura : String
    +fechaEmision : Date
    +fechaVencimiento : Date
    +importe : Decimal
    +saldo : Decimal
    +estado : String
    +posicionSecuencia : Integer
    +fechaPago : Date
}

' ============================================================
' 2. CONTACTOS
' ============================================================

class Contacto {
    +id : Long <<PK>>
    +contribuyenteId : Long <<FK>>
    +fuenteId : Long <<FK>>
    +tipo : String
    +valor : String
    +principal : Boolean
    +estado : String
    +perteneceATercero : Boolean
    +titularDescripcion : String
    +fechaObtencion : Date
    +fechaBaja : Date
    +motivoBaja : String
}

' ============================================================
' 3. MORA Y CLASIFICACIÓN
' ============================================================

class RangoMora {
    +id : Long <<PK>>
    +tributoId : Long <<FK>>
    +nombre : String
    +diaDesde : Integer
    +diaHasta : Integer
    +nivel : Integer
    +observacion : String
    +activo : Boolean
    +version : Integer
    +fechaDesde : Date
    +fechaHasta : Date
}

class HistorialMora {
    +id : Long <<PK>>
    +deudaId : Long <<FK>>
    +rangoMoraId : Long <<FK>>
    +fechaDesde : DateTime
    +fechaHasta : DateTime
    +diasMora : Integer
    +motivo : String
}

' ============================================================
' 4. GESTIÓN DE COBRANZA
' ============================================================

class TipoAccion {
    +id : Long <<PK>>
    +nombre : String
    +descripcion : String
    +medioAsociado : String
    +estado : String
    +fechaAlta : DateTime
    +fechaActualizacion : DateTime
}

class Canal {
    +id : Long <<PK>>
    +nombre : String
    +descripcion : String
    +activo : Boolean
}

class ConfiguracionAccionMora {
    +id : Long <<PK>>
    +rangoMoraId : Long <<FK>>
    +tipoAccionId : Long <<FK>>
    +canalId : Long <<FK>>
    +habilitado : Boolean
    +fechaDesde : Date
    +fechaHasta : Date
}

class Accion {
    +id : Long <<PK>>
    +deudaId : Long <<FK>>
    +tipoAccionId : Long <<FK>>
    +canalId : Long <<FK>>
    +usuarioId : Long <<FK>>
    +contactoId : Long <<FK>>
    +fechaHora : DateTime
    +resultado : String
    +huboRespuesta : Boolean
    +descripcion : String
    +estado : String
}

class RevisionAccion {
    +id : Long <<PK>>
    +accionId : Long <<FK>>
    +usuarioId : Long <<FK>>
    +fechaHora : DateTime
    +resultado : String
    +observacion : String
}

' ============================================================
' 5. CONVENIOS Y PAGOS
' ============================================================

class Convenio {
    +id : Long <<PK>>
    +codigo : String
    +contribuyenteId : Long <<FK>>
    +estado : String
    +fechaInicio : Date
    +fechaFin : Date
    +fechaIncumplimiento : Date
    +observacion : String
}

class ConvenioFactura {
    +convenioId : Long <<PK,FK>>
    +facturaId : Long <<PK,FK>>
}

class PagoInformado {
    +id : Long <<PK>>
    +facturaId : Long <<FK>>
    +fuenteId : Long <<FK>>
    +fechaPago : DateTime
    +importe : Decimal
    +tipo : String
    +referenciaExterna : String
    +fechaInformado : DateTime
    +estado : String
}

' ============================================================
' 6. USUARIOS, ROLES Y PERMISOS
' ============================================================

class Usuario {
    +id : Long <<PK>>
    +nombre : String
    +email : String
    +estado : String
    +fechaAlta : DateTime
    +ultimoAcceso : DateTime
}

class Rol {
    +id : Long <<PK>>
    +nombre : String
    +descripcion : String
}

class Permiso {
    +id : Long <<PK>>
    +nombre : String
    +descripcion : String
}

class UsuarioRol {
    +usuarioId : Long <<PK,FK>>
    +rolId : Long <<PK,FK>>
}

class RolPermiso {
    +rolId : Long <<PK,FK>>
    +permisoId : Long <<PK,FK>>
}

' ============================================================
' 7. INTEGRACIÓN Y SINCRONIZACIÓN
' ============================================================

class Sincronizacion {
    +id : Long <<PK>>
    +fuenteId : Long <<FK>>
    +fechaInicio : DateTime
    +fechaFin : DateTime
    +estado : String
    +cantidadRegistros : Integer
    +cantidadErrores : Integer
    +endpoint : String
    +detalleError : String
}

' ============================================================
' 8. AUDITORÍA
' ============================================================

class Auditoria {
    +id : Long <<PK>>
    +usuarioId : Long <<FK>>
    +fechaHora : DateTime
    +tipoOperacion : String
    +entidad : String
    +entidadId : Long
    +accion : String
    +valoresAntes : Text
    +valoresDespues : Text
    +fuente : String
    +ip : String
}

' ============================================================
' RELACIONES - CARTERA
' ============================================================

Contribuyente "1" -- "0..*" Padron : posee
Padron "1" -- "0..*" Deuda : tiene
Tributo "1" -- "0..*" Deuda : corresponde
Fuente "1" -- "0..*" Deuda : proviene de
ClaseDeudor "1" -- "0..*" Deuda : clasifica
Deuda "1" -- "1..*" Factura : agrupa

' ============================================================
' RELACIONES - CONTACTOS
' ============================================================

Contribuyente "1" -- "0..*" Contacto : tiene
Fuente "1" -- "0..*" Contacto : procedencia

' ============================================================
' RELACIONES - MORA
' ============================================================

Tributo "1" -- "0..*" RangoMora : configura
RangoMora "1" -- "0..*" Deuda : clasifica
Deuda "1" -- "0..*" HistorialMora : registra
RangoMora "1" -- "0..*" HistorialMora : corresponde

' ============================================================
' RELACIONES - ACCIONES
' ============================================================

RangoMora "1" -- "0..*" ConfiguracionAccionMora : define
TipoAccion "1" -- "0..*" ConfiguracionAccionMora : habilita
Canal "1" -- "0..*" ConfiguracionAccionMora : utiliza

Deuda "1" -- "0..*" Accion : recibe
TipoAccion "1" -- "0..*" Accion : tipo
Canal "1" -- "0..*" Accion : canal
Usuario "1" -- "0..*" Accion : registra
Contacto "0..1" -- "0..*" Accion : contacto utilizado

Accion "1" -- "0..*" RevisionAccion : es revisada
Usuario "1" -- "0..*" RevisionAccion : realiza

' ============================================================
' RELACIONES - CONVENIOS Y PAGOS
' ============================================================

Contribuyente "1" -- "0..*" Convenio : celebra

Convenio "1" -- "0..*" ConvenioFactura : incluye
Factura "1" -- "0..*" ConvenioFactura : incluida en

Factura "1" -- "0..*" PagoInformado : recibe
Fuente "1" -- "0..*" PagoInformado : informa

' ============================================================
' RELACIONES - SEGURIDAD
' ============================================================

Usuario "1" -- "0..*" UsuarioRol : posee
Rol "1" -- "0..*" UsuarioRol : asignado

Rol "1" -- "0..*" RolPermiso : incluye
Permiso "1" -- "0..*" RolPermiso : asignado

' ============================================================
' RELACIONES - INTEGRACIÓN
' ============================================================

Fuente "1" -- "0..*" Sincronizacion : genera

' ============================================================
' RELACIONES - AUDITORÍA
' ============================================================

Usuario "0..1" -- "0..*" Auditoria : ejecuta

' ============================================================
' NOTAS DE NEGOCIO
' ============================================================

note right of Deuda
  Deudor NO se modela como
  entidad independiente.

  Se considera deudor a partir
  de una deuda vencida y su
  clasificación por PADTIPO
  y tributo.
end note

note right of Factura
  Regla de negocio:
  cuando una factura posterior
  de la secuencia se informa
  como pagada, las anteriores
  pueden considerarse pagadas.

  El criterio exacto de orden
  de la secuencia está pendiente
  de definición.
end note

note right of RangoMora
  Los rangos son configurables
  por tributo.

  La cantidad y límites de los
  niveles deben considerarse
  configurables.
end note

note right of Accion
  Cada ejecución de una acción
  constituye un registro
  independiente.

  Una misma acción puede
  repetirse sobre una deuda.
end note

note right of Auditoria
  Debe conservar:
  - qué ocurrió
  - quién lo hizo
  - cuándo ocurrió
  - registro afectado
  - valores antes/después
  - fuente, cuando corresponda
end note

note bottom of ConfiguracionAccionMora
  Separa la CONFIGURACIÓN
  de las acciones permitidas
  de la EJECUCIÓN real de
  las acciones de cobranza.
end note

' ============================================================
' ENUMERACIONES CONCEPTUALES
' ============================================================

note "Roles iniciales:\nADMINISTRADOR\nNOTIFICADOR\nAPROBADOR\nANALISTA" as N1

note "Fuentes posibles:\nSUCIVE\nIntendencia\nApp Padrones\nApp Tributaria\nTerceros\nAPI institucional" as N2

note "Canales posibles:\nSMS\nWhatsApp\nEmail\nCarta\nLlamada" as N3

note "Estados de revisión:\nVALIDADA\nOBSERVADA" as N4

note "Estados de factura:\nPENDIENTE\nVENCIDA\nPAGADA\nCONVENIO\nANULADA" as N5

@enduml
```

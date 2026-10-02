# Relevamiento de Requerimientos

**Sistema de Gestión de Morosidad — Intendencia de San José de Mayo**
*Proyecto Fin de Carrera 2026 · Tecnólogo en Informática*

**Documento preliminar.** Las definiciones posteriores se encuentran en la
[política vigente](politica-gestion-morosidad-2026-09-10.md) y el
[relevamiento consolidado](relevamiento-inicial.md). El seguimiento actual de
preguntas y supuestos se mantiene en el [registro central](../definiciones-pendientes.md),
para evitar volver a relevar decisiones ya confirmadas.

---

## 1. Contexto y Problema

La Intendencia gestiona una cartera amplia de contribuyentes con obligaciones tributarias y no tributarias. Hoy la gestión de morosidad es manual y dispersa: se decide una segmentación, se envía al área de recuperación de adeudos y la acción casi siempre se limita a enviar una notificación. No existe priorización sistemática, ni registro estructurado de gestiones ni medición de resultados.

## 2. Requerimientos Funcionales Identificados

### 2.1 Gestión de Cartera

- Importar / cargar una cartera de contribuyentes con sus datos de contacto y deudas asociadas (proveniente del sistema de recaudación/tributos).
- Actualizar la cartera periódicamente con nueva información del sistema fuente.
- Actualizar datos de contacto de los contribuyentes.

### 2.2 Segmentación y Priorización

- Clasificar las deudas por tipo de deudor y tipo de tributo.
- Segmentar por nivel de atraso / antigüedad de la deuda.
- Priorizar la cartera de gestión según la política de cobranza vigente de la Intendencia (cada segmento tiene una acción definida).
- Re-priorizar automáticamente en tiempo real: cuando se registra el resultado de una gestión (ej. el contribuyente pagó), ese deudor debe salir del listado activo sin necesidad de reprocesar toda la cartera.

### 2.3 Registro y Trazabilidad de Gestiones

- Registrar cada acción de cobranza con: gestor responsable, acción realizada, fecha/hora y resultado obtenido.
- Mantener trazabilidad completa de las notificaciones (requisito legal).
- Permitir al gestor visualizar qué acción debe realizar con cada deudor según la política de cobranza.

### 2.4 Notificaciones

- Enviar notificaciones a los contribuyentes mediante al menos un canal (SMS, WhatsApp, u otro a definir).
- Registrar el envío y estado de cada notificación como parte de la trazabilidad.

### 2.5 Reportería y Análisis

- Generar reportes por tipo de tributo.
- Generar reportes de grandes deudores.
- Proveer herramientas de análisis para evaluar la efectividad de las acciones de cobranza y apoyar la toma de decisiones.

### 2.6 Gestión de Usuarios y Roles

- Administrar usuarios con sus credenciales y roles (al menos: gestor, supervisor/administrador — *a confirmar*).
- Integrar con el sistema de usuarios/perfiles existente de la Intendencia (*alcance a confirmar*).

## 3. Requerimientos No Funcionales Preliminares

- **Trazabilidad legal:** toda notificación y gestión debe quedar registrada de forma auditable.
- **Seguridad:** control de acceso por roles; datos sensibles de contribuyentes.
- **Rendimiento:** la re-priorización de la cartera debe ser ágil para que el gestor pueda obtener un listado actualizado en cualquier momento.
- **Desplegabilidad:** el sistema debe poder instalarse sobre la infraestructura existente de la Intendencia (*a relevar:* on-premise, servidores propios, cloud).

## 4. Preguntas para la Entrevista

### 4.1 Política de Cobranza y Segmentación

1. ¿Cuáles son los segmentos de deudores que define la política? (ej. deuda menor a 30 días, 30-90 días, más de 90 días, etc.)
2. ¿Qué acción concreta corresponde a cada segmento? (carta, llamada, WhatsApp, intimación legal, etc.)
3. ¿Quién podrá modificar la política de cobranza dentro del sistema, o es un parámetro fijo a configurar una vez?
4. ¿La priorización se basa únicamente en antigüedad y tipo de tributo, o hay otros criterios? (ej. monto de deuda, cantidad de cuotas impagas, historial de pagos del contribuyente)

### 4.2 Datos y Cartera

5. ¿En qué formato o vía qué mecanismo se exportan los datos desde el sistema de recaudación? (API, exportación de archivo, acceso directo a BD)
6. ¿Con qué frecuencia se actualizará la cartera? (diaria, semanal, a demanda)
7. ¿Qué datos de contacto existen para cada contribuyente? (teléfono, email, domicilio) ¿Qué tan completos/fiables son?
8. ¿Cuántos contribuyentes tiene aproximadamente la cartera activa de morosidad?

### 4.3 Gestiones y Trazabilidad

9. ¿Qué información mínima debe quedar registrada de cada gestión para cumplir el requisito legal?

### 4.4 Notificaciones

10. ¿Ya tienen contratado un servicio de envío de SMS o WhatsApp Business? ¿O eso también habría que gestionar?
11. ¿Se requiere notificación postal/física además de la digital? ¿Quién la imprime/envía?

### 4.5 Integraciones Técnicas

12. ¿El sistema de recaudación/tributos tiene API disponible o el acceso es directo a base de datos?
13. ¿Qué tecnología/motor de base de datos usa el sistema de tributos?
14. Respecto a SICE (patente de rodados): ¿qué datos específicamente se necesitarían de allí?
15. ¿El sistema de usuarios de la Intendencia tiene alguna API o protocolo estándar (LDAP, AD, OAuth)?

### 4.6 Usuarios y Roles

16. ¿Qué perfiles de usuario necesita el sistema? (gestor de cobranza, supervisor, administrador, ¿otros?)
17. ¿Hay diferencia en los tributos o carteras que puede ver cada gestor? (ej. cada gestor tiene asignada una zona o tipo de tributo)

### 4.7 Reportería

18. ¿Los reportes son para consumo interno en el sistema o deben poder exportarse (Excel, PDF)?
19. ¿Hay reportes específicos que hoy hacen manualmente que sería prioritario automatizar?

### 4.8 Infraestructura y Despliegue

20. ¿Cuál es la infraestructura disponible para el despliegue? (servidores on-premise, nube, ¿qué SO?)
21. ¿Quién se encargará del mantenimiento del sistema una vez entregado?
22. ¿Tienen preferencia o restricción sobre el stack tecnológico? (lenguaje, framework, motor de BD)

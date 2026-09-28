# sistema-mora-isj

Sistema de Gestion de Morosidad para la Intendencia de San Jose, desarrollado en el marco del Proyecto Fin de Carrera 2026 de Tecnologo en Informatica.

## Documentacion

Entregable: [Informe de Fase I y Fase II](docs/informe.pdf) ([fuente LaTeX](docs/informe.tex)).
Se genera con la herramienta de documentacion con LLM local a partir de los documentos de
`docs/`; no se edita a mano.

### Fuentes (insumo del cliente y relevamiento)

- [Politica de gestion de la morosidad (fuente funcional autoritativa)](docs/fuentes/politica-gestion-morosidad-2026-09-10.md)
- [Relevamiento consolidado](docs/fuentes/relevamiento-inicial.md)
- [Relevamiento de requerimientos](docs/fuentes/relevamiento-requerimientos.md)

### Modelado

- [Arquitectura del sistema (stack y despliegue)](docs/modelado/arquitectura.md)
- [Modelo de dominio](docs/modelado/modelo-dominio.md) (exportacion de `uml.drawio.xml`)
- [Casos de uso](docs/modelado/casos-de-uso.md) (diagramas de secuencia en `dss.drawio.xml`)
- [Referencia de la API institucional (GeoPagos y GeoPat)](docs/modelado/api-institucional.md)

### Reuniones

- [Minuta de la reunion del 04/09/2026](docs/reuniones/2026-09-04.md)
- [Preguntas pendientes](docs/reuniones/preguntas-proxima-reunion.md)

### Seguridad

- [Plan de Desarrollo Seguro (SSDLC)](docs/seguridad/plan-ssdlc.md)
- [Modelo de amenazas](docs/seguridad/modelo-amenazas.md)
- [Matriz de riesgos de seguridad](docs/seguridad/matriz-riesgos.md)

## Arquitectura

Aplicacion web de tres capas desplegada como contenedores Docker sobre la infraestructura
de la Intendencia: SPA en **React** con **shadcn/ui** sobre **Tailwind CSS**, API REST en
**Laravel**, base de datos **PostgreSQL**, y despliegue local con **Docker Compose**.
El detalle esta en [docs/modelado/arquitectura.md](docs/modelado/arquitectura.md).

## Herramientas para diagramas

- [Excalidraw](https://excalidraw.com/)
- [Mermaid to Excalidraw](https://mermaid-to-excalidraw.vercel.app/)

# Revisión de ausencias y confirmación manual de pagos

## Criterio acordado durante la integración con main

- La cartera utiliza el saldo de la última respuesta de pendientes. Los cobros encontrados se muestran con fecha, importe, número y motivo, sin descontarlos nuevamente de ese saldo.
- Una ausencia en una carga completa y válida del origen abre una revisión. Los límites, filtros de fecha y cambios de total durante la paginación impiden inferir ausencias.
- Encontrar un cobro no cambia automáticamente la deuda a pagada. El usuario con permiso `confirmar_pagos` revisa la ausencia y los cobros asociados y puede confirmarla manualmente, dejando observaciones.
- La evidencia debe pertenecer a la última consulta completa del caso, coincidir en origen, CM y número de padrón y tener motivo `PAGO`. Una paginación inestable requiere otra consulta.
- La confirmación guarda usuario, fecha y evidencia. Una reaparición abre revisión y conserva el historial; no demuestra que el cobro anterior fuera incorrecto ni que las nuevas obligaciones sean las mismas.
- Confirmar o revertir un pago se audita. Las consultas y sincronizaciones conservan su historial operativo sin generar eventos `SINCRONIZAR` en auditoría.

El campo técnico `verificado_en_origen` se conserva por compatibilidad del contrato HTTP: representa la aceptación explícita de la revisión y decisión manual, no una declaración de acceso a otro sistema.

Los cortes de seguimiento guardan la decisión vigente al generarse, sin modificar retrospectivamente los cortes anteriores. Este acuerdo reemplaza el requisito anterior de verificar la cancelación en un sistema externo.

const ETIQUETAS_RESPUESTA: Record<string, string> = {
  SIN_RESPUESTA: 'Sin respuesta',
  PROMESA_PAGO: 'Prometió pagar',
  PROMESA_CONCURRENCIA: 'Dijo que iba a concurrir',
  DESCONOCE_DEUDA: 'Indica que la deuda no le corresponde',
  PAGO_INFORMADO: 'Informa que ya pagó',
  SOLICITA_INFORMACION: 'Solicita información',
  RECHAZA_GESTION: 'Rechaza la gestión',
}

export function etiquetaRespuesta(
  respuesta: string | null | undefined,
): string {
  if (!respuesta) return 'Sin respuesta'

  return ETIQUETAS_RESPUESTA[respuesta] ?? respuesta
}
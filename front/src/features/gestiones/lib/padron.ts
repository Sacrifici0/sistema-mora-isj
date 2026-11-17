import { SIN_DATO } from '@/shared/lib/formato'

/** Número de padrón o, si la fuente no lo informa, el CM (mismo criterio que la cartera). */
export const identificarPadron = ({ numero_padron, cm }: { numero_padron: string | null; cm: string | null }) =>
  numero_padron ? `Padrón ${numero_padron}` : cm ? `CM ${cm}` : SIN_DATO

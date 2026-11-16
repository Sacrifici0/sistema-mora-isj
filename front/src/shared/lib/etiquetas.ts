import { SIN_DATO } from './formato'

/**
 * Textos visibles para los códigos que llegan de la base. Los códigos se
 * conservan en la API; solo cambia cómo se muestran.
 */
const tiposPadron: Record<string, string> = {
  URBANO: 'Urbano',
  RURAL: 'Rural',
  VEHICULO: 'Vehículo',
}

const tiposPersona: Record<string, string> = {
  FISICA: 'Física',
  JURIDICA: 'Jurídica',
}

const estadosSincronizacion: Record<string, string> = {
  en_curso: 'En curso',
  ok: 'Correcta',
  parcial: 'Parcial',
  error: 'Con error',
  interrumpida: 'Interrumpida',
}

const erroresSincronizacion: Record<string, string> = {
  registro: 'Registro inválido',
  pagina: 'Página con error',
  duplicado: 'Duplicado',
  conexion: 'Conexión',
}

const operacionesAuditoria: Record<string, string> = {
  CREAR: 'Alta',
  ACTUALIZAR: 'Modificación',
  ELIMINAR: 'Baja',
  INICIAR_SESION: 'Inicio de sesión',
  CERRAR_SESION: 'Cierre de sesión',
  EJECUTAR: 'Ejecución',
  VALIDAR: 'Validación',
  OBSERVAR: 'Observación',
  SINCRONIZAR: 'Sincronización',
}

const entidadesAuditoria: Record<string, string> = {
  tipo_accion: 'Tipo de acción',
  sesion: 'Sesión',
  sincronizacion: 'Sincronización',
  accion: 'Gestión',
}

/** Primera letra en mayúscula y el resto como viene: "vencida" pasa a "Vencida". */
function capitalizar(valor: string) {
  return valor.charAt(0).toUpperCase() + valor.slice(1).toLowerCase()
}

export const etiquetaTipoPadron = (valor: string | null | undefined) =>
  valor ? (tiposPadron[valor] ?? capitalizar(valor)) : SIN_DATO

export const etiquetaTipoPersona = (valor: string | null | undefined) =>
  valor ? (tiposPersona[valor] ?? capitalizar(valor)) : SIN_DATO

export const etiquetaEstado = (valor: string | null | undefined) =>
   valor === 'en_revision' ? 'En revisión' : valor ? capitalizar(valor.replaceAll('_', ' ')) : SIN_DATO

export const etiquetaEstadoSincronizacion = (valor: string) =>
  estadosSincronizacion[valor] ?? etiquetaEstado(valor)

export const etiquetaErrorSincronizacion = (valor: string) =>
  erroresSincronizacion[valor] ?? etiquetaEstado(valor)

/** Los roles llegan en mayúsculas sin tildes ("ANALISTA"). */
export const etiquetaRol = (valor: string | null | undefined) =>
  valor ? capitalizar(valor.replaceAll('_', ' ')) : 'Sin rol'

export const etiquetaOperacionAuditoria = (valor: string | null | undefined) =>
  valor ? (operacionesAuditoria[valor] ?? etiquetaEstado(valor)) : SIN_DATO

export const etiquetaEntidadAuditoria = (valor: string | null | undefined) =>
  valor ? (entidadesAuditoria[valor] ?? etiquetaEstado(valor)) : SIN_DATO

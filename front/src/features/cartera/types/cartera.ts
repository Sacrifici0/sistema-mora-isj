import type { DatosDeudaInformada, DireccionInformada } from '../components/DatosPendientes'

export type Referencia = {
  id: number;
  nombre: string;
};

export type ClasificacionCatalogo = { codigo: string; nombre: string };
export type SegmentoCalculado = { nivel: number; nombre: string };
export type ClasificacionDeudor = ClasificacionCatalogo & {
  id: number;
  pad_tipo: string;
  modo_codigos: 'incluye' | 'excluye';
  codigos_coincidentes: string[];
  segmento: (SegmentoCalculado & { dia_desde: number; dia_hasta: number | null }) | null;
  origen_configuracion: 'general' | 'especifica';
  motivo_sin_segmento: string | null;
};
export type ExplicacionClasificacion = { datos_faltantes: string[]; motivo: string | null };
export type ExplicacionMora = {
  fecha_base: string | null;
  fecha_calculo: string;
  usa_general_sin_clase: boolean;
  motivo: string | null;
};

export type Segmento = Referencia & {
  nivel: number;
};

export type FilaCartera = {
  tiene_pagos_informados?: boolean;
  confirmacion_pago_id?: number | null;
  pago_confirmado_en?: string | null;
  pago_confirmado_por?: string | null;
  revision_pendientes_abierta?: boolean;
  ausencia_detectada_en?: string | null;
  segmentos_mora: SegmentoCalculado[];
  clasificacion_explicacion: ExplicacionClasificacion;
  clasificaciones_deudor: ClasificacionDeudor[];
  id: number;
  cm: string;
  contribuyente: {
    id: number | null;
    codigo: string | null;
    nombre: string | null;
    documento: string | null;
  };
  pad_tipo: string | null;
  numero_padron: string | null;
  matricula: string | null;
  institucional: boolean;
  tributos_informados: string | null;
  convenio_informado: 'SI' | 'NO' | null;
  tiene_contacto: boolean;
  cantidad_gestiones: number;
  tiene_convenio: boolean;
  tributo: Referencia | null;
  fuente: Referencia | null;
  segmento: Segmento | null;
  dias_mora: number | null;
  importe_vencido: string | null;
  importe_total: string | null;
  facturas: number;
  ultima_gestion: string | null;
  /** Acciones habilitadas por la política para los segmentos de la deuda. */
  acciones_sugeridas: { nombre: string; canal: string | null }[];
  estado: string;
};

export type MetaPaginacion = {
  current_page: number;
  from: number | null;
  last_page: number;
  per_page: number;
  to: number | null;
  total: number;
};

export type RespuestaCartera = {
  data: FilaCartera[];
  meta: MetaPaginacion;
};

export type SegmentoResumen = {
  rango_mora_id: number | null;
  nombre: string;
  nivel: number;
  padrones: number;
  deuda_vencida: string | null;
};

export type ResumenCartera = {
  clasificaciones_deudor: ClasificacionCatalogo[];
  segmentos_no_sumables: boolean;
  padrones: number;
  deuda_vencida: string | null;
  sin_importe: number;
  sin_clasificar: number;
  institucionales: number;
  fuentes: Referencia[];
  facturas: number;
  segmentos: SegmentoResumen[];
};

export type FiltrosCartera = {
  seccion?: 'activas' | 'pagadas';
  revision_pendientes?: 'abierta' | 'reaparecida';
  clasificacion_deudor?: string;
  fuente_id?: number;
  sin_vincular?: boolean;
  sin_clasificar?: boolean;
  convenio_informado?: 'SI' | 'NO';
  q?: string;
  rango_mora_id?: number;
  segmento_nivel?: number;
  con_contacto?: boolean;
  con_convenio?: boolean;
  importe_min?: number;
  orden?: 'mora' | 'importe' | 'contribuyente';
  direccion?: 'asc' | 'desc';
  page?: number;
  per_page?: number;
};


export type ContactoDeuda = {
  id: number
  tipo: string
  valor: string
  principal: boolean
  estado: string
  pertenece_a_tercero: boolean
}

export type ConvenioDeuda = {
  id: number
  estado: string
}

export type FacturaDeuda = {
  id: number
  numero_factura: string
  fecha_emision: string | null
  fecha_vencimiento: string | null
  importe: string
  saldo: string
  estado: string
  fecha_pago: string | null
}

export type AccionDeuda = {
  id: number
  fecha_hora?: string | null
  estado?: string | null
  tipo_accion?: Referencia | null
  canal?: Referencia | null
  usuario?: {
    id: number
    nombre?: string
  } | null
}


export type ConsultaRevision = {
  id: number; estado: string; intentos: number; solicitada_en: string; error: string | null
  intentos_detalle: {
    id: number; numero: number; estado: string; iniciado_en: string; error: string | null
    evidencias: { id: number; resultado: string; incidencias: string[]; datos: Record<string, string | null> }[]
  }[]
}

export type DetalleDeuda = DatosDeudaInformada & {
  confirmacion_pago_id: number | null
  confirmaciones_pago: {
    id: number; confirmada_en: string; usuario_nombre: string; observaciones: string
    revertida_en: string | null; motivo_reversion: string | null; reaparecida_en: string | null
    observacion_cobro_id: number
    reversion_usuario_nombre: string | null; evidencia_json: string
  }[]
  revision_pendientes_abierta: boolean
  ultima_presencia_en: string | null
  ausencia_detectada_en: string | null
  total_revisiones_pendientes: number
  revisiones_pendientes: {
    id: number; anterior_id: number | null; estado: string; motivo: string
    detectada_en: string; ultima_presencia_en: string | null; reaparecida_en: string | null
    importacion_apertura_id: number; importacion_reaparicion_id: number | null
    importe_institucional: string | null
    consultas_cobros: ConsultaRevision[]
  }[]
  segmentos_mora: SegmentoCalculado[]
  clasificacion_explicacion: ExplicacionClasificacion
  mora_explicacion: ExplicacionMora
  clasificaciones_deudor: ClasificacionDeudor[]
  id: number
  padron_id: number
  estado: string
  importe_total: string | null
  importe_vencido: string | null
  tributos_informados: string | null
  anios_informados: string | null
  convenio_informado: 'SI' | 'NO' | null
  fecha_ultimo_vencimiento: string | null
  actualizado_institucional_en: string | null
  observacion_institucional: {
    fecha: string
    endpoint: string
    resultado: string
    documentos_ficticios: boolean
    datos: Record<string, string | number | null>
    incidencias: string[]
  } | null
  fecha_primera_vencida: string | null
  dias_mora: number | null

  padron: DireccionInformada & {
    id: number
    cm: string
    pad_tipo: string | null
    numero_padron: string | null
    matricula: string | null
    bloque: string | null
    unidad: string | null
    localidad: string | null
    estado: string
    contribuyente: {
      id: number
      codigo_contribuyente: string | null
      nombre: string | null
      tipo_persona: string | null
      documento: string | null
      estado: string
      contactos: ContactoDeuda[]
      convenios: ConvenioDeuda[]
    } | null
  }

  tributo: Referencia | null
  fuente: Referencia | null
  clase_deudor: Referencia | null
  rango_mora: Segmento | null
  facturas: FacturaDeuda[]
  acciones: AccionDeuda[]
}


export type Referencia = {
  id: number;
  nombre: string;
};

export type ClasificacionDeudor = { codigo: string; nombre: string };

export type Segmento = Referencia & {
  nivel: number;
};

export type FilaCartera = {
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
  tiene_convenio: boolean;
  tributo: Referencia | null;
  fuente: Referencia | null;
  segmento: Segmento | null;
  dias_mora: number | null;
  importe_vencido: string | null;
  importe_total: string | null;
  facturas: number;
  ultima_gestion: string | null;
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
  rango_mora_id: number;
  nombre: string;
  nivel: number;
  padrones: number;
  deuda_vencida: string | null;
};

export type ResumenCartera = {
  clasificaciones_deudor: ClasificacionDeudor[];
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
  clasificacion_deudor?: string;
  fuente_id?: number;
  sin_vincular?: boolean;
  sin_clasificar?: boolean;
  convenio_informado?: 'SI' | 'NO';
  q?: string;
  rango_mora_id?: number;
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


export type HistorialMoraDeuda = {
  id: number
  deuda_id: number
  rango_mora_id: number
  fecha_desde: string
  fecha_hasta: string | null
  dias_mora: number
  motivo: string | null
  rango_mora: Segmento | null
}


export type DetalleDeuda = {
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

  padron: {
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
  historial_mora: HistorialMoraDeuda[]
}


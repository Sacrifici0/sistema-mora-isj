export type Referencia = {
  id: number;
  nombre: string;
};

export type Segmento = Referencia & {
  nivel: number;
};

export type FilaCartera = {
  id: number;
  cm: string;
  contribuyente: {
    id: number;
    codigo: string;
    nombre: string;
  };
  pad_tipo: string;
  tiene_contacto: boolean;
  tiene_convenio: boolean;
  tributo: Referencia | null;
  fuente: Referencia | null;
  segmento: Segmento | null;
  dias_mora: number;
  importe_vencido: number;
  importe_total: number;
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
  deuda_vencida: number;
};

export type ResumenCartera = {
  padrones: number;
  deuda_vencida: number;
  facturas: number;
  segmentos: SegmentoResumen[];
};

export type FiltrosCartera = {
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
  id: number
  padron_id: number
  estado: string
  importe_total: string
  importe_vencido: string
  fecha_primera_vencida: string | null
  dias_mora: number

  padron: {
    id: number
    cm: string
    pad_tipo: string
    estado: string
    contribuyente: {
      id: number
      codigo_contribuyente: string
      nombre: string
      tipo_persona: string
      documento: string | null
      estado: string
      contactos: ContactoDeuda[]
      convenios: ConvenioDeuda[]
    }
  }

  tributo: Referencia | null
  fuente: Referencia | null
  clase_deudor: Referencia | null
  rango_mora: Segmento | null
  facturas: FacturaDeuda[]
  acciones: AccionDeuda[]
  historial_mora: HistorialMoraDeuda[]
}


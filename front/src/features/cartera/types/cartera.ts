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

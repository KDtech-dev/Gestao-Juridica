import { getAxios } from "@/configs/axios";


export type ResponseType<T> = {
  success: boolean;
  message: string;
  data: T;
};

export type ArrayResponseType<T> = {
  success: boolean;
  message: string;
  data: T[];
};

export type PaginatedData<T> = {
  items: T[];
  pagination: {
    current_page: number;
    per_page: number;
    last_page: number;
    total: number;
  };
};

export type ComunicacaoDjenCaso = {
  id: string;
  titulo: string;
  numero_processo: string | null;
};

export type ComunicacaoDjen = {
  id: string;
  numero_processo: string | null;
  sigla_tribunal: string | null;
  nome_orgao: string | null;
  tipo_comunicacao: string | null;
  data_disponibilizacao: string | null;
  status_djen?: string | null;
  motivo_cancelamento?: string | null;
  data_cancelamento?: string | null;
  texto: string | null;
  texto_limpo?: string | null;
  link: string | null;
  lida: boolean;
  lida_em: string | null;
  caso: ComunicacaoDjenCaso | null;
  created_at: string | null;
};

export type FiltrosComunicacaoDjen = {
  page?: number;
  somente_nao_lidas?: boolean;
  sem_caso?: boolean;
  caso_id?: string;
  sigla_tribunal?: string;
  data_inicio?: string;
  data_fim?: string;
  por_pagina?: number;
};

export type DjenSyncRun = {
  id: string;
  target_type: "caso" | "advogado";
  target_id: string;
  status: "queued" | "running" | "completed" | "failed";
  from_date: string;
  checkpoint_at: string | null;
  pages_completed: number;
  items_processed: number;
  items_created: number;
  items_updated: number;
  last_error: string | null;
  started_at: string | null;
  completed_at: string | null;
};

export type DjenCodigoFalha =
  | "geo_block"
  | "http_error"
  | "unavailable"
  | "page_limit"
  | "expired"
  | "lawyer_removed"
  | "unknown";

export type DjenResumoAlvo = {
  id: string;
  alvo_tipo: "caso" | "advogado";
  alvo: string | null;
  alvo_detalhe: string | null;
  caso_id: string | null;
};

export type DjenResumoSincronizacao = {
  ultima_concluida: (DjenResumoAlvo & { concluida_em: string; itens_criados: number }) | null;
  falhas: (DjenResumoAlvo & { codigo: DjenCodigoFalha; ocorrida_em: string | null })[];
  em_andamento: number;
};

export const ApiDjen = {
  listar: (filtros?: FiltrosComunicacaoDjen) =>
    getAxios().get<ResponseType<PaginatedData<ComunicacaoDjen>>>("/comunicacoes-djen", {
      params: filtros && {
        ...filtros,
        sem_caso: filtros.sem_caso === undefined ? undefined : Number(filtros.sem_caso),
        somente_nao_lidas:
          filtros.somente_nao_lidas === undefined ? undefined : Number(filtros.somente_nao_lidas),
      },
    }),

  obter: (id: string) =>
    getAxios().get<ResponseType<ComunicacaoDjen>>(`/comunicacoes-djen/${id}`),

  marcarLida: (id: string) =>
    getAxios().patch<ResponseType<ComunicacaoDjen>>(
      `/comunicacoes-djen/${id}/lida`,
    ),

  vincular: (id: string, casoId: string) =>
    getAxios().post<ResponseType<ComunicacaoDjen>>(
      `/comunicacoes-djen/${id}/vincular`,
      { caso_id: casoId },
    ),

  sincronizarCaso: (casoId: string) =>
    getAxios().post<ResponseType<DjenSyncRun>>(
      `/casos/${casoId}/sincronizar-djen`,
    ),

  sincronizarAdvogado: (advogadoId: string) =>
    getAxios().post<ResponseType<DjenSyncRun>>(
      `/advogados/${advogadoId}/sincronizar-djen`,
    ),

  resumoSincronizacao: () =>
    getAxios().get<ResponseType<DjenResumoSincronizacao>>("/djen-sync-runs/resumo"),

  obterSincronizacao: (runId: string) =>
    getAxios().get<ResponseType<DjenSyncRun>>(`/djen-sync-runs/${runId}`),
};

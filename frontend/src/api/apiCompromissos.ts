import { buscarTodasAsPaginas } from "@/api/paginacao";
import { getAxios } from "@/configs/axios";

const api = getAxios();

export type CompromissoStatus = "PENDENTE" | "CONCLUIDO" | "CANCELADO";
export type CompromissoTipo =
  | "COMPROMISSO"
  | "LEMBRETE"
  | "AUDIENCIA"
  | "PRAZO"
  | "REUNIAO";
export type CompromissoVisao = "publica" | "pessoal";
export type CompromissoPeriodo =
  | "today"
  | "week"
  | "month"
  | "upcoming"
  | "overdue"
  | "all";

export type Compromisso = {
  id: number | string;
  titulo: string;
  descricao?: string | null;
  data: string;
  hora?: string | null;
  tipo: CompromissoTipo;
  status: CompromissoStatus;
  anexo?: string | null;
  criador: {
    id?: number | string | null;
    nome?: string | null;
    cor_perfil?: string | null;
    desativado?: boolean;
  };
  can?: {
    update?: boolean;
    delete?: boolean;
  };
};

export type CompromissoPayload = {
  titulo: string;
  descricao?: string;
  data: string;
  hora?: string;
  starts_at?: string;
  tipo: CompromissoTipo;
  status?: CompromissoStatus;
  user_id?: string;
};

type UnknownRecord = Record<string, unknown>;

function asRecord(value: unknown): UnknownRecord {
  return value && typeof value === "object" ? (value as UnknownRecord) : {};
}

function asOptionalString(value: unknown): string | null {
  if (typeof value === "string") return value;
  if (typeof value === "number") return String(value);
  return null;
}

function normalizeDate(value: unknown): string {
  const raw = asOptionalString(value);

  if (!raw) return "";

  const datePart = raw.split(/[T\s]/)[0];

  return /^\d{4}-\d{2}-\d{2}$/.test(datePart) ? datePart : raw;
}

function normalizeTime(value: unknown): string | null {
  const raw = asOptionalString(value);

  if (!raw) return null;

  return raw.slice(0, 5);
}

function normalizeTipo(value: unknown): CompromissoTipo {
  const allowed: CompromissoTipo[] = [
    "COMPROMISSO",
    "LEMBRETE",
    "AUDIENCIA",
    "PRAZO",
    "REUNIAO",
  ];

  return allowed.includes(value as CompromissoTipo)
    ? (value as CompromissoTipo)
    : "COMPROMISSO";
}

function normalizeStatus(value: unknown): CompromissoStatus {
  const allowed: CompromissoStatus[] = ["PENDENTE", "CONCLUIDO", "CANCELADO"];

  return allowed.includes(value as CompromissoStatus)
    ? (value as CompromissoStatus)
    : "PENDENTE";
}

function normalizeCompromisso(raw: unknown): Compromisso {
  const obj = asRecord(raw);
  const criador = asRecord(obj.criador);
  const can = asRecord(obj.can);
  const id = obj.id;

  return {
    id: typeof id === "number" || typeof id === "string" ? id : "",
    titulo: asOptionalString(obj.titulo) ?? "",
    descricao: asOptionalString(obj.descricao),
    data: normalizeDate(obj.data),
    hora: normalizeTime(obj.hora),
    tipo: normalizeTipo(obj.tipo),
    status: normalizeStatus(obj.status),
    anexo: asOptionalString(obj.anexo),
    criador: {
      id:
        typeof criador.id === "number" || typeof criador.id === "string"
          ? criador.id
          : null,
      nome: asOptionalString(criador.nome),
      cor_perfil: asOptionalString(criador.cor_perfil),
      desativado: criador.desativado === true,
    },
    can: {
      update: can.update !== false,
      delete: can.delete === true,
    },
  };
}

function normalizeList(raw: unknown): Compromisso[] {
  const obj = asRecord(raw);
  const items = Array.isArray(obj.data)
    ? obj.data
    : Array.isArray(raw)
      ? raw
      : [];

  return items.map(normalizeCompromisso);
}

export type CompromissoFiltros = {
  periodo?: CompromissoPeriodo;
  responsavelId?: string | null;
  status?: CompromissoStatus;
  tipo?: CompromissoTipo;
  de?: string;
  ate?: string;
};

export type CompromissosPagina = {
  data: Compromisso[];
  meta: { current_page: number; last_page: number; total: number };
};

export async function getCompromissosPagina(
  visao: CompromissoVisao,
  filtros: CompromissoFiltros,
  page: number,
  perPage: number,
): Promise<CompromissosPagina> {
  const { responsavelId, ...demais } = filtros;
  const res = await api.get("/compromissos", {
    params: {
      ...demais,
      visao: visao === "pessoal" ? "pessoal" : undefined,
      responsavel_id: responsavelId || undefined,
      page,
      per_page: perPage,
    },
  });
  const data = normalizeList(res.data);

  return {
    data,
    meta: res.data?.meta ?? { current_page: 1, last_page: 1, total: data.length },
  };
}

export async function listCompromissos(
  visao: CompromissoVisao = "publica",
  filtros: CompromissoFiltros = {},
) {
  return buscarTodasAsPaginas((page) =>
    getCompromissosPagina(visao, filtros, page, 100),
  );
}

export async function createCompromisso(payload: CompromissoPayload) {
  const res = await api.post("/compromissos", payload);

  return normalizeCompromisso(res.data?.data ?? res.data);
}

export async function updateCompromisso(
  id: number | string,
  payload: CompromissoPayload,
) {
  const res = await api.put(`/compromissos/${id}`, payload);

  return normalizeCompromisso(res.data?.data ?? res.data);
}

export async function deleteCompromisso(id: number | string) {
  const res = await api.delete(`/compromissos/${id}`);

  return res.data;
}

export async function updateCompromissoStatus(
  id: number | string,
  status: CompromissoStatus,
) {
  const res = await api.put(`/compromissos/${id}`, { status });

  return normalizeCompromisso(res.data?.data ?? res.data);
}

export type CompromissoResponsavel = {
  id: string;
  name: string;
  desativado?: boolean;
};

export async function getCompromissoResponsaveis(
  incluir?: string | null,
): Promise<CompromissoResponsavel[]> {
  const response = await getAxios().get("/compromissos/responsaveis", {
    params: incluir ? { incluir } : undefined,
  });

  return Array.isArray(response.data?.data) ? response.data.data : [];
}

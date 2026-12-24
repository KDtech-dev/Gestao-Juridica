import { buscarTodasAsPaginas } from "@/api/paginacao";
import { getAxios } from "@/configs/axios";
import { extractIdFromSlug } from "@/@core/format";
import type {
  ResponseType,
  PublicacaoType,
} from "@/@core/types";

const getPublicacoesPublicas = async (limite?: number): Promise<{
  data: PublicacaoType[];
}> => {
  if (limite) {
    const response = await getAxios().get("/posts", { params: { per_page: limite } });
    return response.data;
  }

  const data = await buscarTodasAsPaginas<PublicacaoType>(async (page) => {
    const response = await getAxios().get("/posts", { params: { page, per_page: 100 } });
    return response.data;
  });

  return { data };
};

const getPublicacaoPublicaBySlug = async (
  slug: string,
): Promise<ResponseType<PublicacaoType> | null> => {
  const id = extractIdFromSlug(slug);

  if (!id) return null;

  const { data } = await getAxios().get(`/posts/${id}`);

  return data;
};

const getPublicacoes = async (): Promise<{ data: PublicacaoType[] }> => {
  const data = await buscarTodasAsPaginas<PublicacaoType>(async (page) => {
    const response = await getAxios().get("/publicacoes", { params: { page, per_page: 100 } });
    return response.data;
  });

  return { data };
};

const getPublicacaoById = async (
  id: string,
): Promise<ResponseType<PublicacaoType>> => {
  const { data } = await getAxios().get(`/publicacoes/${id}`);

  return data;
};

const postPublicacao = async (
  payload: FormData,
): Promise<ResponseType<PublicacaoType>> => {
  const { data } = await getAxios({
    contentType: "formData",
  }).post("/publicacoes", payload);

  return data;
};

const updatePublicacao = async (
  id: string,
  payload: FormData,
): Promise<ResponseType<PublicacaoType>> => {
  payload.append("_method", "PUT");
  const { data } = await getAxios({
    contentType: "formData",
  }).post(`/publicacoes/${id}`, payload);
  return data;
};

const deletePublicacao = async (id: string): Promise<ResponseType<null>> => {
  const { data } = await getAxios().delete(`/publicacoes/${id}`);

  return data;
};

export {
  getPublicacoes,
  getPublicacaoById,
  getPublicacaoPublicaBySlug,
  getPublicacoesPublicas,
  postPublicacao,
  deletePublicacao,
  updatePublicacao,
};

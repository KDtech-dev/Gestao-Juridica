import { ClienteType, PaginatedResponseType } from "@/@core/types";
import { getAxios } from "@/configs/axios";
import {
  CreateClientePayload,
  UpdateClientePayload,
} from "@/schemas/ClienteSchema";

type GetClientesParams = {
  page?: number;
  perPage?: number;
  search?: string;
  trashed?: boolean;
  signal?: AbortSignal;
};

const getClientes = async ({
  page = 1,
  perPage = 10,
  search,
  trashed = false,
  signal,
}: GetClientesParams = {}): Promise<PaginatedResponseType<ClienteType>> => {
  const response = await getAxios().get("/clientes", {
    params: { page, per_page: perPage, search: search?.trim() || undefined, excluidos: trashed ? 1 : undefined },
    signal,
  });

  return response.data;
};

const getClienteById = async (id: number | string): Promise<ClienteType> => {
  const response = await getAxios().get(`/clientes/${id}`);

  return response.data.data;
};

const postCliente = async (
  data: CreateClientePayload,
): Promise<ClienteType> => {
  const response = await getAxios().post("/clientes", data);

  return response.data.data;
};

const updateCliente = async (
  id: number | string,
  data: UpdateClientePayload,
): Promise<ClienteType> => {
  const response = await getAxios().put(`/clientes/${id}`, data);

  return response.data.data;
};

const deleteCliente = async (id: number | string): Promise<void> => {
  await getAxios().delete(`/clientes/${id}`);
};

const restoreCliente = async (id: number | string): Promise<void> => {
  await getAxios().post(`/clientes/${id}/restaurar`);
};

export {
  restoreCliente,
  getClientes,
  getClienteById,
  postCliente,
  updateCliente,
  deleteCliente,
};

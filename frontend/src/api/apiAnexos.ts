import { getAxios } from "@/configs/axios";

const API_URL = process.env.NEXT_PUBLIC_API_URL ?? "";

export function getAnexoInternoUrl(anexoId: string) {
  return `${API_URL}/api/anexos/${anexoId}/visualizar`;
}

export function getAnexoVisualizarUrl(postId: string, anexoId: string) {
  return `${API_URL}/api/posts/${postId}/anexos/${anexoId}`;
}

export function getAnexoDownloadUrl(postId: string, anexoId: string) {
  return `${API_URL}/api/posts/${postId}/anexos/${anexoId}/download`;
}

export function getCasoAnexoVisualizarUrl(
  casoId: string,
  anexoId: string
) {
  return `${API_URL}/api/casos/${casoId}/anexos/${anexoId}`;
}

export function getCasoAnexoDownloadUrl(
  casoId: string | undefined,
  anexoId: string
) {
  return `${API_URL}/api/casos/${casoId}/anexos/${anexoId}/download`;
}

export async function downloadCasoAnexo(casoId: string, anexoId: string): Promise<Blob> {
  const { data } = await getAxios().get<Blob>(
    `/casos/${casoId}/anexos/${anexoId}/download`,
    { responseType: "blob" },
  );

  return data;
}

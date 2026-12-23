import { headers } from "next/headers";

export async function getSiteUrl(): Promise<string> {
  const configurada = process.env.SITE_URL?.trim().replace(/\/$/, "");
  if (configurada) return configurada;

  const cabecalhos = await headers();
  const protocolo = cabecalhos.get("x-forwarded-proto") ?? "http";
  const host = cabecalhos.get("host") ?? "localhost:3000";
  return `${protocolo}://${host}`;
}

import type { MetadataRoute } from "next";
import { getSiteUrl } from "@/configs/siteUrl";

const AREA_INTERNA = [
  "/admin",
  "/agenda",
  "/api/",
  "/casos",
  "/clientes",
  "/compromissos",
  "/confirmar-email",
  "/definir-senha",
  "/djen",
  "/equipe",
  "/notificacoes",
  "/profile",
  "/publicacoes/editar",
  "/publicacoes/nova",
  "/reset-password",
  "/session-expired",
  "/users",
];

export default async function robots(): Promise<MetadataRoute.Robots> {
  return {
    rules: { userAgent: "*", allow: "/", disallow: AREA_INTERNA },
    sitemap: `${await getSiteUrl()}/sitemap.xml`,
  };
}

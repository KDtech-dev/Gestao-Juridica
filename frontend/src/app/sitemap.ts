import type { MetadataRoute } from "next";
import { slugifyPublicacao } from "@/@core/format";
import { getAdvogadosPublicos } from "@/api/ApiAdvogados";
import { getPublicacoesPublicas } from "@/api/apiPublicacoes";
import { getSiteUrl } from "@/configs/siteUrl";
import { advogadoHref } from "@/utils/advogadoPublico";

export const dynamic = "force-dynamic";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const [site, publicacoes, advogados] = await Promise.all([
    getSiteUrl(),
    getPublicacoesPublicas(),
    getAdvogadosPublicos(),
  ]);

  return [
    { url: `${site}/` },
    { url: `${site}/posts` },
    ...publicacoes.data.map((publicacao) => ({
      url: `${site}/publicacoes/${slugifyPublicacao(publicacao.titulo ?? "", String(publicacao.id))}`,
    })),
    ...advogados.data.map((advogado) => ({
      url: `${site}${advogadoHref(advogado)}`,
    })),
  ];
}

"use client";

import { useCallback } from "react";
import { useTranslations } from "next-intl";

const CODIGOS_FALHA_DJEN = [
  "geo_block",
  "http_error",
  "unavailable",
  "page_limit",
  "expired",
  "lawyer_removed",
  "unknown",
] as const;

type CodigoFalhaDjen = (typeof CODIGOS_FALHA_DJEN)[number];

const MOTIVOS_WHATSAPP = ["unreachable", "disconnected", "logged_out", "qr_pending"] as const;

type MotivoWhatsApp = (typeof MOTIVOS_WHATSAPP)[number] | "unknown";

function motivoWhatsApp(valor: unknown): MotivoWhatsApp {
  return MOTIVOS_WHATSAPP.find((motivo) => motivo === valor) ?? "unknown";
}

type NotificacaoTraduzivel = {
  title: string;
  description: string;
  apiType?: string | null;
  data?: Record<string, unknown>;
};

export function codigoFalhaDjen(valor: unknown): CodigoFalhaDjen {
  return CODIGOS_FALHA_DJEN.find((codigo) => codigo === valor) ?? "unknown";
}

function diaDaFalha(valor: unknown): Date | null {
  if (typeof valor !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(valor)) return null;

  return new Date(`${valor}T12:00:00`);
}

export function useTextoNotificacao() {
  const t = useTranslations("internal.systemNotifications");
  const tFalha = useTranslations("internal.djen.syncErrors");

  return useCallback(
    (notificacao: NotificacaoTraduzivel) => {
      if (notificacao.apiType === "WHATSAPP_CONEXAO_CAIU") {
        return {
          title: t("whatsappDown.title"),
          description: t("whatsappDown.description", {
            reason: t(`whatsappDown.reasons.${motivoWhatsApp(notificacao.data?.motivo)}`),
          }),
        };
      }

      if (notificacao.apiType === "WHATSAPP_CONEXAO_VOLTOU") {
        return { title: t("whatsappUp.title"), description: t("whatsappUp.description") };
      }

      if (notificacao.apiType !== "DJEN_SINCRONIZACAO_FALHOU") {
        return { title: notificacao.title, description: notificacao.description };
      }

      const quantidade = Number(notificacao.data?.quantidade);
      const dia = diaDaFalha(notificacao.data?.dia);
      const motivo = tFalha(codigoFalhaDjen(notificacao.data?.motivo));
      const count = Number.isFinite(quantidade) && quantidade > 0 ? quantidade : 1;

      return {
        title: t("djenSyncFailed.title"),
        description: dia
          ? t("djenSyncFailed.description", { count, reason: motivo, day: dia })
          : t("djenSyncFailed.descriptionNoDay", { count, reason: motivo }),
      };
    },
    [t, tFalha],
  );
}

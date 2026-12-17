"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { useFormatter, useTranslations } from "next-intl";
import { Alert, Box, Button, Chip, CircularProgress, Paper, Stack, Typography } from "@mui/material";
import { ApiDjen, type DjenResumoAlvo, type DjenResumoSincronizacao } from "@/api/apiDjen";
import { Icon } from "@/components/AppIcon";
import { codigoFalhaDjen } from "@/hooks/useTextoNotificacao";

export function DjenSyncStatus() {
  const t = useTranslations("internal.djen.syncStatus");
  const tFalha = useTranslations("internal.djen.syncErrors");
  const format = useFormatter();
  const [resumo, setResumo] = useState<DjenResumoSincronizacao | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(false);
  const [versao, setVersao] = useState(0);

  useEffect(() => {
    let ativo = true;

    ApiDjen.resumoSincronizacao()
      .then((response) => {
        if (!ativo) return;
        setResumo(response.data.data);
        setError(false);
      })
      .catch(() => {
        if (ativo) setError(true);
      })
      .finally(() => {
        if (ativo) setLoading(false);
      });

    return () => {
      ativo = false;
    };
  }, [versao]);

  const recarregar = useCallback(() => {
    setLoading(true);
    setVersao((atual) => atual + 1);
  }, []);

  const dataHora = (valor: string | null) => {
    if (!valor) return "—";
    const data = new Date(valor);

    return Number.isNaN(data.getTime())
      ? "—"
      : format.dateTime(data, { dateStyle: "short", timeStyle: "short" });
  };

  const alvo = (item: DjenResumoAlvo) => {
    const nome = item.alvo || t(item.alvo_tipo === "caso" ? "unknownCase" : "unknownLawyer");
    const rotulo = t(item.alvo_tipo === "caso" ? "targetCase" : "targetLawyer", { name: nome });
    const texto = item.alvo_detalhe ? `${rotulo} · ${item.alvo_detalhe}` : rotulo;

    return item.caso_id ? <Link href={`/casos/${item.caso_id}`}>{texto}</Link> : texto;
  };

  return (
    <Paper elevation={0} sx={{ p: { xs: 2, md: 2.5 }, border: "1px solid", borderColor: "divider", borderRadius: "18px" }}>
      <Stack spacing={1.5}>
        <Stack direction="row" spacing={1} alignItems="center" justifyContent="space-between">
          <Typography variant="subtitle1" fontWeight={700}>{t("title")}</Typography>
          <Button size="small" onClick={recarregar} disabled={loading} startIcon={<Icon icon="mdi:refresh" width={18} />}>
            {t("refresh")}
          </Button>
        </Stack>

        {loading && !resumo ? (
          <Stack direction="row" spacing={1} alignItems="center">
            <CircularProgress size={18} />
            <Typography variant="body2" color="text.secondary">{t("loading")}</Typography>
          </Stack>
        ) : error ? (
          <Alert severity="error" action={<Button color="inherit" size="small" onClick={recarregar}>{t("retry")}</Button>}>
            {t("loadError")}
          </Alert>
        ) : resumo ? (
          <>
            <Box>
              <Typography variant="body2" color="text.secondary">{t("lastSuccess")}</Typography>
              {resumo.ultima_concluida ? (
                <Typography variant="body2">
                  {dataHora(resumo.ultima_concluida.concluida_em)} · {alvo(resumo.ultima_concluida)} · {t("itemsCreated", { count: resumo.ultima_concluida.itens_criados })}
                </Typography>
              ) : (
                <Typography variant="body2">{t("lastSuccessNone")}</Typography>
              )}
            </Box>

            {resumo.em_andamento > 0 && (
              <Chip size="small" color="info" variant="outlined" sx={{ alignSelf: "flex-start" }} label={t("pending", { count: resumo.em_andamento })} />
            )}

            <Box>
              <Typography variant="body2" color="text.secondary">{t("recentFailures")}</Typography>
              {resumo.falhas.length === 0 ? (
                <Typography variant="body2">{t("noFailures")}</Typography>
              ) : (
                <Stack component="ul" spacing={0.75} sx={{ m: 0, pl: 2.5 }}>
                  {resumo.falhas.map((falha) => (
                    <Typography component="li" variant="body2" key={falha.id}>
                      <Box component="span" sx={{ color: "error.main", fontWeight: 600 }}>{tFalha(codigoFalhaDjen(falha.codigo))}</Box>
                      {" · "}{dataHora(falha.ocorrida_em)} · {alvo(falha)}
                    </Typography>
                  ))}
                </Stack>
              )}
            </Box>
          </>
        ) : null}
      </Stack>
    </Paper>
  );
}

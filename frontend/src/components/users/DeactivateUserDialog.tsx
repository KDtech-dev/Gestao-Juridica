"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import { Alert, Box, CircularProgress, Stack, Typography } from "@mui/material";
import ConfirmDialog from "@/components/users/ConfirmDialog";
import {
  getUserResponsabilidades,
  UserResponsabilidades,
} from "@/api/ApiUsers";
import { UserType } from "@/@core/types";
import { useApiErrorTranslator } from "@/utils/translateApiErrors";

type Props = {
  user: UserType;
  loading: boolean;
  onConfirm: () => void | Promise<void>;
  onClose: () => void;
};

type ResponsabilidadesState = {
  loading: boolean;
  data: UserResponsabilidades | null;
  error: string | null;
};

export default function DeactivateUserDialog({
  user,
  loading,
  onConfirm,
  onClose,
}: Props) {
  const t = useTranslations("internal.users.deactivation");
  const tCommon = useTranslations("common");
  const translateError = useApiErrorTranslator();
  const [state, setState] = useState<ResponsabilidadesState>({
    loading: true,
    data: null,
    error: null,
  });

  useEffect(() => {
    let cancelled = false;

    getUserResponsabilidades(user.id)
      .then((data) => {
        if (!cancelled) setState({ loading: false, data, error: null });
      })
      .catch((err) => {
        if (!cancelled) {
          setState({
            loading: false,
            data: null,
            error: translateError(err) || t("dialog.loadError"),
          });
        }
      });

    return () => {
      cancelled = true;
    };
  }, [t, translateError, user.id]);

  const compromissosHref = `/compromissos?${new URLSearchParams({
    responsavel: user.id,
    periodo: "upcoming",
    status: "PENDENTE",
  })}`;
  const casosHref = `/casos?${new URLSearchParams({
    advogado: user.id,
    abertos: "1",
  })}`;

  return (
    <ConfirmDialog
      open
      title={t("dialog.title", { name: user.name })}
      description={t("dialog.description")}
      confirmText={t("dialog.confirm")}
      cancelText={tCommon("cancel")}
      confirmIcon="mdi:account-off-outline"
      confirmDisabled={state.loading}
      loading={loading}
      onConfirm={onConfirm}
      onClose={onClose}
    >
      <Box
        sx={{
          border: "1px solid",
          borderColor: "divider",
          borderRadius: "12px",
          px: 2,
          py: 1.5,
        }}
      >
        <Typography fontWeight={600} fontSize="0.875rem" mb={1}>
          {t("dialog.responsibilities")}
        </Typography>

        {state.loading && (
          <Stack direction="row" alignItems="center" gap={1}>
            <CircularProgress size={16} />
            <Typography fontSize="0.875rem" color="text.secondary">
              {t("dialog.loading")}
            </Typography>
          </Stack>
        )}

        {state.error && <Alert severity="warning">{state.error}</Alert>}

        {state.data && (
          <Stack gap={0.8}>
            <Stack direction="row" justifyContent="space-between" gap={2}>
              <Typography fontSize="0.875rem">
                {t("dialog.appointments", {
                  count: state.data.compromissos_futuros,
                })}
              </Typography>
              {state.data.compromissos_futuros > 0 && (
                <Typography
                  component={Link}
                  href={compromissosHref}
                  fontSize="0.875rem"
                  color="primary"
                  sx={{ whiteSpace: "nowrap", flexShrink: 0 }}
                >
                  {t("dialog.viewList")}
                </Typography>
              )}
            </Stack>
            <Stack direction="row" justifyContent="space-between" gap={2}>
              <Typography fontSize="0.875rem">
                {t("dialog.cases", { count: state.data.casos_abertos })}
              </Typography>
              {state.data.casos_abertos > 0 && (
                <Typography
                  component={Link}
                  href={casosHref}
                  fontSize="0.875rem"
                  color="primary"
                  sx={{ whiteSpace: "nowrap", flexShrink: 0 }}
                >
                  {t("dialog.viewList")}
                </Typography>
              )}
            </Stack>
            <Typography fontSize="0.8rem" color="text.secondary" mt={0.5}>
              {t("dialog.notReassigned")}
            </Typography>
          </Stack>
        )}
      </Box>
    </ConfirmDialog>
  );
}

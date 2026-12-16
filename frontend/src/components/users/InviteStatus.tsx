"use client";

import { Alert, Box, Button, Chip, Stack } from "@mui/material";
import { useState } from "react";
import { useTranslations } from "next-intl";

import { resendUserInvite } from "@/api/ApiUsers";
import DeactivatedChip from "@/components/users/DeactivatedChip";
import type { UserType } from "@/@core/types";
import { toast } from "@/utils/toast";
import { useApiErrorTranslator } from "@/utils/translateApiErrors";

type InviteStatusProps = {
  user: UserType;
  canResend: boolean;
};

export default function InviteStatus({ user, canResend }: InviteStatusProps) {
  const t = useTranslations("internal.users.invite");
  const tRoot = useTranslations();
  const translateError = useApiErrorTranslator();
  const [sending, setSending] = useState(false);

  const pendingInvite = user.convite_pendente ?? !user.email_verified_at;
  const pendingConfirmation = pendingInvite && !!user.confirmacao_pendente;
  const pendingEmail = user.email_pendente ?? null;
  const deactivated = !!user.desativado_em;

  const handleResend = async () => {
    setSending(true);
    try {
      const response = await resendUserInvite(user.id);
      toast.success(tRoot.has(response.message) ? tRoot(response.message) : t("resent"));
    } catch (error) {
      toast.error(translateError(error) || t("resendError"));
    } finally {
      setSending(false);
    }
  };

  return (
    <Box sx={{ gridColumn: "1 / -1" }}>
      <Stack spacing={1}>
        <Stack direction="row" spacing={1} alignItems="center" flexWrap="wrap" useFlexGap>
          <Chip
            size="small"
            color={pendingInvite ? "warning" : "success"}
            label={pendingConfirmation ? t("confirmationPending") : pendingInvite ? t("pending") : t("verified")}
          />
          {deactivated && <DeactivatedChip />}
          {canResend && !deactivated && (pendingInvite || pendingEmail) && (
            <Button size="small" variant="outlined" onClick={handleResend} disabled={sending}>
              {sending ? t("sending") : pendingConfirmation ? t("resendConfirmation") : pendingInvite ? t("resendInvite") : t("resendEmailChange")}
            </Button>
          )}
        </Stack>
        {pendingEmail && (
          <Alert severity="info">{t("emailChangePending", { email: pendingEmail })}</Alert>
        )}
      </Stack>
    </Box>
  );
}

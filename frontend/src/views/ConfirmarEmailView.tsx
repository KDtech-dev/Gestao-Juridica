"use client";

import { Box, Button, Paper, Stack, Typography } from "@mui/material";

import { useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { useTranslations } from "next-intl";

import { handleRequest } from "@/configs/handleRequest";
import { formatToastErrorMessage, toast } from "@/utils/toast";
import { confirmarEmail } from "@/api/apiConvite";

import AuthLanguageSelect from "@/components/auth/AuthLanguageSelect";

export default function ConfirmarEmailView() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const t = useTranslations("auth.confirmEmail");
  const tRoot = useTranslations();
  const token = searchParams.get("token") ?? "";
  const isAccount = searchParams.get("tipo") === "conta";

  const [loading, setLoading] = useState(false);
  const [confirmed, setConfirmed] = useState(false);

  const handleConfirm = async () => {
    if (loading || !token) return;

    setLoading(true);
    const { error } = await handleRequest(() => confirmarEmail(token));
    setLoading(false);

    if (error) {
      toast.error(tRoot.has(error) ? tRoot(error) : formatToastErrorMessage(error, t("error")));
      return;
    }

    setConfirmed(true);
    toast.success(t("success"));
  };

  return (
    <Box
      sx={{
        minHeight: "100vh",
        position: "relative",
        display: "grid",
        placeItems: "center",
        p: { xs: 2, md: 4 },
        bgcolor: "background.default",
      }}
    >
      <AuthLanguageSelect />

      <Paper
        elevation={0}
        sx={{
          width: "100%",
          maxWidth: 430,
          p: 3,
          borderRadius: "16px",
          border: "1px solid",
          borderColor: "divider",
          boxShadow: "0 10px 30px rgba(15,23,42,0.08)",
          bgcolor: "background.paper",
        }}
      >
        <Stack spacing={2}>
          <Box>
            <Typography fontSize="1.35rem" fontWeight={700} color="text.primary">
              {t(isAccount ? "titleAccount" : "title")}
            </Typography>
            <Typography color="text.secondary" fontSize="0.88rem">
              {!token ? t("invalidToken") : confirmed ? t(isAccount ? "doneAccount" : "done") : t(isAccount ? "subtitleAccount" : "subtitle")}
            </Typography>
          </Box>

          {!confirmed && (
            <Button
              variant="contained"
              onClick={handleConfirm}
              disabled={!token || loading}
              sx={{ py: 1.1, textTransform: "none", borderRadius: "10px", fontWeight: 600 }}
            >
              {loading ? t("loading") : t("submit")}
            </Button>
          )}

          <Button
            variant={confirmed ? "contained" : "text"}
            onClick={() => router.push("/login")}
            disabled={loading}
            sx={{ textTransform: "none", borderRadius: "10px" }}
          >
            {t("goToLogin")}
          </Button>
        </Stack>
      </Paper>
    </Box>
  );
}

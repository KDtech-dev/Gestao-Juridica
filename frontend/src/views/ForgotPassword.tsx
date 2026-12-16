"use client";

import {
  Box,
  Button,
  Paper,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import { useState } from "react";
import { handleRequest } from "@/configs/handleRequest";
import { getAxios } from "@/configs/axios";
import { formatToastErrorMessage, toast } from "@/utils/toast";
import AuthLanguageSelect from "@/components/auth/AuthLanguageSelect";
import { useTranslations } from "next-intl";

export default function ForgotPasswordView() {
  const t = useTranslations("auth.forgotPassword");
  const tLogin = useTranslations("auth.login");
  const tRoot = useTranslations();
  const [email, setEmail] = useState("");
  const [loading, setLoading] = useState(false);

  const handleSubmit = async () => {
    if (loading) return;
    setLoading(true);

    const { error } = await handleRequest(() =>
      getAxios().post("/auth/forgot-password", { email }),
    );

    if (error) {
      toast.error(tRoot.has(error) ? tRoot(error) : formatToastErrorMessage(error, t("error")));
    } else {
      toast.success(t("success"));
    }

    setLoading(false);
  };

  return (
    <Box
      sx={{
        minHeight: "100vh",
        position: "relative",
        display: "grid",
        gridTemplateColumns: { xs: "1fr", md: "1fr 1.05fr" },
        bgcolor: "background.default",
      }}
    >
      <AuthLanguageSelect />

      <Box
        sx={{
          display: { xs: "none", md: "flex" },
          flexDirection: "column",
          justifyContent: "space-between",
          p: 5,
          color: "#fff",
          background:
            "linear-gradient(145deg, #0a1834 0%, #122a5f 60%, #1f46b6 100%)",
        }}
      >
        <Typography fontSize="1.08rem" fontWeight={700}>
          {tLogin("brand")}
        </Typography>

        <Box>
          <Typography fontSize="2rem" fontWeight={700} mb={1.2}>
            {t("title")}
          </Typography>
          <Typography sx={{ maxWidth: 420, opacity: 0.9 }}>
            {t("subtitle")}
          </Typography>
        </Box>

        <Typography sx={{ opacity: 0.75 }} fontSize="0.86rem">
          {tLogin("rights")}
        </Typography>
      </Box>

      <Box
        sx={{
          display: "grid",
          placeItems: "center",
          p: { xs: 2, md: 4 },
        }}
      >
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
          <Box
            component="form"
            onSubmit={(e) => {
              e.preventDefault();
              handleSubmit();
            }}
          >
            <Stack spacing={2}>
              <Box>
                <Typography
                  fontSize="1.35rem"
                  fontWeight={700}
                  color="text.primary"
                >
                  {t("title")}
                </Typography>
                <Typography color="text.secondary" fontSize="0.88rem">
                  {t("subtitle")}
                </Typography>
              </Box>

              <TextField
                label={t("email")}
                fullWidth
                type="email"
                value={email}
                onChange={(e) => setEmail(e.target.value)}
                disabled={loading}
              />

              <Button
                variant="contained"
                type="submit"
                disabled={!email || loading}
                sx={{
                  py: 1.1,
                  textTransform: "none",
                  borderRadius: "10px",
                  fontWeight: 600,
                }}
              >
                {t("send")}
              </Button>

              <a
                href="/login"
                style={{
                  textDecoration: "none",
                  color: "inherit",
                }}
              >
                <Typography
                  textAlign="center"
                  fontSize="0.86rem"
                  sx={{
                    textDecoration: "none",
                    color: "text.secondary",
                  }}
                >
                  {t("back")}
                </Typography>
              </a>
            </Stack>
          </Box>
        </Paper>
      </Box>
    </Box>
  );
}

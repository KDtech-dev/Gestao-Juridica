"use client";

import {
  Box,
  Button,
  IconButton,
  InputAdornment,
  Paper,
  Stack,
  TextField,
  Typography,
} from "@mui/material";

import { useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";

import { handleRequest } from "@/configs/handleRequest";
import { formatToastErrorMessage, toast } from "@/utils/toast";
import { resetPassword } from "@/api/apiResetPassword";
import { definirSenha } from "@/api/apiConvite";

import { Icon } from "@/components/AppIcon";
import AuthLanguageSelect from "@/components/auth/AuthLanguageSelect";

import { useTranslations } from "next-intl";

type ResetPasswordViewProps = {
  mode?: "reset" | "invite";
};

export default function ResetPasswordView({ mode = "reset" }: ResetPasswordViewProps) {
  const router = useRouter();
  const searchParams = useSearchParams();
  const isInvite = mode === "invite";

  const t = useTranslations("auth.resetPassword");
  const tInvite = useTranslations("auth.invite");
  const title = isInvite ? tInvite("title") : t("title");
  const subtitle = isInvite ? tInvite("subtitle") : t("subtitle");
  const tRoot = useTranslations();
  const tValidation = useTranslations("validation");
  const tLogin = useTranslations("auth.login");
  const token = searchParams.get("token") ?? "";
  const emailFromLink = (searchParams.get("email") ?? searchParams.get("amp;email") ?? "").trim();
  const [typedEmail, setTypedEmail] = useState("");
  const email = emailFromLink || typedEmail.trim();
  const emailIsValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);

  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");

  const [showPassword, setShowPassword] = useState(false);
  const [showPasswordConfirmation, setShowPasswordConfirmation] =
    useState(false);

  const [loading, setLoading] = useState(false);

  const passwordsMatch = password === passwordConfirmation;

  const passwordIsStrong = /[A-Za-z]/.test(password) && /\d/.test(password);
  const passwordIsValid = password.length >= 8 && passwordIsStrong;

  const canSubmit =
    !!token &&
    (isInvite || emailIsValid) &&
    !!password &&
    !!passwordConfirmation &&
    passwordsMatch &&
    passwordIsValid &&
    !loading;

  const handleSubmit = async () => {
    if (loading) return;

    if (!token) {
      toast.error(t("invalidToken"));
      return;
    }

    if (!isInvite && !emailIsValid) {
      toast.error(t("validation.emailInvalid"));
      return;
    }

    if (password.length < 8) {
      toast.error(t("validation.passwordMinLength"));
      return;
    }

    if (!passwordIsStrong) {
      toast.error(tValidation("password.complexity"));
      return;
    }

    if (!passwordsMatch) {
      toast.error(t("validation.passwordMismatch"));
      return;
    }

    setLoading(true);

    const { error } = await handleRequest(() =>
      isInvite
        ? definirSenha({
            token,
            password,
            password_confirmation: passwordConfirmation,
          })
        : resetPassword({
            token,
            email,
            password,
            password_confirmation: passwordConfirmation,
          }),
    );

    if (error) {
      toast.error(
        tRoot.has(error) ? tRoot(error) : formatToastErrorMessage(error, t("error")),
      );

      setLoading(false);
      return;
    }

    toast.success(isInvite ? tInvite("success") : t("success"));

    setPassword("");
    setPasswordConfirmation("");

    setTimeout(() => {
      router.push("/login");
    }, 1200);
  };

  return (
    <Box
      sx={{
        minHeight: "100vh",
        position: "relative",
        display: "grid",
        gridTemplateColumns: {
          xs: "1fr",
          md: "1fr 1.05fr",
        },
        bgcolor: "background.default",
      }}
    >

      <AuthLanguageSelect />

   
      <Box
        sx={{
          display: {
            xs: "none",
            md: "flex",
          },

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
            {title}
          </Typography>

          <Typography
            sx={{
              maxWidth: 420,
              opacity: 0.9,
            }}
          >
            {subtitle}
          </Typography>
        </Box>

        <Typography
          sx={{
            opacity: 0.75,
          }}
          fontSize="0.86rem"
        >
          {tLogin("rights")}
        </Typography>
      </Box>


      <Box
        sx={{
          display: "grid",
          placeItems: "center",
          p: {
            xs: 2,
            md: 4,
          },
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
                  {title}
                </Typography>

                <Typography color="text.secondary" fontSize="0.88rem">
                  {subtitle}
                </Typography>
              </Box>


              {!isInvite && (
                <TextField
                  label={t("email")}
                  fullWidth
                  type="email"
                  value={emailFromLink || typedEmail}
                  onChange={(e) => setTypedEmail(e.target.value)}
                  disabled={!!emailFromLink || loading}
                  required={!emailFromLink}
                  autoComplete="email"
                />
              )}


              <TextField
                label={t("password")}
                fullWidth
                type={showPassword ? "text" : "password"}
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                disabled={loading}
                autoComplete="new-password"
                error={password.length > 0 && !passwordIsValid}
                helperText={
                  password.length > 0 && !passwordIsValid
                    ? password.length < 8
                      ? t("validation.passwordMinLength")
                      : tValidation("password.complexity")
                    : ""
                }
                slotProps={{
                  input: {
                    endAdornment: (
                      <InputAdornment position="end">
                        <IconButton
                          onClick={() => setShowPassword((prev) => !prev)}
                          edge="end"
                          disabled={loading}
                          aria-label={
                            showPassword ? t("hidePassword") : t("showPassword")
                          }
                        >
                          <Icon
                            icon={
                              showPassword
                                ? "mdi:eye-off-outline"
                                : "mdi:eye-outline"
                            }
                            width={20}
                          />
                        </IconButton>
                      </InputAdornment>
                    ),
                  },
                }}
              />


              <TextField
                label={t("passwordConfirmation")}
                fullWidth
                type={showPasswordConfirmation ? "text" : "password"}
                value={passwordConfirmation}
                onChange={(e) => setPasswordConfirmation(e.target.value)}
                disabled={loading}
                autoComplete="new-password"
                error={passwordConfirmation.length > 0 && !passwordsMatch}
                helperText={
                  passwordConfirmation.length > 0 && !passwordsMatch
                    ? t("validation.passwordMismatch")
                    : ""
                }
                slotProps={{
                  input: {
                    endAdornment: (
                      <InputAdornment position="end">
                        <IconButton
                          onClick={() =>
                            setShowPasswordConfirmation((prev) => !prev)
                          }
                          edge="end"
                          disabled={loading}
                          aria-label={
                            showPasswordConfirmation
                              ? t("hidePassword")
                              : t("showPassword")
                          }
                        >
                          <Icon
                            icon={
                              showPasswordConfirmation
                                ? "mdi:eye-off-outline"
                                : "mdi:eye-outline"
                            }
                            width={20}
                          />
                        </IconButton>
                      </InputAdornment>
                    ),
                  },
                }}
              />
              <Button
                variant="contained"
                type="submit"
                disabled={!canSubmit}
                sx={{
                  py: 1.1,
                  textTransform: "none",
                  borderRadius: "10px",
                  fontWeight: 600,
                }}
              >
                {loading ? t("loading") : isInvite ? tInvite("submit") : t("submit")}
              </Button>

              <Box
                component="button"
                type="button"
                onClick={() => router.push("/login")}
                disabled={loading}
                sx={{
                  border: 0,
                  background: "transparent",
                  cursor: "pointer",
                  color: "text.secondary",
                  fontSize: "0.86rem",
                  py: 0.5,

                  "&:disabled": {
                    cursor: "default",
                  },

                  "&:hover": {
                    textDecoration: "underline",
                  },
                }}
              >
                {t("back")}
              </Box>
            </Stack>
          </Box>
        </Paper>
      </Box>
    </Box>
  );
}

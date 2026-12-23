"use client";

import { Alert, AlertTitle, Box, Button, Container, Stack } from "@mui/material";
import { useTranslations } from "next-intl";
import Link from "next/link";
import type { ComponentProps } from "react";
import { HeaderDashboard } from "@/components/HeaderADM";
import { SidebarDashboard } from "@/components/Sidebar";

type Props = {
  activeKey: ComponentProps<typeof SidebarDashboard>["activeKey"];
  backHref: string;
  onRetry: () => void;
};

export default function FormLoadError({ activeKey, backHref, onRetry }: Props) {
  const t = useTranslations("common.formLoadError");

  return (
    <Box sx={{ bgcolor: "background.default", minHeight: "100vh" }}>
      <SidebarDashboard activeKey={activeKey} />
      <Box sx={{ ml: { xs: 0, md: "280px" }, minWidth: 0 }}>
        <HeaderDashboard showSearch={false} />
        <Container maxWidth="md" sx={{ px: { xs: 2, md: 4 }, py: 5 }}>
          <Alert severity="error">
            <AlertTitle>{t("title")}</AlertTitle>
            {t("description")}
            <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5} mt={2}>
              <Button variant="contained" onClick={onRetry}>
                {t("retry")}
              </Button>
              <Button variant="outlined" component={Link} href={backHref}>
                {t("back")}
              </Button>
            </Stack>
          </Alert>
        </Container>
      </Box>
    </Box>
  );
}

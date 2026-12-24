"use client";
import {
  Box,
  Container,
  Grid,
  IconButton,
  Paper,
  Tooltip,
  Typography,
} from "@mui/material";
import { Header } from "@/components/Header";
import { Footer } from "@/components/Footer";
import { HomeCard } from "@/components/HomeCard";
import { GridDePublicacoes } from "@/components/publications/GridDePublicacoes";
import { AdvogadoPublicoType, PublicacaoType } from "@/@core/types";

import { useTranslations } from "next-intl";
import SpecialtiesSection from "@/components/SpecialtiesSection";
import IconifyIcon from "@/@core/components/icon";
import { logoSrc } from "@/configs/branding";

type HomeViewProps = {
  publicacoes: PublicacaoType[];
  advogados: AdvogadoPublicoType[];
};

export default function HomeView({ publicacoes, advogados }: HomeViewProps) {
  const tu = useTranslations("common.ui");
  const t = useTranslations("public.home");

  return (
    <Box sx={{ bgcolor: "background.default", color: "text.primary" }}>
      <Header />
      <Box
        sx={{
          position: "relative",
          overflow: "hidden",
          height: { xs: 720, sm: 620, md: 500 },
          background: "linear-gradient(to right, #0f172a, #1e293b, #1e3a8a)",
          color: "#fff",
        }}
      >
        <Box
          component="img"
          src={logoSrc}
          alt=""
          aria-hidden="true"
          sx={{
            position: "absolute",
            right: { xs: "-12%", md: "8%" },
            top: "50%",
            transform: "translateY(-50%)",
            width: { xs: "72%", sm: "52%", md: "38%" },
            maxWidth: 480,
            maxHeight: "90%",
            objectFit: "contain",
            opacity: 0.12,
            pointerEvents: "none",
          }}
        />
        <HomeCard />
      </Box>
      <Box
        id="areas"
        sx={{ scrollMarginTop: "80px" }}
        py={8}
        bgcolor="background.default"
      >
        <SpecialtiesSection translations={t} advogados={advogados} />
      </Box>
      <Box
        id="institucional"
        sx={{ scrollMarginTop: "80px" }}
        py={10}
        bgcolor="background.paper"
      >
        <Container maxWidth="lg">
          <Grid container spacing={{ xs: 4, md: 6 }} alignItems="stretch">
            <Grid size={{ xs: 12, md: 6 }}>
              <Typography variant="h4" fontWeight={800} mb={2}>
                {t("about.title")}
              </Typography>
              <Typography
                color="text.secondary"
                fontSize="1.02rem"
                lineHeight={1.75}
              >
                {t("about.paragraph1")}
              </Typography>
              <Typography
                color="text.secondary"
                fontSize="1.02rem"
                lineHeight={1.75}
                mt={2}
              >
                {t("about.paragraph2")}
              </Typography>
            </Grid>
            <Grid size={{ xs: 12, md: 6 }}>
              <Paper
                sx={{
                  borderRadius: 2,
                  overflow: "hidden",
                  border: "1px solid",
                  borderColor: "divider",
                  boxShadow: "0 1px 2px rgba(15,23,42,0.06)",
                  height: "100%",
                }}
              >
                <Box
                  component="img"
                  alt={t("about.imageAlt")}
                  src="https://advbox.com.br/blog/wp-content/uploads/2021/11/area-juridica-profissionais.jpg"
                  sx={{
                    width: "100%",
                    height: { xs: 250, md: "100%" },
                    minHeight: { md: 340 },
                    objectFit: "cover",
                    display: "block",
                  }}
                />
              </Paper>
            </Grid>
          </Grid>
        </Container>
      </Box>
      {publicacoes.length > 0 ? (
        <Box
          id="publicacoes"
          sx={{
            scrollMarginTop: "80px",
          }}
          py={10}
          bgcolor="background.default"
        >
          <GridDePublicacoes
            publicacoes={publicacoes.slice(0, 3)}
            title={t('publicacoes.title')}
            subtitle={t('publicacoes.subTitle')}
            verMaisHref="/posts"
            sideAction={
              <Tooltip title={tu("allPublications")} arrow>
                <IconButton
                  href="/posts"
                  aria-label={tu("allPublications")}
                  sx={{
                    flexShrink: 0,
                    width: 48,
                    height: 48,
                    borderRadius: "50%",
                    border: "1px solid",
                    borderColor: "divider",
                    bgcolor: "background.paper",
                    color: "primary.main",
                    boxShadow: "0 2px 8px rgba(15,23,42,0.08)",
                    transition: "all 0.25s ease",

                    "&:hover": {
                      bgcolor: "primary.main",
                      color: "#fff",
                      borderColor: "primary.main",
                      transform: "translateX(4px)",
                      boxShadow: "0 6px 16px rgba(15,23,42,0.16)",
                    },
                  }}
                >
                  <IconifyIcon
                    icon="mdi:arrow-right"
                    width={22}
                  />
                </IconButton>
              </Tooltip>
            }
          />
        </Box>
      ) : null}
      <Box id="contato" bgcolor="background.default">
        <Footer />
      </Box>
    </Box>
  );
}

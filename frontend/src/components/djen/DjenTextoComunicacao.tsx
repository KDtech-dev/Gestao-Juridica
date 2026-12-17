"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Box, Button, Stack, Typography } from "@mui/material";
import { Icon } from "@/components/AppIcon";

type Props = {
  texto: string | null;
  textoLimpo?: string | null;
  indisponivel: string;
};

export function DjenTextoComunicacao({ texto, textoLimpo, indisponivel }: Props) {
  const t = useTranslations("internal.djen.text");
  const [verOriginal, setVerOriginal] = useState(false);
  const temAsDuasVersoes = Boolean(texto && textoLimpo != null && textoLimpo !== texto);
  const exibido = verOriginal && temAsDuasVersoes ? texto : textoLimpo ?? texto;

  return (
    <Stack spacing={0.75}>
      <Box sx={{ p: 1.5, borderRadius: 2, bgcolor: "action.hover", maxHeight: 360, overflow: "auto" }}>
        <Typography
          variant="body2"
          sx={{
            whiteSpace: "pre-wrap",
            overflowWrap: "anywhere",
            fontFamily: verOriginal && temAsDuasVersoes ? "monospace" : undefined,
          }}
        >
          {exibido?.trim() ? exibido : indisponivel}
        </Typography>
      </Box>
      {temAsDuasVersoes && (
        <Button
          size="small"
          variant="text"
          sx={{ alignSelf: "flex-start" }}
          onClick={() => setVerOriginal((atual) => !atual)}
          startIcon={<Icon icon={verOriginal ? "mdi:text" : "mdi:code-tags"} width={18} />}
        >
          {verOriginal ? t("showClean") : t("showOriginal")}
        </Button>
      )}
    </Stack>
  );
}

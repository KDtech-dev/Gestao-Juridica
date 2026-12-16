"use client";

import { Chip } from "@mui/material";
import { useTranslations } from "next-intl";

export default function DeactivatedChip() {
  const tCommon = useTranslations("common");

  return (
    <Chip
      label={tCommon("deactivated")}
      size="small"
      variant="outlined"
      sx={{ borderRadius: "8px", fontWeight: 600, height: 22 }}
    />
  );
}

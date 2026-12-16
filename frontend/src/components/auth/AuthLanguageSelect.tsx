"use client";

import { Box, MenuItem, Select, Stack, type SelectChangeEvent } from "@mui/material";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/AppIcon";
import { useLanguage, type Language } from "@/context/LanguageContext";

const languageOptions: Record<
  Language,
  { shortLabel: string; labelKey: "portuguese" | "english" | "spanish" }
> = {
  pt: { shortLabel: "PT", labelKey: "portuguese" },
  en: { shortLabel: "EN", labelKey: "english" },
  es: { shortLabel: "ES", labelKey: "spanish" },
};

export default function AuthLanguageSelect() {
  const headerT = useTranslations("public.header");
  const { language, setLanguage } = useLanguage();
  const languageLabel = headerT(`language.${languageOptions[language].labelKey}`);

  const handleLanguageChange = (event: SelectChangeEvent<Language>) => {
    setLanguage(event.target.value as Language);
  };

  return (
        <Select<Language>
          value={language}
          size="small"
          displayEmpty
          aria-label={languageLabel}
          onChange={handleLanguageChange}
          renderValue={(selected) => (
            <Stack
              direction="row"
              spacing={0.75}
              alignItems="center"
              component="span"
            >
              <Icon icon="mdi:translate" width={18} />
              <Box component="span" sx={{ fontSize: "0.72rem", fontWeight: 800 }}>
                {languageOptions[selected].shortLabel}
              </Box>
            </Stack>
          )}
          MenuProps={{
            PaperProps: {
              sx: {
                mt: 1,
                minWidth: 148,
                bgcolor: "#070b14",
                color: "#d7dce5",
                border: "1px solid rgba(148, 163, 184, 0.18)",
                borderRadius: 0.75,
                boxShadow: "0 18px 44px rgba(0,0,0,0.35)",
              },
            },
            MenuListProps: {
              dense: true,
              sx: { py: 0.5 },
            },
          }}
          sx={{
            position: "absolute",
            top: 16,
            right: 16,
            zIndex: 2,
            minWidth: 76,
            height: 40,
            border: "1px solid",
            borderColor: "divider",
            borderRadius: 1,
            bgcolor: "background.paper",
            color: "text.primary",
            ".MuiSelect-select": {
              display: "flex",
              alignItems: "center",
              py: 0,
              pl: 1,
              pr: 3,
            },
            ".MuiOutlinedInput-notchedOutline": {
              border: 0,
            },
            ".MuiSelect-icon": {
              color: "text.secondary",
              right: 6,
            },
            "&:hover": {
              bgcolor: "action.hover",
            },
          }}
        >
          {Object.entries(languageOptions).map(([value, option]) => (
            <MenuItem
              key={value}
              value={value}
              sx={{
                minHeight: 34,
                fontSize: "0.86rem",
                "&.Mui-selected": {
                  bgcolor: "rgba(59, 130, 246, 0.18)",
                },
                "&.Mui-selected:hover, &:hover": {
                  bgcolor: "rgba(59, 130, 246, 0.24)",
                },
              }}
            >
              {headerT(`language.${option.labelKey}`)}
            </MenuItem>
          ))}
        </Select>
  );
}

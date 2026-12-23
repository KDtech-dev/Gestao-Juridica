"use client";

import { SectionsModal } from "@/components/SectionsModal";
import { useMemo } from "react";
import { useTranslations } from "next-intl";

interface Props {
  open: boolean;
  onClose: () => void;
}

export function PrivacyTermsModal({ open, onClose }: Props) {
  const t = useTranslations("common.privacyTerms");
  const sections = useMemo(
    () => [
      {
        title: t("purpose.title"),
        body: t("purpose.body"),
      },
      {
        title: t("sharing.title"),
        body: t("sharing.body"),
      },
      {
        title: t("security.title"),
        body: t("security.body"),
      },
    ],
    [t],
  );

  return (
    <SectionsModal
      open={open}
      onClose={onClose}
      title={t("title")}
      sections={sections}
    />
  );
}

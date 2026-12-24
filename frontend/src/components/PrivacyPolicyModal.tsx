"use client";

import { SectionsModal } from "@/components/SectionsModal";
import { useTranslations } from "next-intl";
import {
  institutionalEmail,
  officeCnpj,
  officeName,
} from "@/configs/publicContact";

interface Props {
  open: boolean;
  onClose: () => void;
}

export function PrivacyPolicyModal({ open, onClose }: Props) {
  const t = useTranslations("public.privacyPolicy");

  const [introduction, ...others] = t.raw("sections") as {
    title: string;
    body: string;
  }[];

  const controller = {
    title: t("controller.title"),
    body: [
      t("controller.body"),
      officeName && officeCnpj
        ? t("controller.identification", { name: officeName, cnpj: officeCnpj })
        : "",
      t("controller.contact", { email: institutionalEmail }),
    ]
      .filter(Boolean)
      .join(" "),
  };

  const sections = [introduction, controller, ...others];

  return (
    <SectionsModal
      open={open}
      onClose={onClose}
      title={t("title")}
      sections={sections}
    />
  );
}

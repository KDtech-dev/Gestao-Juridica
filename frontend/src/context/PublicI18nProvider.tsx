"use client";

import { useAuth } from "@/hooks/useAuth";
import { useLanguage, type Language } from "@/context/LanguageContext";
import { mensagens } from "@/messages";
import { NextIntlClientProvider } from "next-intl";
import type { ReactNode } from "react";

const isLanguage = (value: unknown): value is Language =>
  value === "pt" || value === "en" || value === "es";

export function PublicI18nProvider({ children }: { children: ReactNode }) {
  const { isAuthenticated, user, loading } = useAuth();
  const { language } = useLanguage();
  const locale =
    !loading && isAuthenticated && isLanguage(user?.idioma)
      ? user.idioma
      : language;

  return (
    <NextIntlClientProvider
      locale={locale}
      messages={mensagens[locale]}
      timeZone="America/Sao_Paulo"
    >
      {children}
    </NextIntlClientProvider>
  );
}

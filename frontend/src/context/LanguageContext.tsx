"use client";
import { createContext, useContext, useEffect, useMemo, useSyncExternalStore } from "react";
import {
  getLanguageSnapshot,
  migrateLegacyPreferences,
  saveLanguage,
  subscribePreferences,
  type Language,
} from "@/utils/preferences";

export type { Language };

type LanguageContextType = {
  language: Language;
  setLanguage: (lang: Language) => void;
};

const LanguageContext = createContext<LanguageContextType>(
  {} as LanguageContextType,
);

export const LanguageProvider = ({
  children,
  initialLocale = "pt",
}: {
  children: React.ReactNode;
  initialLocale?: Language;
}) => {
  const language = useSyncExternalStore(
    subscribePreferences,
    getLanguageSnapshot,
    () => initialLocale,
  );

  useEffect(() => {
    migrateLegacyPreferences();
  }, []);

  const value = useMemo(() => ({ language, setLanguage: saveLanguage }), [language]);

  return (
    <LanguageContext.Provider value={value}>
      {children}
    </LanguageContext.Provider>
  );
};

export const useLanguage = () => useContext(LanguageContext);

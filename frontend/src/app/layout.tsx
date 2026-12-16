import { cookies, headers } from "next/headers";
import type { Metadata } from "next";
import { BRANDING, logoSrc } from "@/configs/branding";
import { Inter, Poppins } from "next/font/google";
import "./globals.css";
import { Box } from "@mui/material";
import ThemeRegistry from "@/theme/ThemeRegistry";
import { NotificationsProvider } from "@/context/NotificationsContext";
import { AuthProvider } from "@/context/AuthContext";
import AuthGate from "@/components/auth/AuthGate";
import { LanguageProvider } from "@/context/LanguageContext";
import ToastProvider from "@/components/ToastProvider";
import { PublicI18nProvider } from "@/context/PublicI18nProvider";
import {
  SYSTEM_THEME_COOKIE,
  THEME_COOKIE,
  htmlLang,
  parseLanguage,
  parseResolvedThemeMode,
  parseThemeMode,
  resolveThemeMode,
} from "@/utils/preferences";

const inter = Inter({
  subsets: ["latin"],
  weight: ["400", "500", "600", "700"],
  variable: "--font-inter",
  display: "swap",
});

const poppins = Poppins({
  subsets: ["latin"],
  weight: ["500", "600", "700"],
  variable: "--font-poppins",
  display: "swap",
});

export const metadata: Metadata = {
  title: `${BRANDING.appName} - Sistema de Gestão Jurídica`,
  applicationName: BRANDING.appName,
  icons: { icon: [{ url: logoSrc, type: "image/png" }], apple: logoSrc },
  description:
    "Sistema de gestão jurídica para advogados e escritórios de advocacia, com controle de clientes, processos e prazos.",
};

export default async function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const headersList = await headers();
  const locale = parseLanguage(headersList.get("x-locale"));
  const cookieStore = await cookies();
  const themeMode = parseThemeMode(cookieStore.get(THEME_COOKIE)?.value);
  const resolvedMode = resolveThemeMode(
    themeMode,
    parseResolvedThemeMode(cookieStore.get(SYSTEM_THEME_COOKIE)?.value),
  );

  return (
    <html
      lang={htmlLang(locale)}
      data-theme={resolvedMode}
      className={`${inter.variable} ${poppins.variable}${resolvedMode === "dark" ? " dark" : ""}`}
    >
      <body style={{ margin: 0 }}>
        <ThemeRegistry initialThemeMode={themeMode} initialResolvedMode={resolvedMode}>
          <LanguageProvider initialLocale={locale}>
            <AuthProvider>
              <PublicI18nProvider>
                <NotificationsProvider>
                  <Box display="flex" flexDirection="column" minHeight="100vh">
                    <Box component="main" flex={1}>
                      <AuthGate>{children}</AuthGate>
                    </Box>
                  </Box>

                  <ToastProvider />
                </NotificationsProvider>
              </PublicI18nProvider>
            </AuthProvider>
          </LanguageProvider>
        </ThemeRegistry>
      </body>
    </html>
  );
}
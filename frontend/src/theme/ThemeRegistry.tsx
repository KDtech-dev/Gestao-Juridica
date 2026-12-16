"use client";

import * as React from "react";
import { CacheProvider } from "@emotion/react";
import createCache from "@emotion/cache";
import { ThemeProvider, CssBaseline, createTheme } from "@mui/material";
import { LocalizationProvider } from "@mui/x-date-pickers/LocalizationProvider";
import { AdapterDateFns } from "@mui/x-date-pickers/AdapterDateFns";
import { useServerInsertedHTML } from "next/navigation";
import type { EmotionCache } from "@emotion/cache";
import { ptBR } from "date-fns/locale/pt-BR";
import {
  getResolvedThemeSnapshot,
  getThemeModeSnapshot,
  rememberSystemTheme,
  saveThemeMode,
  subscribePreferences,
  type ResolvedThemeMode,
  type ThemeMode,
} from "@/utils/preferences";

export type { ThemeMode };

type ThemeModeContextValue = {
  themeMode: ThemeMode;
  setThemeMode: (mode: ThemeMode) => void;
};

const ThemeModeContext = React.createContext<ThemeModeContextValue | undefined>(
  undefined,
);

export function useThemeMode() {
  const context = React.useContext(ThemeModeContext);

  if (!context) {
    throw new Error("useThemeMode deve ser usado dentro de ThemeRegistry.");
  }

  return context;
}

export default function ThemeRegistry({
  children,
  initialThemeMode = "system",
  initialResolvedMode = "light",
}: {
  children: React.ReactNode;
  initialThemeMode?: ThemeMode;
  initialResolvedMode?: ResolvedThemeMode;
}) {
  const themeMode = React.useSyncExternalStore(
    subscribePreferences,
    getThemeModeSnapshot,
    () => initialThemeMode,
  );

  const resolvedMode = React.useSyncExternalStore(
    subscribePreferences,
    getResolvedThemeSnapshot,
    () => initialResolvedMode,
  );

  const [{ cache, inserted }] = React.useState(() => {
    const cache = createCache({
      key: "mui",
      prepend: true,
    });

    cache.compat = true;

    const inserted: string[] = [];

    const prevInsert = cache.insert;

    cache.insert = (...args: Parameters<EmotionCache["insert"]>) => {
      const serialized = args[1];

      if (cache.inserted[serialized.name] === undefined) {
        inserted.push(serialized.name);
      }

      return prevInsert(...args);
    };

    return {
      cache,
      inserted,
    };
  });

  useServerInsertedHTML(() => (
    <style
      data-emotion={`mui ${inserted.join(" ")}`}
      dangerouslySetInnerHTML={{
        __html: Object.values(cache.inserted).join(" "),
      }}
    />
  ));

  React.useEffect(() => {
    if (themeMode === "system") rememberSystemTheme(resolvedMode);
    document.documentElement.setAttribute("data-theme", resolvedMode);
    document.documentElement.classList.toggle("dark", resolvedMode === "dark");
  }, [themeMode, resolvedMode]);

  const contextValue = React.useMemo(
    () => ({ themeMode, setThemeMode: saveThemeMode }),
    [themeMode],
  );

  const theme = React.useMemo(() => {
    const isDark = resolvedMode === "dark";

    return createTheme({
      palette: {
        mode: resolvedMode,

        primary: {
          main: "#2563eb",
        },

        secondary: {
          main: "#06b6d4",
        },

        background: isDark
          ? {
            default: "#111827",
            paper: "#1f2937",
          }
          : {
            default: "#f8fafc",
            paper: "#ffffff",
          },
      },

      typography: {
        fontFamily: "var(--font-inter), sans-serif",

        h1: {
          fontFamily: "var(--font-poppins), sans-serif",
          fontWeight: 700,
        },

        h2: {
          fontFamily: "var(--font-poppins), sans-serif",
          fontWeight: 700,
        },

        h3: {
          fontFamily: "var(--font-poppins), sans-serif",
          fontWeight: 600,
        },

        h4: {
          fontFamily: "var(--font-poppins), sans-serif",
          fontWeight: 600,
        },

        h5: {
          fontFamily: "var(--font-poppins), sans-serif",
          fontWeight: 600,
        },

        h6: {
          fontFamily: "var(--font-poppins), sans-serif",
          fontWeight: 600,
        },

        body1: {
          fontFamily: "var(--font-inter), sans-serif",
          fontWeight: 400,
          lineHeight: 1.6,
        },

        body2: {
          fontFamily: "var(--font-inter), sans-serif",
          fontWeight: 400,
          lineHeight: 1.5,
        },

        button: {
          fontFamily: "var(--font-inter), sans-serif",
          fontWeight: 600,
          textTransform: "none",
        },
      },

      components: {
        MuiCssBaseline: {
          styleOverrides: {
            body: {
              backgroundColor: isDark ? "#111827" : "#f8fafc",
            },
          },
        },
      },
    });
  }, [resolvedMode]);

  return (
    <CacheProvider value={cache}>
      <ThemeModeContext.Provider value={contextValue}>
        <ThemeProvider theme={theme}>
          <LocalizationProvider
            dateAdapter={AdapterDateFns}
            adapterLocale={ptBR}
          >
            <CssBaseline />

            {children}
          </LocalizationProvider>
        </ThemeProvider>
      </ThemeModeContext.Provider>
    </CacheProvider>
  );
}

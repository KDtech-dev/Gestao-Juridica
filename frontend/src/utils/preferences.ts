export type Language = "pt" | "en" | "es";
export type ThemeMode = "light" | "dark" | "system";
export type ResolvedThemeMode = "light" | "dark";

export const LANGUAGE_COOKIE = "idioma";
export const THEME_COOKIE = "tema";
export const SYSTEM_THEME_COOKIE = "tema_sistema";

const LEGACY_LANGUAGE_KEYS = ["idioma", "lawmanager-language"];
const LEGACY_THEME_KEY = "lawmanager-theme-mode";
const ONE_YEAR = 60 * 60 * 24 * 365;
const DARK_QUERY = "(prefers-color-scheme: dark)";

export const isLanguage = (value: unknown): value is Language =>
  value === "pt" || value === "en" || value === "es";

export const isThemeMode = (value: unknown): value is ThemeMode =>
  value === "light" || value === "dark" || value === "system";

export const parseLanguage = (value: unknown): Language => (isLanguage(value) ? value : "pt");

export const parseThemeMode = (value: unknown): ThemeMode => (isThemeMode(value) ? value : "system");

export const parseResolvedThemeMode = (value: unknown): ResolvedThemeMode =>
  value === "dark" ? "dark" : "light";

export const resolveThemeMode = (mode: ThemeMode, systemMode: ResolvedThemeMode): ResolvedThemeMode =>
  mode === "system" ? systemMode : mode;

export const htmlLang = (language: Language) => (language === "pt" ? "pt-BR" : language);

function readCookie(name: string): string | undefined {
  if (typeof document === "undefined") return undefined;
  const prefix = `${name}=`;
  const entry = document.cookie.split("; ").find((part) => part.startsWith(prefix));
  return entry ? decodeURIComponent(entry.slice(prefix.length)) : undefined;
}

function writeCookie(name: string, value: string) {
  document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=${ONE_YEAR}; samesite=lax`;
}

const listeners = new Set<() => void>();

const notify = () => listeners.forEach((listener) => listener());

export function subscribePreferences(listener: () => void) {
  listeners.add(listener);
  const media = window.matchMedia(DARK_QUERY);
  media.addEventListener("change", listener);

  return () => {
    listeners.delete(listener);
    media.removeEventListener("change", listener);
  };
}

export const getLanguageSnapshot = (): Language => parseLanguage(readCookie(LANGUAGE_COOKIE));

export const getThemeModeSnapshot = (): ThemeMode => parseThemeMode(readCookie(THEME_COOKIE));

export const getResolvedThemeSnapshot = (): ResolvedThemeMode =>
  resolveThemeMode(
    getThemeModeSnapshot(),
    window.matchMedia(DARK_QUERY).matches ? "dark" : "light",
  );

export function saveLanguage(language: Language) {
  writeCookie(LANGUAGE_COOKIE, language);
  document.documentElement.lang = htmlLang(language);
  notify();
}

export function saveThemeMode(mode: ThemeMode) {
  writeCookie(THEME_COOKIE, mode);
  notify();
}

export function rememberSystemTheme(mode: ResolvedThemeMode) {
  if (readCookie(SYSTEM_THEME_COOKIE) !== mode) writeCookie(SYSTEM_THEME_COOKIE, mode);
}

export function migrateLegacyPreferences() {
  let changed = false;

  const legacyLanguage = LEGACY_LANGUAGE_KEYS
    .map((key) => window.localStorage.getItem(key))
    .find(isLanguage);
  if (legacyLanguage && readCookie(LANGUAGE_COOKIE) === undefined) {
    writeCookie(LANGUAGE_COOKIE, legacyLanguage);
    document.documentElement.lang = htmlLang(legacyLanguage);
    changed = true;
  }
  LEGACY_LANGUAGE_KEYS.forEach((key) => window.localStorage.removeItem(key));

  const legacyTheme = window.localStorage.getItem(LEGACY_THEME_KEY);
  if (isThemeMode(legacyTheme) && readCookie(THEME_COOKIE) === undefined) {
    writeCookie(THEME_COOKIE, legacyTheme);
    changed = true;
  }
  window.localStorage.removeItem(LEGACY_THEME_KEY);

  if (changed) notify();
}

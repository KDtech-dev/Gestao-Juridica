"use client";
import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import { useRouter } from "next/navigation";
import { isAxiosError } from "axios";
import auth from "@/configs/auth";
import { getAxios, sessionHint } from "@/configs/axios";
import { getRouteByRole } from "@/utils/redirectByRole";

export type AuthUser = {
  id: number | string;
  name: string;
  email: string;
  roles: string[];
  permissions: string[];
  idioma?: "pt" | "en" | "es" | null;
  foto_perfil_url?: string | null;
};

type AuthContextValue = {
  user: AuthUser | null;
  loading: boolean;
  isAuthenticated: boolean;
  hasRole: (role: string) => boolean;
  hasPermission: (permission: string) => boolean;
  setAuth: (userData: AuthUser, remember?: boolean) => void;
  logout: () => Promise<boolean>;
  redirectByRole: () => void;
  refreshUser: (partial: Partial<AuthUser>) => void;
};

const AuthContext = createContext<AuthContextValue | undefined>(undefined);

function parseUser(raw: unknown): AuthUser | null {
  if (!raw || typeof raw !== "object") return null;
  try {
    const parsed = raw as Partial<AuthUser>;
    const roles = Array.isArray(parsed.roles)
      ? parsed.roles.map(String)
      : parsed.roles && typeof parsed.roles === "object"
        ? Object.values(parsed.roles as unknown as Record<string, unknown>).map(
            String,
          )
        : [];
    if (
      !parsed.id ||
      typeof parsed.name !== "string" ||
      typeof parsed.email !== "string"
    )
      return null;
    const idioma =
      parsed.idioma === "pt" || parsed.idioma === "en" || parsed.idioma === "es"
        ? parsed.idioma
        : null;
    return {
      id: parsed.id,
      name: parsed.name,
      email: parsed.email,
      roles,
      permissions: Array.isArray(parsed.permissions)
        ? parsed.permissions.map(String)
        : [],
      idioma,
      foto_perfil_url:
        typeof parsed.foto_perfil_url === "string" ? parsed.foto_perfil_url : null,
    };
  } catch {
    return null;
  }
}

async function endLegacySession() {
  const [tokenKey] = auth.legacyStorageKeys;
  const token =
    localStorage.getItem(tokenKey) ?? sessionStorage.getItem(tokenKey);

  auth.legacyStorageKeys.forEach((key) => {
    localStorage.removeItem(key);
    sessionStorage.removeItem(key);
  });

  if (!token) return;

  try {
    await getAxios().post(auth.logoutEndpoint, null, {
      headers: { Authorization: `Bearer ${token}` },
    });
  } catch (error) {
    console.warn("Sessão antiga não encerrada no servidor.", error);
  }
}

async function fetchProfile(): Promise<AuthUser | null> {
  const response = await getAxios().get("/profile");
  return parseUser(response.data?.data?.user ?? response.data?.user);
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const router = useRouter();
  const [user, setUser] = useState<AuthUser | null>(null);
  const [loading, setLoading] = useState(true);
  const sessionExpired = useRef(false);

  const expireSession = useCallback(() => {
    if (sessionExpired.current) return;
    sessionExpired.current = true;
    sessionHint.clear();
    setUser(null);
    setLoading(false);
    router.replace("/session-expired");
  }, [router]);

  useEffect(() => {
    window.addEventListener("app:session-expired", expireSession);
    return () => window.removeEventListener("app:session-expired", expireSession);
  }, [expireSession]);

  useEffect(() => {
    let active = true;
    let retryTimer: ReturnType<typeof setTimeout> | undefined;

    const loadSession = (attempt: number) => {
      fetchProfile()
        .then((profile) => {
          if (!active) return;
          setUser(profile);
          setLoading(false);
        })
        .catch((error) => {
          if (!active) return;
          if (isAxiosError(error) && error.response?.status === 401) return;
          if (attempt < 3) {
            retryTimer = setTimeout(() => loadSession(attempt + 1), 1500);
            return;
          }
          setUser(null);
          setLoading(false);
        });
    };

    void endLegacySession();

    if (sessionHint.exists()) {
      loadSession(1);
    } else {
      queueMicrotask(() => {
        if (active) setLoading(false);
      });
    }

    return () => {
      active = false;
      clearTimeout(retryTimer);
    };
  }, []);

  const isAuthenticated = !!user;

  const hasRole = useCallback(
    (role: string) => user?.roles?.includes(role) ?? false,
    [user],
  );

  const hasPermission = useCallback(
    (permission: string) => user?.permissions?.includes(permission) ?? false,
    [user],
  );

  const setAuth = useCallback((userData: AuthUser, remember = true) => {
    sessionExpired.current = false;
    sessionHint.start(remember);
    setUser(parseUser(userData));
    setLoading(false);
  }, []);

  const logout = useCallback(async () => {
    try {
      await getAxios({ timeoutMs: 5000 }).post(auth.logoutEndpoint);
      return true;
    } catch (error) {
      return isAxiosError(error) && error.response?.status === 401;
    } finally {
      sessionHint.clear();
      setUser(null);
      setLoading(false);
      router.replace("/");
    }
  }, [router]);

  const redirectByRole = useCallback(() => {
    if (!user) return;
    const route = getRouteByRole(user.roles);
    router.replace(route);
  }, [router, user]);

  const refreshUser = useCallback((partial: Partial<AuthUser>) => {
    setUser((prev) => (prev ? { ...prev, ...partial } : prev));
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({
      user,
      loading,
      isAuthenticated,
      hasRole,
      hasPermission,
      setAuth,
      logout,
      redirectByRole,
      refreshUser,
    }),
    [
      user,
      loading,
      isAuthenticated,
      hasRole,
      hasPermission,
      setAuth,
      logout,
      redirectByRole,
      refreshUser,
    ],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuthContext(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth deve ser usado com AuthProvider.");
  return ctx;
}

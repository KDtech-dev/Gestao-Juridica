import axios, { AxiosInstance } from "axios";
import auth from "./auth";
import { getPublicApiOrigin } from "./apiUrl";
import { getLanguageSnapshot } from "@/utils/preferences";

const envUrl = getPublicApiOrigin();
let API_BASE_URL: string;

if (typeof window === "undefined") {
  API_BASE_URL = envUrl
    ? `${envUrl.replace(/\/$/, "")}/api`
    : "http://127.0.0.1:8000/api";
} else {
  API_BASE_URL = envUrl ? `${envUrl.replace(/\/$/, "")}/api` : "/api";
}

export const authStorage = {
  get(): string | null {
    if (typeof window === "undefined") return null;
    return (
      localStorage.getItem(auth.storageTokenKeyName) ??
      sessionStorage.getItem(auth.storageTokenKeyName)
    );
  },
  set(token: string | null, remember = true): void {
    if (typeof window === "undefined") return;
    if (token) {
      const targetStorage = remember ? localStorage : sessionStorage;
      const otherStorage = remember ? sessionStorage : localStorage;

      targetStorage.setItem(auth.storageTokenKeyName, token);
      otherStorage.removeItem(auth.storageTokenKeyName);
    } else {
      localStorage.removeItem(auth.storageTokenKeyName);
      sessionStorage.removeItem(auth.storageTokenKeyName);
    }
  },
};

type AxiosOpts = {
  contentType?:
    | "application/json"
    | "multipart/form-data"
    | "formData"
    | string;
  timeoutMs?: number;
};

export const getAxios = ({
  contentType,
  timeoutMs,
}: AxiosOpts = {}): AxiosInstance => {
  const headers: Record<string, string> = {
    "Content-Type": "application/json",
  };

  if (contentType) {
    headers["Content-Type"] =
      contentType === "formData" ? "multipart/form-data" : contentType;
  }

  headers["X-Requested-With"] = "XMLHttpRequest";

  if (typeof document !== "undefined") {
    headers["X-Locale"] = getLanguageSnapshot();
  }

  const instance = axios.create({
    baseURL: API_BASE_URL,
    timeout: typeof timeoutMs === "number" ? timeoutMs : 10000,
    headers,
    withCredentials: true,
  });

  instance.interceptors.request.use((config) => {
    const token = authStorage.get();

    if (token) {
      config.headers = config.headers ?? {};
      config.headers.Authorization = `Bearer ${token}`;
    }

    return config;
  });

  instance.interceptors.response.use(
    (response) => response,
    (error) => {
      const authorization =
        error.config?.headers?.Authorization ??
        error.config?.headers?.get?.("Authorization");
      const isLoginRequest = String(error.config?.url ?? "").includes(
        "/auth/login",
      );

      if (
        error.response?.status === 401 &&
        Boolean(authorization) &&
        !isLoginRequest
      ) {
        authStorage.set(null);
        if (typeof window !== "undefined") {
          window.dispatchEvent(new Event("app:session-expired"));
        }
      }
      return Promise.reject(error);
    },
  );
  return instance;
};

export default getAxios();

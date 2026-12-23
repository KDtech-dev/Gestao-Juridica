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

const TEMPO_LIMITE_MS = 10_000;
const TEMPO_LIMITE_ENVIO_MS = 10 * 60_000;

const SESSION_MAX_AGE = 60 * 60 * 24 * 7;

export const sessionHint = {
  exists(): boolean {
    if (typeof document === "undefined") return false;
    return document.cookie
      .split("; ")
      .includes(`${auth.sessionCookieName}=1`);
  },
  start(remember: boolean): void {
    if (typeof document === "undefined") return;
    const duration = remember ? `; max-age=${SESSION_MAX_AGE}` : "";
    document.cookie = `${auth.sessionCookieName}=1; path=/; samesite=strict${duration}`;
  },
  clear(): void {
    if (typeof document === "undefined") return;
    document.cookie = `${auth.sessionCookieName}=; path=/; samesite=strict; max-age=0`;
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
    timeout:
      timeoutMs ??
      (headers["Content-Type"] === "multipart/form-data"
        ? TEMPO_LIMITE_ENVIO_MS
        : TEMPO_LIMITE_MS),
    headers,
    withCredentials: true,
  });

  instance.interceptors.response.use(
    (response) => response,
    (error) => {
      const url = String(error.config?.url ?? "");
      const isSessionRequest =
        url.includes(auth.loginEndpoint) || url.includes(auth.logoutEndpoint);

      if (
        error.response?.status === 401 &&
        !isSessionRequest &&
        sessionHint.exists()
      ) {
        sessionHint.clear();
        window.dispatchEvent(new Event("app:session-expired"));
      }
      return Promise.reject(error);
    },
  );
  return instance;
};

export default getAxios();

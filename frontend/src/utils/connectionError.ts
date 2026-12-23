import { isAxiosError } from "axios";

export function connectionErrorKey(error: unknown): string | null {
  if (!isAxiosError(error) || error.response) return null;

  if (error.code === "ECONNABORTED" || error.code === "ETIMEDOUT") {
    return "common.connection.timeout";
  }

  return error.code === "ERR_NETWORK" ? "common.connection.unavailable" : null;
}

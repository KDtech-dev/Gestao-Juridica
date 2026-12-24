import { useCallback } from "react";
import { useTranslations } from "next-intl";
import { isAxiosError } from "axios";
import { connectionErrorKey } from "@/utils/connectionError";
import { translateMessageKey } from "@/utils/translateMessageKey";

type ApiErrorPayload = {
  errors?: Record<string, string | string[]>;
  message?: string;
};

export function useApiErrorTranslator() {
  const t = useTranslations();

  return useCallback((error: unknown): string => {
    const connectionKey = connectionErrorKey(error);
    if (connectionKey) return t(connectionKey);

    const data = isAxiosError<ApiErrorPayload>(error) ? error.response?.data : undefined;

    if (!data) return "";

    if (data.errors) {
      const messages = Object.values(data.errors)
        .flat()
        .map((key) => translateMessageKey(t, String(key)));

      return messages.join("\n");
    }

    if (data.message) {
      return translateMessageKey(t, data.message);
    }

    return "";
  }, [t]);
}

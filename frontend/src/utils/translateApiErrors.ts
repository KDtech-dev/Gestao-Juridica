import { useCallback } from "react";
import { useTranslations } from "next-intl";
import { isAxiosError } from "axios";

type ApiErrorPayload = {
  errors?: Record<string, string | string[]>;
  message?: string;
};

export function useApiErrorTranslator() {
  const t = useTranslations();

  return useCallback((error: unknown): string => {
    const data = isAxiosError<ApiErrorPayload>(error) ? error.response?.data : undefined;

    if (!data) return "";

    if (data.errors) {
      const messages = Object.values(data.errors)
        .flat()
        .map((key) => {
          try {
            return t(key as string);
          } catch {
            return key;
          }
        });

      return messages.join("\n");
    }

    if (data.message) {
      try {
        return t(data.message);
      } catch {
        return data.message;
      }
    }

    return "";
  }, [t]);
}

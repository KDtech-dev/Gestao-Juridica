import type { useTranslations } from "next-intl";

type Translator = ReturnType<typeof useTranslations>;

const MESSAGE_KEY_PATTERN = /^[a-z][a-zA-Z0-9_]*(\.[a-zA-Z0-9_*]+)+$/;
const VALIDATION_KEY_PATTERN = /^validation\.(.+)\.([a-z_]+)$/;

function humanize(field: string): string {
  const text = field.replace(/_/g, " ").trim();
  return text.charAt(0).toUpperCase() + text.slice(1);
}

function fieldLabel(t: Translator, fieldPath: string): string {
  const lastSegment = fieldPath.split(".").pop() ?? fieldPath;

  for (const candidate of [fieldPath, lastSegment]) {
    const key = `validation.fields.${candidate}`;
    if (t.has(key)) return t(key);
  }

  return humanize(lastSegment);
}

export function translateMessageKey(t: Translator, message: string): string {
  const trimmed = message.trim();

  if (!MESSAGE_KEY_PATTERN.test(trimmed)) return message;
  if (t.has(trimmed)) return t(trimmed);

  const match = VALIDATION_KEY_PATTERN.exec(trimmed);
  if (!match) return message;

  const [, fieldPath, rule] = match;
  const field = fieldLabel(t, fieldPath);
  const genericKey = `validation.generic.${rule}`;

  return t.has(genericKey)
    ? t(genericKey, { field })
    : t("validation.generic.invalid", { field });
}

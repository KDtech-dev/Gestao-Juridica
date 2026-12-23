const onlyDigits = (value: string) => value.replace(/\D/g, "");

export function isValidCpf(value: string): boolean {
  const cpf = onlyDigits(value);
  if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) return false;

  for (let position = 9; position < 11; position++) {
    let sum = 0;
    for (let index = 0; index < position; index++) {
      sum += Number(cpf[index]) * (position + 1 - index);
    }
    if (Number(cpf[position]) !== ((10 * sum) % 11) % 10) return false;
  }

  return true;
}

export const normalizeDocument = (value: string = "") =>
  value.toUpperCase().replace(/[^0-9A-Z]/g, "");

export function isValidCnpj(value: string): boolean {
  const cnpj = normalizeDocument(value);
  if (!/^[0-9A-Z]{12}\d{2}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) return false;

  const weights = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
  for (const length of [12, 13]) {
    const used = weights.slice(weights.length - length);
    const sum = used.reduce(
      (total, weight, index) => total + (cnpj.charCodeAt(index) - 48) * weight,
      0,
    );
    const remainder = sum % 11;
    if (Number(cnpj[length]) !== (remainder < 2 ? 0 : 11 - remainder)) return false;
  }

  return true;
}

export function isValidCpfOuCnpj(value: string): boolean {
  const document = normalizeDocument(value);
  if (/^\d{11}$/.test(document)) return isValidCpf(document);
  if (document.length === 14) return isValidCnpj(document);
  return false;
}

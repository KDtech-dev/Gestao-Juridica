export const ANEXOS_POR_ENVIO = 10;
export const ANEXO_TAMANHO_MAXIMO = 10 * 1024 * 1024;
export const ENVIO_TAMANHO_MAXIMO = 95_000_000;

export const somarTamanhos = (arquivos: (File | null | undefined)[]) =>
  arquivos.reduce((total, arquivo) => total + (arquivo?.size ?? 0), 0);

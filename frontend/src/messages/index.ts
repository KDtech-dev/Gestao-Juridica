import en from "./en.json";
import es from "./es.json";
import pt from "./pt.json";

type Mensagens = Record<string, unknown>;

const ehObjeto = (valor: unknown): valor is Mensagens =>
  typeof valor === "object" && valor !== null && !Array.isArray(valor);

export function comReserva(reserva: Mensagens, idioma: Mensagens): Mensagens {
  const resultado: Mensagens = { ...reserva };

  for (const [chave, valor] of Object.entries(idioma)) {
    const base = resultado[chave];
    resultado[chave] = ehObjeto(base) && ehObjeto(valor) ? comReserva(base, valor) : valor;
  }

  return resultado;
}

export const mensagens = {
  pt,
  en: comReserva(pt, en) as typeof pt,
  es: comReserva(pt, es) as typeof pt,
};

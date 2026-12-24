export const officeName: string = "";
export const officeCnpj: string = "";
export const institutionalEmail = "contato@kdtech.dev";
export const institutionalPhone = "5533999377986";

export const institutionalWhatsappHref = (message: string) =>
  `https://wa.me/${institutionalPhone}?text=${encodeURIComponent(message)}`;

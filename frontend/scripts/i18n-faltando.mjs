import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const pasta = join(dirname(fileURLToPath(import.meta.url)), "..", "src", "messages");
const ler = (idioma) => JSON.parse(readFileSync(join(pasta, `${idioma}.json`), "utf8"));

const chaves = (objeto, prefixo = "") =>
  Object.entries(objeto).flatMap(([chave, valor]) => {
    const caminho = prefixo ? `${prefixo}.${chave}` : chave;
    return valor && typeof valor === "object" && !Array.isArray(valor) ? chaves(valor, caminho) : [caminho];
  });

const referencia = chaves(ler("pt"));
let total = 0;

for (const idioma of ["en", "es"]) {
  const existentes = new Set(chaves(ler(idioma)));
  const faltando = referencia.filter((chave) => !existentes.has(chave));
  total += faltando.length;
  console.log(`${idioma}.json: ${faltando.length} chave(s) do pt.json sem tradução`);
  for (const chave of faltando) console.log(`  ${chave}`);
}

if (total === 0) console.log("Nenhuma chave faltando.");

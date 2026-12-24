#!/usr/bin/env bash
set -euo pipefail
umask 077

if [[ $# -ne 3 ]]; then
  echo "Uso: $0 /pasta/do/backup banco_vazio /pasta/vazia" >&2
  exit 2
fi

backup="$(cd "$1" && pwd -P)"
banco="$2"
mkdir -p "$3"
pasta="$(cd "$3" && pwd -P)"

[[ "$banco" =~ ^[A-Za-z0-9_-]+$ ]] || { echo "Nome de banco inválido." >&2; exit 2; }
[[ -z "$(ls -A "$pasta")" ]] || { echo "A pasta de destino não está vazia: $pasta" >&2; exit 1; }
(cd "$backup" && sha256sum --check --quiet SHA256SUMS)

cd "$(dirname "${BASH_SOURCE[0]}")/.."
credenciais="$(mktemp)"
trap 'rm -f "$credenciais"' EXIT
php scripts/mysql-cnf.php > "$credenciais"
cliente=(mysql --defaults-extra-file="$credenciais" --default-character-set=utf8mb4)

tabelas="$("${cliente[@]}" -N -e "select count(*) from information_schema.tables where table_schema = '$banco'")"
existe="$("${cliente[@]}" -N -e "select count(*) from information_schema.schemata where schema_name = '$banco'")"
[[ "$existe" == 1 ]] || { echo "O banco $banco não existe; crie-o vazio antes." >&2; exit 1; }
[[ "$tabelas" == 0 ]] || { echo "O banco $banco não está vazio; nada foi alterado." >&2; exit 1; }

zcat "$backup/banco.sql.gz" | "${cliente[@]}" "$banco"
tar -xzf "$backup/arquivos.tar.gz" -C "$pasta"

for tabela in users clientes casos compromissos publicacoes anexos; do
  printf '%s: %s\n' "$tabela" "$("${cliente[@]}" -N -e "select count(*) from \`$tabela\`" "$banco")"
done
printf 'arquivos: %s\n' "$(find "$pasta" -type f | wc -l)"

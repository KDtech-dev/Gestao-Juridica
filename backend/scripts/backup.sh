#!/usr/bin/env bash
set -euo pipefail
umask 077

destino="${1:-${BACKUP_DIR:-}}"
retencao="${BACKUP_RETENCAO_DIAS:-14}"
minimo=3

if [[ -z "$destino" || ! "$retencao" =~ ^[0-9]+$ ]]; then
  echo "Uso: BACKUP_RETENCAO_DIAS=14 $0 /pasta/de/backups" >&2
  exit 2
fi

cd "$(dirname "${BASH_SOURCE[0]}")/.."
raiz="$(pwd -P)"
mkdir -p "$destino"
destino="$(cd "$destino" && pwd -P)"

if [[ "$destino/" == "$raiz/"* ]]; then
  echo "A pasta de backups precisa ficar fora do backend." >&2
  exit 2
fi

exec 9>"$destino/.trava"
flock -n 9 || { echo "Já existe um backup em andamento." >&2; exit 1; }

nome="$(date -u +%Y-%m-%d_%H%M%S)"
parcial="$destino/.parcial-$nome"
credenciais="$(mktemp)"
trap 'rm -f "$credenciais"; rm -rf "$parcial"' EXIT

php scripts/mysql-cnf.php > "$credenciais"
banco="$(php scripts/mysql-cnf.php --banco)"
mkdir "$parcial"

mysqldump --defaults-extra-file="$credenciais" --single-transaction --quick --no-tablespaces \
  --routines --triggers --hex-blob --default-character-set=utf8mb4 "$banco" | gzip > "$parcial/banco.sql.gz"
zcat "$parcial/banco.sql.gz" | tail -n 1 | grep -q '^-- Dump completed' || {
  echo "O dump do banco ficou incompleto." >&2
  exit 1
}

pastas=(storage/app)
[[ -d whatsapp/storage/auth ]] && pastas+=(whatsapp/storage/auth)
tar -czf "$parcial/arquivos.tar.gz" "${pastas[@]}"

(cd "$parcial" && sha256sum banco.sql.gz arquivos.tar.gz > SHA256SUMS)
mv "$parcial" "$destino/$nome"

mapfile -t antigos < <(find "$destino" -mindepth 1 -maxdepth 1 -type d -regextype posix-extended \
  -regex '.*/[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{6}' -printf '%f\n' | sort -r | tail -n +$((minimo + 1)))
corte="$(date -u -d "-$retencao days" +%Y-%m-%d_%H%M%S)"
for antigo in "${antigos[@]}"; do
  if [[ "$antigo" < "$corte" ]]; then
    rm -rf "${destino:?}/$antigo"
  fi
done

echo "$destino/$nome"

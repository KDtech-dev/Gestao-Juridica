#!/usr/bin/env bash
set -euo pipefail

referencia="${1:-}"
if [[ -z "$referencia" || -z "${BACKUP_DIR:-}" ]]; then
  echo "Uso: BACKUP_DIR=/pasta/de/backups [USUARIO_WEB=www-data] [SERVICOS=\"a.service b.service\"] $0 origin/main" >&2
  exit 2
fi

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
cd "$raiz"

como_web() {
  if [[ -n "${USUARIO_WEB:-}" && "$USUARIO_WEB" != "$(id -un)" ]]; then
    sudo -n -u "$USUARIO_WEB" -- "$@"
  else
    "$@"
  fi
}

como_web true || { echo "Sem permissão de sudo para agir como $USUARIO_WEB; nada foi feito." >&2; exit 1; }

exec 9>"$(git rev-parse --absolute-git-dir)/publicacao.lock"
flock -n 9 || { echo "Já existe uma publicação em andamento." >&2; exit 1; }

[[ -f backend/.env ]] || { echo "Falta backend/.env." >&2; exit 1; }
[[ -z "$(git status --porcelain --untracked-files=no)" ]] || { echo "Há alterações locais; nada foi feito." >&2; exit 1; }

git fetch origin
anterior="$(git rev-parse HEAD)"
novo="$(git rev-parse --verify "$referencia^{commit}")"
git merge-base --is-ancestor "$anterior" "$novo" || { echo "$referencia não é continuação da versão atual; nada foi feito." >&2; exit 1; }

(cd backend && como_web php artisan down --retry=60)
if ! copia="$(como_web backend/scripts/backup.sh "$BACKUP_DIR")"; then
  (cd backend && como_web php artisan up)
  echo "O backup falhou; nada foi publicado e o sistema voltou ao ar." >&2
  exit 1
fi
echo "Backup: $copia"

ao_falhar() {
  echo "A publicação falhou e o sistema segue em manutenção." >&2
  echo "Versão anterior: $anterior" >&2
  echo "Backup: $copia" >&2
}
trap ao_falhar ERR

git merge --ff-only "$novo"

cd "$raiz/backend"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
como_web php artisan migrate --force
como_web php artisan config:cache
como_web php artisan route:cache
como_web php artisan view:cache

cd "$raiz/backend/whatsapp"
npm ci --omit=dev

cd "$raiz/frontend"
npm ci
npm run build

cd "$raiz/backend"
como_web php artisan queue:restart
if [[ -n "${SERVICOS:-}" ]]; then
  read -r -a servicos <<< "$SERVICOS"
  sudo -n systemctl restart "${servicos[@]}"
fi
como_web php artisan up
trap - ERR

echo "Publicado: $novo"
for _ in 1 2 3 4 5 6 7 8 9; do
  if como_web php artisan sistema:verificar-saude; then
    exit 0
  fi
  sleep 10
done
echo "O sistema está no ar, mas a verificação encontrou problemas." >&2
exit 1

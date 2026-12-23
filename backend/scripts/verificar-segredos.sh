#!/usr/bin/env bash
set -euo pipefail

cd "${1:-$(git rev-parse --show-toplevel)}"

falhou=0
padroes=(
  '-----BEGIN [A-Z ]*PRIVATE KEY-----'
  '(^|[^A-Z_])APP_KEY *= *["'"'"']?base64:[A-Za-z0-9+/]{40,}'
  '(^|[^A-Za-z0-9])re_[A-Za-z0-9]{6,}_[A-Za-z0-9]{16,}'
  '(ghp|gho|ghs|github_pat)_[A-Za-z0-9_]{30,}'
  'AKIA[0-9A-Z]{16}'
  '(^|[^A-Za-z0-9])sk_live_[A-Za-z0-9]{16,}'
)

for padrao in "${padroes[@]}"; do
  if arquivos=$(git grep -lIE -e "$padrao" -- . ':!backend/tests/Feature/VerificarSegredosTest.php'); then
    echo "Possível segredo em:"
    echo "$arquivos"
    falhou=1
  fi
done

proibidos=$(git ls-files | grep -E '(^|/)(\.env(\..+)?|id_(rsa|ed25519|ecdsa)|.+\.(pem|p12|pfx))$' | grep -vE '(^|/)\.env\.example$' || true)

if [ -n "$proibidos" ]; then
  echo "Arquivos que não podem ser versionados:"
  echo "$proibidos"
  falhou=1
fi

[ "$falhou" -eq 0 ] && echo "Nenhum segredo encontrado nos arquivos versionados."
exit "$falhou"

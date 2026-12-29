#!/usr/bin/env bash
# Publica a versão que está em mt-track.php. Os sites com o plugin a instalam sozinhos.
# Uso: bin/release.sh "O que mudou"
set -euo pipefail
cd "$(dirname "$0")/.."

notes="${1:?Informe o que mudou nesta versão}"
header() { sed -n "s/^ \* $1: *//p" mt-track.php | tr -d '\r'; }
version="$(header Version)"

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Versão inválida: $version"; exit 1; }
grep -q "define( 'MT_TRACK_VERSION', '$version' );" mt-track.php || { echo "MT_TRACK_VERSION diferente do cabeçalho ($version)"; exit 1; }
[[ -z "$(git status --porcelain)" ]] || { echo "Há mudanças sem commit"; exit 1; }
[[ "$(git branch --show-current)" == main ]] || { echo "Publique a partir da branch main"; exit 1; }
git fetch --quiet --tags origin
! git rev-parse -q --verify "refs/tags/v$version" >/dev/null || { echo "A versão $version já foi publicada"; exit 1; }

out="$(mktemp -d)"
trap 'rm -rf "$out"' EXIT
git archive --format=zip --prefix=mt-track/ -o "$out/mt-track.zip" HEAD
printf '{"version":"%s","tested":"%s","requires":"%s","requires_php":"%s"}\n' \
  "$version" "$(header 'Tested up to')" "$(header 'Requires at least')" "$(header 'Requires PHP')" > "$out/update.json"

git push origin main
gh release create "v$version" "$out/mt-track.zip" "$out/update.json" \
  --target "$(git rev-parse HEAD)" --title "v$version" --notes "$notes" --latest

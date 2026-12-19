#!/usr/bin/env bash
#
# Schreibt die laufende Version nach writable/version.json — die EINZIGE
# Quelle, die die App für die Versionsanzeige liest (App\Libraries\AppVersion).
# Läuft auf dem Host (braucht git, kein PHP). Wird von scripts/deploy.sh
# aufgerufen; lokal kann man es nach einem Checkout auch direkt ausführen.
#
#   version  = git describe --tags --always --dirty
#              exakter Release-Tag → "v1.0.0"
#              Commits danach      → "v1.0.0-3-gabc1234"
#              noch kein Tag       → "abc1234"
#   commit   = voller Commit-Hash
#   datum    = Commit-Datum (ISO 8601)

set -euo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ZIEL="$REPO_DIR/writable/version.json"

command -v git >/dev/null || { echo "FEHLER: git nicht gefunden" >&2; exit 1; }

VERSION="$(git -C "$REPO_DIR" describe --tags --always --dirty --match 'v[0-9]*')"
COMMIT="$(git -C "$REPO_DIR" rev-parse HEAD)"
DATUM="$(git -C "$REPO_DIR" show -s --format=%cI HEAD)"

# Atomar schreiben (tmp + mv), damit ein Request nie eine halbe Datei liest
TMP="$(mktemp "$REPO_DIR/writable/.version.XXXXXX")"
printf '{"version":"%s","commit":"%s","datum":"%s"}\n' "$VERSION" "$COMMIT" "$DATUM" > "$TMP"
chmod 644 "$TMP"
mv "$TMP" "$ZIEL"

echo "Version gestempelt: $VERSION ($COMMIT)"

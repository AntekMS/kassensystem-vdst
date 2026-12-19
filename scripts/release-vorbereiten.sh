#!/usr/bin/env bash
#
# Bereitet ein Release vor: berechnet die nächste Version nach SemVer und
# schreibt CHANGELOG.md um ([Unreleased] → [X.Y.Z] - Datum, neuer leerer
# [Unreleased]-Abschnitt, Vergleichslinks). Committet und taggt NICHT — das
# macht der Release-Workflow (.github/workflows/release.yml).
#
#   ./scripts/release-vorbereiten.sh patch|minor|major [notizen-datei]
#
# Ausgabe (stdout, letzte Zeile): die neue Version, z.B. "v1.2.0".
# Die Release-Notizen (Inhalt des bisherigen [Unreleased]-Abschnitts) landen
# in der optionalen notizen-datei — daraus baut der Workflow das GitHub-Release.

set -euo pipefail

STUFE="${1:-}"
NOTIZEN="${2:-/dev/null}"
REPO_DIR="$(git rev-parse --show-toplevel)"
CHANGELOG="$REPO_DIR/CHANGELOG.md"

fehler() { echo "FEHLER: $*" >&2; exit 1; }

case "$STUFE" in
    patch|minor|major) ;;
    *) fehler "Aufruf: $0 patch|minor|major [notizen-datei]" ;;
esac
[ -f "$CHANGELOG" ] || fehler "CHANGELOG.md fehlt"

# ---- Nächste Version --------------------------------------------------------
# Nur echte Releases vX.Y.Z (ein v1.3.0-rc1 würde sonst die Rechnung sprengen)
LETZTE="$(git -C "$REPO_DIR" tag --list 'v*' --sort=-version:refname \
    | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sed -n 1p || true)"
BASIS="${LETZTE:-v0.0.0}"
IFS=. read -r MAJOR MINOR PATCH <<< "${BASIS#v}"

case "$STUFE" in
    major) MAJOR=$((MAJOR + 1)); MINOR=0; PATCH=0 ;;
    minor) MINOR=$((MINOR + 1)); PATCH=0 ;;
    patch) PATCH=$((PATCH + 1)) ;;
esac
NEU="v$MAJOR.$MINOR.$PATCH"
NEU_NR="${NEU#v}"

git -C "$REPO_DIR" rev-parse --verify --quiet "refs/tags/$NEU" >/dev/null \
    && fehler "Tag $NEU existiert schon"

# ---- Release-Notizen aus [Unreleased] ---------------------------------------
grep -q '^## \[Unreleased\]' "$CHANGELOG" || fehler "CHANGELOG.md hat keinen Abschnitt '## [Unreleased]'"

INHALT="$(awk '
    /^## \[Unreleased\]/ { drin = 1; next }
    drin && /^## \[/     { exit }
    drin && /^\[[^]]+\]: / { exit }
    drin                 { print }
' "$CHANGELOG")"

# Leere Releases verhindern: es muss mindestens ein Eintrag ("- …") drinstehen
grep -q '^[[:space:]]*- ' <<< "$INHALT" \
    || fehler "Abschnitt [Unreleased] in CHANGELOG.md ist leer — erst die Änderungen eintragen"

printf '%s\n' "$INHALT" | sed -e '/./,$!d' > "$NOTIZEN"

# ---- CHANGELOG umschreiben --------------------------------------------------
URL="$(git -C "$REPO_DIR" remote get-url origin)"
URL="${URL%.git}"
URL="${URL/git@github.com:/https://github.com/}"

DATUM="$(date +%Y-%m-%d)"
if [ -n "$LETZTE" ]; then
    VERGLEICH="[$NEU_NR]: $URL/compare/$LETZTE...$NEU"
else
    VERGLEICH="[$NEU_NR]: $URL/releases/tag/$NEU"
fi

TMP="$(mktemp)"
awk -v neu="$NEU_NR" -v datum="$DATUM" -v url="$URL" -v tag="$NEU" -v vergleich="$VERGLEICH" '
    /^## \[Unreleased\]/ {
        print
        print ""
        print "## [" neu "] - " datum
        next
    }
    /^\[Unreleased\]: / {
        print "[Unreleased]: " url "/compare/" tag "...HEAD"
        print vergleich
        links = 1
        next
    }
    { print }
    END {
        if (!links) {
            print ""
            print "[Unreleased]: " url "/compare/" tag "...HEAD"
            print vergleich
        }
    }
' "$CHANGELOG" > "$TMP"
mv "$TMP" "$CHANGELOG"

echo "$NEU"

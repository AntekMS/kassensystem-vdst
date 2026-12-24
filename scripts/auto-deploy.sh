#!/usr/bin/env bash
#
# Holt neue Releases automatisch auf den Server (Pull-Prinzip). Läuft per
# Cron alle 5 Minuten auf dem HOST; den Cron-Eintrag legt
# scripts/server-einrichten.sh an.
#
# Ablauf: neuesten Tag vX.Y.Z holen → nur wenn er den laufenden Stand
# ENTHÄLT (nie zurück) UND auf GitHub als Release veröffentlicht ist (das
# macht nur der Release-Workflow, nachdem die Tests grün waren) →
# scripts/deploy.sh aus GENAU diesem Release ausführen.
#
# „Laufender Stand" = writable/deploy/laufend (Commit, den deploy.sh nach
# ERFOLG schreibt), nie einfach HEAD: nach einem gescheiterten Deploy oder
# einem manuellen `git checkout` ohne Deploy steht HEAD schon auf dem neuen
# Tag, obwohl Image, Migrationen und Stempel fehlen. Fehlt die Datei, gilt
# nur der Commit aus dem Versionsstempel (schreibt auch nur ein erfolgreicher
# Deploy); sonst ist der Stand unbekannt und das Release wird deployt. Kein Server-Zugang von außen nötig, keine
# Secrets bei GitHub, funktioniert auch hinter einem Router (nur ausgehend).
#
# Ruhig, wenn es nichts zu tun gibt (Cron mailt nur bei Ausgabe).
#
# Steuerung:
#   .deploy-pause            vorhanden → nichts automatisch deployen
#                            (z.B. nach einem Rollback, docs/DEPLOY.md)
#   .deploy.env              DB_PASS=… (chmod 600, git-/docker-ignoriert)
#   writable/deploy/         Status: fehlgeschlagene Versionen werden nicht
#                            alle 5 Minuten erneut versucht

set -euo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_DIR"

STATUS_DIR="$REPO_DIR/writable/deploy"
mkdir -p "$STATUS_DIR"

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

# Nur ein Lauf gleichzeitig (ein Deploy kann länger als 5 Minuten dauern).
# flock (util-linux) auf dem Linux-Server; mkdir-Sperre als Ausweichweg
if command -v flock >/dev/null; then
    exec 9>"$STATUS_DIR/.lock"
    flock -n 9 || exit 0
else
    mkdir "$STATUS_DIR/.lock.d" 2>/dev/null || exit 0
    trap 'rmdir "$STATUS_DIR/.lock.d"' EXIT
fi

[ -f "$REPO_DIR/.deploy-pause" ] && exit 0

if [ -f "$REPO_DIR/.deploy.env" ]; then
    set -a
    # shellcheck disable=SC1091
    . "$REPO_DIR/.deploy.env"
    set +a
fi

# GitHub kurz nicht erreichbar → still beim nächsten Lauf erneut versuchen
# (sonst käme bei gesetztem MAILTO alle 5 Minuten eine Fehlermail)
git fetch --quiet --tags origin 2>/dev/null || exit 0

# Nur echte Releases vX.Y.Z (keine -rc1 o.ä.); sed liest bis zum Ende, damit
# kein vorzeitig geschlossenes Rohr unter pipefail einen Fehler vortäuscht
NEUESTER="$(git tag --list 'v*' --sort=-version:refname \
    | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sed -n 1p || true)"
[ -n "$NEUESTER" ] || exit 0
ZIEL="$(git rev-parse "$NEUESTER^{commit}")"

if [ -f "$STATUS_DIR/laufend" ]; then
    LAUFEND="$(cat "$STATUS_DIR/laufend")"
else
    LAUFEND="$(sed -n 's/.*"commit":"\([0-9a-f]\{40\}\)".*/\1/p' "$REPO_DIR/writable/version.json" 2>/dev/null || true)"
fi
[ -n "$LAUFEND" ] && [ "$LAUFEND" = "$ZIEL" ] && exit 0

# Schon einmal gescheitert → nicht in Dauerschleife erneut versuchen
[ -f "$STATUS_DIR/fehlgeschlagen-$NEUESTER" ] && exit 0

# Nie zurück und nie seitwärts: nur deployen, wenn der Tag den laufenden
# Stand enthält (bei unbekanntem Stand: den ausgecheckten Code), z.B. nicht
# nach einem Checkout von origin/small, das neuer ist als der letzte Tag.
# Einmal melden, dann still.
BASIS="${LAUFEND:-$(git rev-parse HEAD)}"
if ! git merge-base --is-ancestor "$BASIS" "$ZIEL" 2>/dev/null; then
    if [ ! -f "$STATUS_DIR/uebersprungen-$NEUESTER" ]; then
        touch "$STATUS_DIR/uebersprungen-$NEUESTER"
        log "$NEUESTER enthält den laufenden Stand ($(git rev-parse --short "$BASIS")) nicht" \
            "— kein automatischer Deploy (wäre ein Rückschritt). Manuell: ./scripts/deploy.sh <tag>"
    fi
    exit 0
fi

# Freigabe: nur veröffentlichte GitHub-Releases (kein Entwurf, keine Vorabversion)
URL="$(git remote get-url origin)"
URL="${URL%.git}"
SLUG="${URL#*github.com[:/]}"
RELEASE="$(curl -fsS --max-time 20 "https://api.github.com/repos/$SLUG/releases/tags/$NEUESTER" 2>/dev/null || true)"
if ! grep -q '"draft": *false' <<< "$RELEASE" \
    || ! grep -q '"prerelease": *false' <<< "$RELEASE"; then
    exit 0
fi

log "Neue Version $NEUESTER gefunden (läuft: $( [ -n "$LAUFEND" ] && git describe --tags --always "$LAUFEND" || echo unbekannt)) — Deploy startet"

# deploy.sh aus dem ZIEL-Release ausführen, damit dessen Logik gilt
if bash <(git show "$NEUESTER:scripts/deploy.sh") "$NEUESTER"; then
    log "Deploy $NEUESTER erfolgreich"
else
    touch "$STATUS_DIR/fehlgeschlagen-$NEUESTER"
    log "Deploy $NEUESTER FEHLGESCHLAGEN — kein erneuter Versuch für diese Version." \
        "Nach Klärung: rm $STATUS_DIR/fehlgeschlagen-$NEUESTER"
    exit 1
fi

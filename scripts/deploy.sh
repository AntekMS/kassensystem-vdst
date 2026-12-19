#!/usr/bin/env bash
#
# Deploy des VDSt-Kassensystems auf dem Server (Docker-Setup) — ohne
# Datenverlust. Läuft auf dem HOST im Repo-Verzeichnis. Runbook inkl.
# Rollback: docs/DEPLOY.md
#
#   DB_PASS=… ./scripts/deploy.sh v1.0.0      # bestimmten Release-Tag
#   DB_PASS=… ./scripts/deploy.sh             # neuester Release-Tag (v*)
#
# Erster Deploy (Skript liegt noch nicht auf dem Server) — direkt aus dem Tag:
#   git fetch --tags origin
#   DB_PASS=… bash <(git show v1.0.0:scripts/deploy.sh) v1.0.0
#
# Ablauf:
#   1. Vorabprüfungen (sauberer Arbeitsbaum, .env, Container laufen)
#   2. Backup (scripts/backup.sh) + eigener Snapshot unter
#      backups/pre-deploy/<zeitstempel>/ inkl. bisherigem Commit
#   3. Code auf den Ziel-Tag (detached, unveränderlich)
#   4. Image neu bauen + Web-Container neu starten (DB bleibt unangetastet)
#   5. composer install im Container (vendor liegt in eigenem Volume)
#   6. Migrationen
#   7. Version stempeln + Smoke-Test
#
# Daten-Invarianten (deshalb kein Datenverlust):
#   - DB im Volume kassensystem_mysql_data: dieses Skript ruft NIE
#     `docker compose down -v` auf und startet den DB-Container nicht neu.
#   - Belege in public/uploads/, .env, backups/ und writable/ sind
#     git-ignoriert → ein Checkout fasst sie nicht an.

set -euo pipefail

# Repo aus dem Arbeitsverzeichnis (nicht aus dem Skriptpfad) — so läuft das
# Skript auch per `bash <(git show <tag>:scripts/deploy.sh)`
REPO_DIR="$(git rev-parse --show-toplevel 2>/dev/null)" \
    || { echo "FEHLER: im Repo-Verzeichnis ausführen" >&2; exit 1; }
cd "$REPO_DIR"

WEB_SERVICE="${WEB_SERVICE:-kassensystem-web}"
WEB_CONTAINER="${WEB_CONTAINER:-kassensystem-vdst-web}"
DB_CONTAINER="${DB_CONTAINER:-kassensystem-vdst-db}"
# Backup-Ziel: auf dem Pi der USB-Stick (BACKUP_DIR + BACKUP_MOUNT in
# .deploy.env), nicht die SD-Karte. Exportiert, damit backup.sh dasselbe nutzt.
BACKUP_DIR="${BACKUP_DIR:-$REPO_DIR/backups}"
BACKUP_MOUNT="${BACKUP_MOUNT:-}"
export BACKUP_DIR
SMOKE_URL="${SMOKE_URL:-http://localhost/auth/login}"   # im Web-Container
REF="${1:-}"

schritt() { printf '\n==> %s\n' "$*"; }
fehler()  { echo "FEHLER: $*" >&2; exit 1; }

# ---- 1. Vorabprüfungen ------------------------------------------------------
schritt "Vorabprüfungen"
command -v docker >/dev/null || fehler "docker nicht gefunden"
command -v git >/dev/null    || fehler "git nicht gefunden"
if docker compose version >/dev/null 2>&1; then
    COMPOSE=(docker compose)
elif command -v docker-compose >/dev/null; then
    COMPOSE=(docker-compose)
else
    fehler "weder 'docker compose' noch 'docker-compose' gefunden"
fi
[ -f .env ] || fehler ".env fehlt — Vorlage: env"
# grep -q liest aus <<< statt aus einer Pipe: mit pipefail kann ein
# vorzeitig beendetes grep sonst per SIGPIPE einen Fehler vortäuschen (SC2337)
LAUFEND="$(docker ps --format '{{.Names}}')"
grep -qx "$DB_CONTAINER" <<< "$LAUFEND"  || fehler "DB-Container $DB_CONTAINER läuft nicht"
grep -qx "$WEB_CONTAINER" <<< "$LAUFEND" || fehler "Web-Container $WEB_CONTAINER läuft nicht"
# Nicht committete Änderungen an versionierten Dateien würden beim Checkout
# überschrieben bzw. blockieren — lieber vorher stoppen
# Ist ein Backup-Datenträger vorgesehen, muss er eingehängt sein — sonst
# schriebe das Backup still auf die Systemplatte darunter
if [ -n "$BACKUP_MOUNT" ]; then
    mountpoint -q "$BACKUP_MOUNT" || fehler "Backup-Datenträger $BACKUP_MOUNT ist nicht eingehängt"
fi
if ! git diff --quiet || ! git diff --cached --quiet; then
    fehler "Arbeitsbaum hat lokale Änderungen (git status) — erst klären, dann deployen"
fi

git fetch --tags origin

if [ -z "$REF" ]; then
    REF="$(git tag --list 'v*' --sort=-version:refname \
        | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | sed -n 1p || true)"
    [ -n "$REF" ] || fehler "Kein Release-Tag (v*) gefunden — Tag angeben: ./scripts/deploy.sh <tag>"
fi
git rev-parse --verify --quiet "$REF^{commit}" >/dev/null || fehler "Unbekannte Version/Ref: $REF"

VORHER="$(git rev-parse HEAD)"
# Laufenden Stand für auto-deploy.sh festhalten, falls noch nicht bekannt —
# vor dem Checkout, damit ein Abbruch ihn nicht verfälscht
mkdir -p "$REPO_DIR/writable/deploy"
[ -f "$REPO_DIR/writable/deploy/laufend" ] || echo "$VORHER" > "$REPO_DIR/writable/deploy/laufend"
ZIEL="$(git rev-parse "$REF^{commit}")"
echo "Aktuell: $(git describe --tags --always "$VORHER")  →  Ziel: $REF ($(git rev-parse --short "$ZIEL"))"

# Laufende Konfiguration übernehmen: docker-compose.yml setzt CI_ENVIRONMENT,
# app.baseURL und DB_PASS aus Shell-Variablen mit Entwicklungs-Defaults
# (development, localhost). Unter Cron fehlen diese Variablen — ohne diese
# Übernahme liefe die Produktion nach dem Neustart im development-Modus.
# Schon VOR dem Backup, damit backup.sh das richtige DB_PASS bekommt.
laufende_env() {
    # awk liest alles (kein vorzeitig geschlossenes Rohr unter pipefail) und
    # vergleicht exakt (app.baseURL enthält einen Punkt)
    docker inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$WEB_CONTAINER" \
        | awk -v k="$1=" 'index($0, k) == 1 && !f { print substr($0, length(k) + 1); f = 1 }'
}
CI_ENVIRONMENT="${CI_ENVIRONMENT:-$(laufende_env CI_ENVIRONMENT)}"
APP_BASEURL="${APP_BASEURL:-$(laufende_env app.baseURL)}"
DB_PASS="${DB_PASS:-$(laufende_env DB_PASS)}"
export CI_ENVIRONMENT APP_BASEURL DB_PASS
echo "Übernommen: CI_ENVIRONMENT=$CI_ENVIRONMENT, app.baseURL=$APP_BASEURL"

# ---- 2. Backup + Snapshot ---------------------------------------------------
schritt "Backup"
"$REPO_DIR/scripts/backup.sh"

ZEITSTEMPEL="$(date +%Y-%m-%d_%H%M%S)"
SNAPSHOT="$BACKUP_DIR/pre-deploy/$ZEITSTEMPEL"
mkdir -p "$SNAPSHOT"
# Eigene Kopie: die Daily-Dateien überschreibt ein weiterer Lauf am selben
# Tag, und die Retention löscht sie nach 30 Tagen
cp "$BACKUP_DIR/daily/db_$(date +%Y-%m-%d).sql.gz" "$SNAPSHOT/"
cp "$BACKUP_DIR/daily/uploads_$(date +%Y-%m-%d).tar.gz" "$SNAPSHOT/"
echo "$VORHER" > "$SNAPSHOT/vorheriger-commit.txt"
echo "Snapshot: $SNAPSHOT"

# Ab hier: bei JEDEM Abbruch (Fehlerstatus oder fehler()) die
# Rollback-Anleitung zeigen — trap auf EXIT, solange nicht fertig
FERTIG=0
rollback_hinweis() {
    [ "$FERTIG" = 1 ] && return
    cat >&2 <<HINWEIS

!!! Deploy abgebrochen. Rollback (docs/DEPLOY.md):
    git checkout --detach $VORHER
    docker compose up -d --build --no-deps $WEB_SERVICE
    # nur falls Migrationen schon gelaufen sind — DB auf den Snapshot zurück:
    DB_PASS=… ./scripts/restore.sh $SNAPSHOT/db_$(date +%Y-%m-%d).sql.gz
    ./scripts/version-stempel.sh
HINWEIS
}
trap rollback_hinweis EXIT

# ---- 3. Code ----------------------------------------------------------------
schritt "Code auf $REF"
git checkout --quiet --detach "$ZIEL"

# ---- 4. Image + Web-Container -----------------------------------------------
schritt "Image bauen und Web-Container neu starten"
"${COMPOSE[@]}" build "$WEB_SERVICE"
# --no-deps: DB-Container bleibt unberührt laufen
"${COMPOSE[@]}" up -d --no-deps "$WEB_SERVICE"

# ---- 5. Abhängigkeiten ------------------------------------------------------
schritt "composer install"
UMGEBUNG="$(docker exec "$WEB_CONTAINER" printenv CI_ENVIRONMENT 2>/dev/null || echo production)"
if [ "$UMGEBUNG" = "production" ]; then
    docker exec -e COMPOSER_ROOT_VERSION=dev-deploy "$WEB_CONTAINER" \
        composer install --no-dev --optimize-autoloader --no-interaction
else
    docker exec -e COMPOSER_ROOT_VERSION=dev-deploy "$WEB_CONTAINER" composer install --no-interaction
fi

# ---- 6. Migrationen ---------------------------------------------------------
schritt "Migrationen"
for _ in $(seq 1 30); do
    docker exec "$DB_CONTAINER" mysqladmin ping -h localhost --silent >/dev/null 2>&1 && break
    sleep 2
done
# Als www-data (wie Apache): als root angelegte Log-/Cache-Dateien in
# writable/ könnte die App danach nicht mehr beschreiben (Linux-Bind-Mount)
docker exec -u www-data "$WEB_CONTAINER" php spark migrate

# ---- 7. Version + Smoke-Test ------------------------------------------------
schritt "Version stempeln und Smoke-Test"
"$REPO_DIR/scripts/version-stempel.sh"
VERSION="$(git describe --tags --always --dirty --match 'v[0-9]*')"
# Prüfmerkmal: data-commit an der Versionsangabe — unabhängig vom
# Anzeigeformat (v1.0.0 / v1.0.0+3) und eindeutig für genau diesen Stand
KURZ_COMMIT="$(git rev-parse --short=7 HEAD)"

SEITE=""
for _ in $(seq 1 15); do
    SEITE="$(docker exec "$WEB_CONTAINER" curl -fsS "$SMOKE_URL" 2>/dev/null)" && break
    sleep 2
done
[ -n "$SEITE" ] || fehler "Smoke-Test: $SMOKE_URL antwortet nicht"
grep -qF "data-commit=\"$KURZ_COMMIT\"" <<< "$SEITE" \
    || fehler "Smoke-Test: Login-Seite zeigt nicht den neuen Stand $VERSION ($KURZ_COMMIT)"

# Laufender Stand für scripts/auto-deploy.sh — erst nach ERFOLG
mkdir -p "$REPO_DIR/writable/deploy"
echo "$ZIEL" > "$REPO_DIR/writable/deploy/laufend"

FERTIG=1
schritt "Fertig: $VERSION läuft (Snapshot: $SNAPSHOT)"

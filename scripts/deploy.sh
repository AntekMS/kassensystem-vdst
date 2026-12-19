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
BACKUP_DIR="${BACKUP_DIR:-$REPO_DIR/backups}"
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
docker ps --format '{{.Names}}' | grep -qx "$DB_CONTAINER"  || fehler "DB-Container $DB_CONTAINER läuft nicht"
docker ps --format '{{.Names}}' | grep -qx "$WEB_CONTAINER" || fehler "Web-Container $WEB_CONTAINER läuft nicht"
# Nicht committete Änderungen an versionierten Dateien würden beim Checkout
# überschrieben bzw. blockieren — lieber vorher stoppen
if ! git diff --quiet || ! git diff --cached --quiet; then
    fehler "Arbeitsbaum hat lokale Änderungen (git status) — erst klären, dann deployen"
fi

git fetch --tags origin

if [ -z "$REF" ]; then
    REF="$(git tag --list 'v[0-9]*' --sort=-version:refname | head -1)"
    [ -n "$REF" ] || fehler "Kein Release-Tag (v*) gefunden — Tag angeben: ./scripts/deploy.sh <tag>"
fi
git rev-parse --verify --quiet "$REF^{commit}" >/dev/null || fehler "Unbekannte Version/Ref: $REF"

VORHER="$(git rev-parse HEAD)"
ZIEL="$(git rev-parse "$REF^{commit}")"
echo "Aktuell: $(git describe --tags --always "$VORHER")  →  Ziel: $REF ($(git rev-parse --short "$ZIEL"))"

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
docker exec "$WEB_CONTAINER" php spark migrate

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
echo "$SEITE" | grep -qF "data-commit=\"$KURZ_COMMIT\"" \
    || fehler "Smoke-Test: Login-Seite zeigt nicht den neuen Stand $VERSION ($KURZ_COMMIT)"

FERTIG=1
schritt "Fertig: $VERSION läuft (Snapshot: $SNAPSHOT)"

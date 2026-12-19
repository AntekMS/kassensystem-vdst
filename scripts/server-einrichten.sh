#!/usr/bin/env bash
#
# Einmalige Einrichtung der Release-Pipeline auf dem Server. Läuft auf dem
# HOST im Repo-Verzeichnis, als der Benutzer, der docker ausführen darf.
# Mehrfach ausführbar (idempotent).
#
#   ./scripts/server-einrichten.sh
#
# Macht:
#   1. Voraussetzungen prüfen (git, docker, curl, flock, Remote, Container)
#   2. .deploy.env mit DB_PASS anlegen (verdeckte Eingabe, chmod 600)
#   3. Cron-Einträge: auto-deploy alle 5 Minuten, Backup täglich 02:00
#      (Backup nur, wenn noch keiner existiert)

set -euo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_DIR"

ok()     { echo "  ok    $*"; }
fehler() { echo "  FEHLER $*" >&2; exit 1; }

echo "1. Voraussetzungen"
for programm in git docker curl flock crontab; do
    command -v "$programm" >/dev/null && ok "$programm" || fehler "$programm fehlt"
done
docker compose version >/dev/null 2>&1 || command -v docker-compose >/dev/null \
    || fehler "docker compose fehlt"
ok "docker compose"
URL="$(git remote get-url origin)"
grep -q 'github.com[:/]AntekMS/kassensystem-vdst' <<< "$URL" || fehler "origin zeigt nicht auf das GitHub-Repo ($URL)"
ok "origin = $URL"
git fetch --quiet --tags origin && ok "GitHub erreichbar (git fetch)"
curl -fsS --max-time 20 https://api.github.com/ >/dev/null && ok "GitHub-API erreichbar"
LAUFEND="$(docker ps --format '{{.Names}}')"
grep -qx kassensystem-vdst-db <<< "$LAUFEND"  || fehler "Container kassensystem-vdst-db läuft nicht"
grep -qx kassensystem-vdst-web <<< "$LAUFEND" || fehler "Container kassensystem-vdst-web läuft nicht"
ok "Container laufen"
[ -f .env ] || fehler ".env fehlt"
grep -q '^CI_ENVIRONMENT *= *production' .env || echo "  HINWEIS .env: CI_ENVIRONMENT ist nicht 'production'"

echo "2. Zugangsdaten für Backup/Deploy (.deploy.env)"
if [ -f .deploy.env ]; then
    ok ".deploy.env existiert schon (unverändert gelassen)"
else
    read -r -s -p "  DB-Passwort des Benutzers kassenuser: " DB_PASS_EINGABE; echo
    [ -n "$DB_PASS_EINGABE" ] || fehler "leeres Passwort"
    docker exec -e MYSQL_PWD="$DB_PASS_EINGABE" kassensystem-vdst-db \
        mysql -u kassenuser -e 'SELECT 1' >/dev/null 2>&1 || fehler "Passwort passt nicht"
    # POSIX-Quoting ('…', ' als '\'') — die Datei liest auch Cron mit /bin/sh
    # (sed statt ${//}: die Ersetzung mit ' verhält sich je Bash-Version anders)
    ESC="$(printf '%s' "$DB_PASS_EINGABE" | sed "s/'/'\\\\''/g")"
    ( umask 077; printf "DB_PASS='%s'\n" "$ESC" > .deploy.env )
    ok ".deploy.env angelegt (nur für $(whoami) lesbar)"
fi

echo "3. Cron"
LOG_DIR="$REPO_DIR/writable/deploy"
mkdir -p "$LOG_DIR"
AUTO_MARKER="# kassensystem-vdst:auto-deploy"
BACKUP_MARKER="# kassensystem-vdst:backup"
AKTUELL="$(crontab -l 2>/dev/null || true)"
# Pfade für die Cron-Shell (sh) in einfache Anführungszeichen
Q_REPO="'$REPO_DIR'"
Q_LOG="'$LOG_DIR'"

# Bestehende auto-deploy-Einträge (mit oder ohne Marker) ersetzen, alles
# andere — inkl. Leerzeilen und Kommentaren — unverändert übernehmen
BEHALTEN="$(grep -v -e "$AUTO_MARKER" -e 'scripts/auto-deploy.sh' <<< "$AKTUELL" || true)"
AUTO_ZEILE="*/5 * * * * $Q_REPO/scripts/auto-deploy.sh >> $Q_LOG/auto-deploy.log 2>&1 $AUTO_MARKER"
BACKUP_ZEILE=""
if grep -q 'scripts/backup.sh' <<< "$AKTUELL"; then
    ok "Backup-Cron existiert schon (unverändert gelassen)"
else
    BACKUP_ZEILE="0 2 * * * cd $Q_REPO && set -a && . ./.deploy.env && set +a && ./scripts/backup.sh >> $Q_LOG/backup.log 2>&1 $BACKUP_MARKER"
fi

{
    if [ -n "$BEHALTEN" ]; then printf '%s\n' "$BEHALTEN"; fi
    printf '%s\n' "$AUTO_ZEILE"
    if [ -n "$BACKUP_ZEILE" ]; then printf '%s\n' "$BACKUP_ZEILE"; fi
} | crontab -
ok "auto-deploy alle 5 Minuten eingetragen"
if [ -n "$BACKUP_ZEILE" ]; then ok "Backup-Cron täglich 02:00 eingetragen"; fi

echo
echo "Fertig. Kontrolle: crontab -l   |   Log: $LOG_DIR/auto-deploy.log"
echo "Tipp: MAILTO=… als erste Zeile in crontab -e, dann kommt bei jedem Deploy und Fehler eine Mail."

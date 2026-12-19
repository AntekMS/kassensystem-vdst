#!/usr/bin/env bash
#
# Einmalige Einrichtung der Release-Pipeline auf dem Server. Läuft auf dem
# HOST im Repo-Verzeichnis, als der Benutzer, der docker ausführen darf —
# auf dem Raspberry Pi also mit sudo. Mehrfach ausführbar (idempotent).
#
#   sudo ./scripts/server-einrichten.sh
#
# Macht:
#   1. Voraussetzungen prüfen (git, docker, curl, flock, Remote, Container)
#   2. .deploy.env anlegen (chmod 600): DB_PASS aus dem laufenden Container
#      (sonst verdeckte Eingabe); ist ein Backup-Datenträger eingehängt
#      (Standard /mnt/kasse-backup, änderbar per BACKUP_ZIEL=…), landen die
#      Deploy-Backups dort statt auf der Systemplatte
#   3. Cron-Einträge: auto-deploy alle 5 Minuten; Backup täglich 02:00 nur,
#      wenn es weder einen Backup-Cron noch einen systemd-Backup-Timer gibt

set -euo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_DIR"

ok()     { echo "  ok    $*"; }
fehler() { echo "  FEHLER $*" >&2; exit 1; }

echo "1. Voraussetzungen"
for programm in git docker curl flock crontab mountpoint; do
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
LAUFEND="$(docker ps --format '{{.Names}}' 2>/dev/null)" \
    || fehler "docker ps geht nicht — mit sudo ausführen: sudo $0"
grep -qx kassensystem-vdst-db <<< "$LAUFEND"  || fehler "Container kassensystem-vdst-db läuft nicht"
grep -qx kassensystem-vdst-web <<< "$LAUFEND" || fehler "Container kassensystem-vdst-web läuft nicht"
ok "Container laufen"
[ -f .env ] || fehler ".env fehlt"
grep -q '^CI_ENVIRONMENT *= *production' .env || echo "  HINWEIS .env: CI_ENVIRONMENT ist nicht 'production'"

echo "2. Zugangsdaten für Backup/Deploy (.deploy.env)"
if [ -f .deploy.env ]; then
    ok ".deploy.env existiert schon (unverändert gelassen)"
else
    # Zuerst aus dem laufenden Web-Container (dort steht es ohnehin, weil
    # docker compose es aus .env übergibt) — dann ist keine Eingabe nötig
    DB_PASS_EINGABE="$(docker inspect --format '{{range .Config.Env}}{{println .}}{{end}}' kassensystem-vdst-web \
        | awk 'index($0, "DB_PASS=") == 1 && !f { print substr($0, 9); f = 1 }')"
    if [ -z "$DB_PASS_EINGABE" ] || ! docker exec -e MYSQL_PWD="$DB_PASS_EINGABE" kassensystem-vdst-db \
            mysql -u kassenuser -e 'SELECT 1' >/dev/null 2>&1; then
        read -r -s -p "  DB-Passwort des Benutzers kassenuser: " DB_PASS_EINGABE; echo
        [ -n "$DB_PASS_EINGABE" ] || fehler "leeres Passwort"
        docker exec -e MYSQL_PWD="$DB_PASS_EINGABE" kassensystem-vdst-db \
            mysql -u kassenuser -e 'SELECT 1' >/dev/null 2>&1 || fehler "Passwort passt nicht"
    else
        ok "DB-Passwort aus dem laufenden Container übernommen und geprüft"
    fi
    # POSIX-Quoting ('…', ' als '\'') — die Datei liest auch Cron mit /bin/sh
    # (sed statt ${//}: die Ersetzung mit ' verhält sich je Bash-Version anders)
    ESC="$(printf '%s' "$DB_PASS_EINGABE" | sed "s/'/'\\\\''/g")"
    ( umask 077; printf "DB_PASS='%s'\n" "$ESC" > .deploy.env )

    BACKUP_ZIEL="${BACKUP_ZIEL:-/mnt/kasse-backup}"
    if mountpoint -q "$BACKUP_ZIEL"; then
        printf "BACKUP_DIR='%s'\nBACKUP_MOUNT='%s'\n" "$BACKUP_ZIEL/deploy" "$BACKUP_ZIEL" >> .deploy.env
        ok "Deploy-Backups gehen nach $BACKUP_ZIEL/deploy (Datenträger eingehängt)"
    else
        echo "  HINWEIS kein Backup-Datenträger unter $BACKUP_ZIEL — Deploy-Backups landen in $REPO_DIR/backups"
    fi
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
BACKUP_TIMER="$(systemctl list-timers --all --no-legend 2>/dev/null | grep -io '[a-z0-9_-]*backup[a-z0-9_-]*\.timer' | sed -n 1p || true)"
if grep -q 'scripts/backup.sh' <<< "$AKTUELL"; then
    ok "Backup-Cron existiert schon (unverändert gelassen)"
elif [ -n "$BACKUP_TIMER" ]; then
    ok "Backup läuft schon per systemd ($BACKUP_TIMER) — kein zusätzlicher Cron"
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

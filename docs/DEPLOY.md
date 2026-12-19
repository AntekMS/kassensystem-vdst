# Deploy und Releases

Wie eine neue Version ohne Datenverlust auf den Server kommt. Gilt für das
Docker-Setup aus `docker-compose.yml`. Backup und Wiederherstellung im
Detail: [`BACKUP.md`](BACKUP.md).

## Wo die Daten liegen (und warum ein Deploy sie nicht anfasst)

| Daten | Ort | Schutz beim Deploy |
|---|---|---|
| Datenbank | Docker-Volume `kassensystem_mysql_data` | DB-Container wird nicht neu gestartet; **nie** `docker compose down -v` |
| Beleg-Dateien | `public/uploads/` (Bind-Mount) | git-ignoriert, Checkout lässt sie liegen |
| Konfiguration | `.env` | git-ignoriert |
| Backups | `backups/` | git-ignoriert |
| Logs, Sessions, Versionsstempel | `writable/` | git-ignoriert |

Vor jedem Deploy zieht `scripts/deploy.sh` trotzdem ein Backup und legt eine
eigene Kopie unter `backups/pre-deploy/<zeitstempel>/` ab, inklusive des
vorherigen Commits. Ein Code-Rollback macht Migrationen nicht rückgängig;
dafür ist dieser Snapshot da.

## Release erstellen (Entwicklungsrechner)

1. Feature-Branches per PR nach `small` mergen (siehe `CLAUDE.md`, Workflow).
2. In `CHANGELOG.md` den Abschnitt `[Unreleased]` in `[X.Y.Z] - JJJJ-MM-TT`
   umbenennen, einen neuen leeren `[Unreleased]` anlegen, die Links unten
   anpassen und auf `small` committen.
   Versionsnummer nach SemVer: Fehlerbehebung → Patch (`1.0.1`), neue Funktion
   → Minor (`1.1.0`), inkompatible Änderung (z.B. neue Pflicht-Keys in `.env`)
   → Major (`2.0.0`).
3. Annotierten Tag setzen und pushen:
   ```bash
   git checkout small && git pull
   git tag -a v1.0.0 -m "Release 1.0.0"
   git push origin v1.0.0
   ```

## Deploy (Server)

Im Repo-Verzeichnis auf dem Server:

```bash
DB_PASS=… ./scripts/deploy.sh v1.0.0
```

Ohne Argument nimmt das Skript den neuesten Tag `v*`. Es bricht ab, wenn
lokale Änderungen an versionierten Dateien vorliegen oder ein Container
nicht läuft. Ablauf:

1. Backup (`scripts/backup.sh`) und Snapshot nach `backups/pre-deploy/`
2. `git checkout --detach <tag>`
3. Image neu bauen, nur den Web-Container neu starten
4. `composer install` im Container (`--no-dev` bei `CI_ENVIRONMENT=production`)
5. `php spark migrate`
6. Version stempeln (`writable/version.json`) und Smoke-Test: die
   Login-Seite muss antworten und die neue Version zeigen

Bei einem Abbruch gibt das Skript die passenden Rollback-Befehle aus.

### Erster Deploy mit diesem Skript

Auf dem Server liegt `deploy.sh` noch nicht. Einmalig direkt aus dem Tag
starten:

```bash
cd /pfad/zu/kassensystem-vdst
git fetch --tags origin
DB_PASS=… bash <(git show v1.0.0:scripts/deploy.sh) v1.0.0
```

Für Version 1.0.0 gilt zusätzlich:

- Das `Dockerfile` hat sich geändert (Ghostscript, exif, GD mit JPEG). Das
  Skript baut das Image ohnehin neu; das dauert beim ersten Mal einige Minuten.
- Neue Migration `BelegeAhKategorie` (Spalte `belege.ah_kategorie`).
- `.env` braucht keine neuen Pflicht-Keys. Optional: `vdst.ghostscript`
  (Beispiel in `env`).

## Prüfen nach dem Deploy

- Login-Seite und Sidebar zeigen die neue Version.
- Ein Beleg-PDF öffnen, eine Abrechnungs-Vorschau öffnen.
- `docker exec kassensystem-vdst-web php spark migrate:status` zeigt alle
  Migrationen als gelaufen.

## Rollback

```bash
# 1. Code zurück (Commit steht in backups/pre-deploy/<zeitstempel>/vorheriger-commit.txt)
git checkout --detach <vorheriger-commit>
docker compose up -d --build --no-deps kassensystem-web

# 2. Nur wenn Migrationen gelaufen sind: DB auf den Snapshot zurück
DB_PASS=… ./scripts/restore.sh backups/pre-deploy/<zeitstempel>/db_<datum>.sql.gz

# 3. Versionsanzeige angleichen
./scripts/version-stempel.sh
```

`restore.sh` fragt nach Bestätigung und legt vorher selbst einen
Safety-Dump an. Achtung: Alles, was nach dem Deploy in der Anwendung erfasst
wurde, geht mit dem DB-Restore verloren. Deshalb direkt nach dem Deploy
prüfen und erst dann weiterarbeiten.

## Versionsanzeige

Versionsnummern folgen [Semantic Versioning](https://semver.org/lang/de/):
`MAJOR.MINOR.PATCH`, also genau drei Stellen.

- **PATCH** (`1.0.0` → `1.0.1`): Fehlerbehebung, nichts Neues zu lernen.
- **MINOR** (`1.0.1` → `1.1.0`): neue Funktion, alles Bisherige geht weiter.
- **MAJOR** (`1.1.0` → `2.0.0`): etwas Bestehendes ändert sich so, dass man
  umdenken oder die `.env` anpassen muss.

Die App liest die Version ausschließlich aus `writable/version.json`, das
`scripts/version-stempel.sh` per `git describe --tags --always --dirty`
schreibt (`AppVersion`). Anzeige:

| Stand | Anzeige | Tooltip |
|---|---|---|
| exakt ein Release | `v1.0.0` | Version 1.0.0 · Commit · Stand |
| 3 Änderungen nach dem Release | `v1.0.0+3` | Version 1.0.0, 3 Änderungen danach · … |
| noch kein Release-Tag / kein Stempel | `dev` | Entwicklungsstand ohne Release · Commit |

Das `+3` ist das SemVer-Build-Metadatum: eine vierte Versionsstelle
(`1.0.0.3`) sieht SemVer nicht vor. Auf dem Server sollte immer ein Release
ohne `+` laufen, weil `deploy.sh` Tags ausrollt.

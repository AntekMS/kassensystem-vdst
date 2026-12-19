# Deploy und Releases

Wie eine neue Version von der Entwicklung auf den Server kommt, ohne
Datenverlust. Gilt für das Docker-Setup aus `docker-compose.yml`. Backup und
Wiederherstellung im Detail: [`BACKUP.md`](BACKUP.md).

## Die Pipeline auf einen Blick

```
Pull Request ──► CI (Tests) ──► Merge nach small
                                     │
        GitHub → Actions → „Release" → Stufe wählen (patch/minor/major)
                                     │
             Tests ──► CHANGELOG + Tag vX.Y.Z ──► GitHub-Release
                                     │
   Server (Cron, alle 5 Min): neues Release? ──► deploy.sh ──► live
```

- **CI** (`.github/workflows/ci.yml`): Unit-Tests und ShellCheck bei jedem
  Push auf `small` und jedem Pull Request.
- **Release** (`.github/workflows/release.yml`): ein Knopf auf GitHub. Macht
  aus `[Unreleased]` im Changelog die neue Version, setzt den Tag und
  veröffentlicht das GitHub-Release, aber nur wenn die Tests grün sind.
- **Auto-Deploy** (`scripts/auto-deploy.sh` per Cron auf dem Server): holt
  ein neues, veröffentlichtes Release ab und führt `scripts/deploy.sh` aus.

Warum der Server die Releases selbst abholt, statt dass GitHub sich auf dem
Server anmeldet:

- Der Server braucht keinen offenen Port und keinen SSH-Zugang von außen.
  Das funktioniert auch hinter einem Heimrouter.
- Bei GitHub liegen keine Server-Schlüssel oder Passwörter.
- Kein selbst gehosteter GitHub-Runner auf dem Server: das Repo ist
  öffentlich, und fremde Pull Requests könnten dort sonst Code ausführen.

## Wo die Daten liegen (und warum ein Deploy sie nicht anfasst)

| Daten | Ort | Schutz beim Deploy |
|---|---|---|
| Datenbank | Docker-Volume `kassensystem_mysql_data` | DB-Container wird nicht neu gestartet; **nie** `docker compose down -v` |
| Beleg-Dateien | `public/uploads/` (Bind-Mount) | git-ignoriert, Checkout lässt sie liegen |
| Konfiguration | `.env`, `.deploy.env` | git- und docker-ignoriert |
| Backups | `backups/` | git-ignoriert |
| Logs, Sessions, Versionsstempel, Deploy-Status | `writable/` | git-ignoriert |

Vor jedem Deploy zieht `scripts/deploy.sh` trotzdem ein Backup und legt eine
eigene Kopie unter `backups/pre-deploy/<zeitstempel>/` ab, inklusive des
vorherigen Commits. Ein Code-Rollback macht Migrationen nicht rückgängig;
dafür ist dieser Snapshot da.

## Einmalige Einrichtung

### GitHub

- **Settings → Actions → General → Workflow permissions:** „Read and write
  permissions" ist nicht nötig, der Release-Workflow fordert sich
  `contents: write` selbst an. Falls `small` per Branch-Protection gesperrt
  ist, muss GitHub Actions dort pushen dürfen.
- **Settings → Actions → General → Fork pull request workflows:**
  „Require approval for all outside collaborators" (Standard) beibehalten.

### Server

Voraussetzungen: das Repo ist per `git clone` vom GitHub-Repo ausgecheckt,
die Container laufen, `.env` ist eingerichtet. Dann im Repo-Verzeichnis:

```bash
git fetch --tags origin
git checkout --detach origin/small          # einmalig, um die Skripte zu haben
./scripts/server-einrichten.sh
```

Das Skript prüft die Voraussetzungen, fragt das DB-Passwort verdeckt ab
(landet in `.deploy.env`, nur für den eigenen Benutzer lesbar) und trägt zwei
Cron-Jobs ein: Auto-Deploy alle 5 Minuten und, falls noch keiner existiert,
das tägliche Backup um 02:00. Mehrfaches Ausführen schadet nicht.

Empfehlung: `MAILTO=adresse@beispiel.de` als erste Zeile per `crontab -e`.
Dann kommt bei jedem Deploy und jedem Fehler eine Mail; wenn nichts zu tun
ist, bleibt das Skript still.

### Raspberry Pi (Produktivbetrieb)

Auf dem Pi liegt das Repo unter `/opt/kassensystem`, Docker braucht `sudo`,
und das reguläre Backup läuft per systemd-Timer auf den USB-Stick
`/mnt/kasse-backup`. Einrichtung deshalb mit `sudo`:

```bash
ssh -t vdst@vdst-raspi.local
cd /opt/kassensystem
sudo git fetch --tags origin
sudo git checkout --detach v1.0.2          # neuester Tag, nur um die Skripte zu haben
sudo ./scripts/server-einrichten.sh
# erster Deploy sofort (sonst übernimmt ihn der Cron binnen 5 Minuten):
sudo bash -c 'set -a; . ./.deploy.env; set +a; ./scripts/deploy.sh v1.0.2'
```

Achtung: Ein `git checkout` allein ist KEIN Deploy. Der Code ist zwar sofort
live (das Repo ist in den Container eingebunden), aber Image, Migrationen und
Versionsstempel fehlen, die Sidebar zeigt dann „dev". Immer `deploy.sh`
laufen lassen.

Das Skript erkennt dort:

- das DB-Passwort aus dem laufenden Container (keine Eingabe nötig),
- den eingehängten Stick: Deploy-Backups gehen nach `/mnt/kasse-backup/deploy`,
  und ein Deploy bricht ab, wenn der Stick fehlt,
- den vorhandenen systemd-Backup-Timer: kein zusätzlicher Backup-Cron.

Der Auto-Deploy läuft dann in der Crontab von root. Die lokale
`docker-compose.override.yml` (in `.git/info/exclude`) bleibt unberührt und
wird von `docker compose` weiter automatisch mitgelesen.

## Neue Version ausrollen (Alltag)

1. **Änderung per Pull Request.** Im selben PR einen Eintrag in
   `CHANGELOG.md` unter `## [Unreleased]` ergänzen (`### Added`,
   `### Changed`, `### Fixed`, …). Die CI muss grün sein, dann nach `small`
   mergen.
2. **Release auslösen.** GitHub → *Actions* → *Release* → *Run workflow*,
   Branch `small`, Stufe wählen:

   | Stufe | Wann | Beispiel |
   |---|---|---|
   | `patch` | Fehlerbehebung | 1.0.0 → 1.0.1 |
   | `minor` | neue Funktion | 1.0.1 → 1.1.0 |
   | `major` | man muss umdenken oder `.env` anpassen; auch das allererste Release | 1.1.0 → 2.0.0 |

   Ist `[Unreleased]` leer, bricht der Workflow ab, statt ein leeres Release
   zu bauen.
3. **Warten.** Spätestens nach 5 Minuten holt der Server das Release ab.
   Danach zeigen Sidebar und Login-Seite die neue Version.

## Manueller Deploy

Für den ersten Deploy, eine bestimmte Version oder wenn der Cron pausiert:

```bash
set -a; . ./.deploy.env; set +a
./scripts/deploy.sh v1.0.0           # ohne Argument: neuester Tag
```

Ist `deploy.sh` auf dem Server noch gar nicht vorhanden, direkt aus dem Tag:

```bash
git fetch --tags origin
DB_PASS=… bash <(git show v1.0.0:scripts/deploy.sh) v1.0.0
```

Ablauf von `deploy.sh`: Vorabprüfungen (bricht bei lokalen Änderungen ab) →
Backup und Snapshot → `git checkout --detach <tag>` → Image bauen, nur den
Web-Container neu starten → `composer install` (`--no-dev` in Produktion) →
`php spark migrate` → Versionsstempel → Smoke-Test (Login-Seite muss den
neuen Commit zeigen). Bei jedem Abbruch gibt es die passenden
Rollback-Befehle aus.

## Prüfen nach dem Deploy

- Login-Seite und Sidebar zeigen die neue Version.
- Ein Beleg-PDF öffnen, eine Abrechnungs-Vorschau öffnen.
- `docker exec kassensystem-vdst-web php spark migrate:status` zeigt alle
  Migrationen als gelaufen.
- Log: `writable/deploy/auto-deploy.log`.

## Wenn ein automatischer Deploy scheitert

`deploy.sh` schreibt den Commit, der wirklich läuft, erst nach Erfolg nach
`writable/deploy/laufend`. Scheitert ein Deploy, gilt die alte Version
weiter als laufend, auch wenn der Code schon ausgecheckt ist. Fehlt die
Datei, zählt nur der Commit im Versionsstempel; ist auch der nicht da, gilt
der Stand als unbekannt, und der Auto-Deploy spielt das neueste Release ein.

Das Skript merkt sich die gescheiterte Version in
`writable/deploy/fehlgeschlagen-<tag>` und versucht sie nicht alle 5 Minuten
erneut. Ursache im Log nachsehen, beheben, dann die Markierung löschen:

```bash
rm writable/deploy/fehlgeschlagen-v1.2.0
```

Meist ist der bessere Weg aber ein neues Patch-Release mit der Korrektur.

Weitere Fälle, in denen der Auto-Deploy bewusst nichts tut:

- **Release enthält den laufenden Stand nicht**, z.B. weil auf dem Server
  ein neuerer Stand von Hand ausgecheckt ist. Das wäre ein Rückschritt. Das
  Log meldet es einmal (`writable/deploy/uebersprungen-<tag>`), danach bleibt
  es still. Lösung: manuell `./scripts/deploy.sh <tag>`.
- **GitHub nicht erreichbar:** still, der nächste Lauf versucht es erneut.
- **Tag ohne veröffentlichtes Release** oder Vorabversion (`v1.3.0-rc1`):
  wird ignoriert.

## Rollback

```bash
# 0. Auto-Deploy anhalten, sonst spielt er die neue Version wieder ein
touch .deploy-pause

# 1. Code zurück (Commit steht in backups/pre-deploy/<zeitstempel>/vorheriger-commit.txt)
git checkout --detach <vorheriger-commit>
docker compose up -d --build --no-deps kassensystem-web

# 2. Nur wenn Migrationen gelaufen sind: DB auf den Snapshot zurück
set -a; . ./.deploy.env; set +a
./scripts/restore.sh backups/pre-deploy/<zeitstempel>/db_<datum>.sql.gz

# 3. Versionsanzeige angleichen
./scripts/version-stempel.sh
```

`restore.sh` fragt nach Bestätigung und legt vorher selbst einen
Safety-Dump an. Achtung: Alles, was nach dem Deploy in der Anwendung erfasst
wurde, geht mit dem DB-Restore verloren. Deshalb direkt nach dem Deploy
prüfen und erst dann weiterarbeiten.

Wenn die Korrektur als neues Release bereitsteht: `rm .deploy-pause`.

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
(`1.0.0.3`) sieht SemVer nicht vor. Auf dem Server läuft immer ein Release
ohne `+`, weil nur Tags ausgerollt werden.

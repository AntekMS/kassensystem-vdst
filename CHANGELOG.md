# Changelog

Alle nennenswerten Änderungen am VDSt-Kassensystem stehen in dieser Datei.

Das Format folgt [Keep a Changelog](https://keepachangelog.com/de/1.1.0/),
die Versionsnummern folgen [Semantic Versioning](https://semver.org/lang/de/).
Ein Release ist ein annotierter Git-Tag `vX.Y.Z`, erzeugt vom Workflow
„Release" auf GitHub; Ablauf in [`docs/DEPLOY.md`](docs/DEPLOY.md).

Neue Einträge kommen immer unter `[Unreleased]`. Der Release-Workflow macht
daraus den Abschnitt der neuen Version.

## [Unreleased]

## [1.0.3] - 2026-12-24

### Added
- **Handbuch** für den Kassenwart (neuer Punkt „Handbuch" in der Seitenleiste):
  erklärt die Aufgaben im Monatsablauf (Convent mit Inventur, Belege und
  Kassenbuch, AH²- und HV-Abrechnung, Getränkerechnung) und wie man sie im
  System erledigt, mit Links direkt auf die passenden Seiten. Der Kassenwart
  kann jedes Kapitel im System bearbeiten (Editor mit Werkzeugleiste und
  Vorschau), neue Kapitel anlegen, löschen und verschieben und frühere Stände
  wiederherstellen; „Drucken / als PDF" liefert die Fassung für die Amtsübergabe.

## [1.0.2] - 2026-12-19

### Fixed
- Auto-Deploy: Ein Release, das per `git checkout` ausgecheckt, aber nie
  deployt wurde, gilt nicht mehr als installiert. Als laufend zählt nur, was
  ein erfolgreicher Deploy gestempelt hat; sonst wird deployt (vorher blieben
  Migrationen, Image und Versionsanzeige aus, Sidebar zeigte „dev").

## [1.0.1] - 2026-12-19

### Fixed
- Deploy auf dem Raspberry Pi: Migrationen laufen als `www-data`, damit keine
  root-eigenen Dateien in `writable/` entstehen; Deploy-Backups landen auf dem
  Backup-Stick statt auf der SD-Karte und brechen ab, wenn der Stick fehlt.
- `server-einrichten.sh` übernimmt das DB-Passwort aus dem laufenden Container,
  legt keinen zweiten Backup-Cron neben einem systemd-Backup-Timer an und sagt
  klar, wenn es mit `sudo` laufen muss.

## [1.0.0] - 2026-12-19

Erste versionierte Fassung. Ältere Änderungen sind in der Git-Historie und
den GitHub-Issues dokumentiert.

### Added
- AH²-Ausgabenkategorien je Beleg (Erstellung Semesterprogramme,
  Stiftungsfest, Thomastag, Veranstaltungen Semesterprogramm, Veranstaltungen
  Verband, Interkorporatives, Sonstiges); AH²-Abrechnung als Excel und PDF
  nach Kategorie gegliedert mit Zwischensummen, Kategorie in der
  Abrechnungs-Vorschau nachtragbar (#109).
- „ZIP für E-Mail": Belege als verkleinerte Graustufen-Kopien (Fotos über
  GD, PDFs über Ghostscript); der monatliche Auto-Versand nutzt sie und warnt
  ab 15 MB Anhang. Die Originale bleiben unverändert.
- Versionsanzeige in Sidebar und Login-Seite.
- `scripts/deploy.sh` (Deploy mit Backup-Snapshot, Migration, Smoke-Test) und
  Runbook `docs/DEPLOY.md`.
- Release-Pipeline: Tests auf GitHub bei jedem Push und Pull Request, Release
  per Knopfdruck auf GitHub, der Server holt neue Releases selbst ab
  (`scripts/auto-deploy.sh`).

### Changed
- Die Beleg-Dateien im AH²-Abrechnungs-ZIP sind in der Kategorie-Reihenfolge
  der Excel nummeriert.
- Docker-Image: Ghostscript und exif ergänzt; GD kann jetzt JPEG (vorher ging
  die JPEG-Konfiguration beim Bauen verloren). Backups und Beleg-Dateien
  gelangen nicht mehr ins Image.

### Security
- Ghostscript läuft mit `-dSAFER`, Zeitlimit und nur auf Dateien ab 300 KB;
  das Paket regelmäßig aktualisieren (Image neu bauen).

[Unreleased]: https://github.com/AntekMS/kassensystem-vdst/compare/v1.0.3...HEAD
[1.0.3]: https://github.com/AntekMS/kassensystem-vdst/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/AntekMS/kassensystem-vdst/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/AntekMS/kassensystem-vdst/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/AntekMS/kassensystem-vdst/releases/tag/v1.0.0

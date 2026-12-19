<?php

namespace App\Libraries;

/**
 * AppVersion - welche Version des Kassensystems läuft gerade?
 *
 * Best Practice „Version einmal beim Build/Deploy berechnen, die App liest
 * nur": scripts/deploy.sh (bzw. scripts/version-stempel.sh) schreibt
 * `git describe --tags --always --dirty` + Commit + Datum nach
 * writable/version.json. Die App liest NUR diese Datei — kein git-Aufruf
 * pro Request, und sie funktioniert auch ohne .git im Container.
 *
 * Fallback ohne Stempel (Entwicklung): Anzeige „dev", der Commit wird
 * direkt aus .git/HEAD gelesen (reines Dateilesen, kein exec) und steht
 * im Tooltip.
 *
 * Anzeige nach SemVer: „v1.0.0" (Release), „v1.0.0+3" (3 Änderungen
 * nach dem Release) — siehe anzeigeAus().
 *
 * Releases: annotierter Tag vX.Y.Z (SemVer) + Abschnitt in CHANGELOG.md
 * (Keep a Changelog) — Ablauf in docs/DEPLOY.md.
 */
class AppVersion
{
    /** @var array{version: string, commit: string, datum: string}|null */
    private static ?array $cache = null;

    /**
     * @return array{version: string, commit: string, datum: string}
     */
    public static function info(): array
    {
        return self::$cache ??= self::ermittle(WRITEPATH . 'version.json', ROOTPATH . '.git');
    }

    /** Kurzform für die Anzeige, z.B. „v1.0.0", „v1.0.0+3" oder „dev". */
    public static function anzeige(): string
    {
        return self::anzeigeAus(self::info());
    }

    /**
     * Kurzer Commit (7 Zeichen) oder ''. Steht als data-commit an der
     * Versionsangabe — maschinenlesbares Prüfmerkmal für den Smoke-Test in
     * scripts/deploy.sh.
     */
    public static function kurzCommit(): string
    {
        return substr(self::info()['commit'], 0, 7);
    }

    /** Langform für den Tooltip, z.B. „Version 1.0.0 · Commit abc1234 · Stand 19.12.2026". */
    public static function details(): string
    {
        return self::detailsAus(self::info());
    }

    /**
     * Pure (bis auf Dateilesen): Stempel bevorzugt, sonst .git, sonst unbekannt.
     *
     * @return array{version: string, commit: string, datum: string}
     */
    public static function ermittle(string $stempelPfad, string $gitDir): array
    {
        $stempel = is_file($stempelPfad) ? self::parseStempel((string) file_get_contents($stempelPfad)) : null;

        if ($stempel !== null) {
            return $stempel;
        }

        // Ohne Stempel kein git describe (kein exec pro Request) → „dev",
        // der Commit aus .git steht dann im Tooltip
        $commit = self::commitAusGit($gitDir);

        return ['version' => 'dev', 'commit' => $commit ?? '', 'datum' => ''];
    }

    /**
     * Pure: version.json → normalisierte Info; null bei kaputtem/leerem
     * Stempel. Nur druckbare, kurze Werte (die Datei liegt in writable/).
     *
     * @return array{version: string, commit: string, datum: string}|null
     */
    public static function parseStempel(string $json): ?array
    {
        $daten = json_decode($json, true);

        if (!is_array($daten) || !is_string($daten['version'] ?? null)) {
            return null;
        }

        $saeubern = static fn ($wert): string => is_string($wert)
            ? mb_substr(preg_replace('/[^\w.\-+]/u', '', $wert) ?? '', 0, 64)
            : '';

        $version = $saeubern($daten['version']);

        if ($version === '') {
            return null;
        }

        return [
            'version' => $version,
            'commit' => mb_substr($saeubern($daten['commit'] ?? ''), 0, 12),
            'datum' => $saeubern($daten['datum'] ?? ''),
        ];
    }

    /**
     * Pure: zerlegt die Ausgabe von `git describe --tags --always --dirty`.
     *   "v1.0.0"                   → 1.0.0, 0 Änderungen danach
     *   "v1.0.0-3-gabc1234"        → 1.0.0, 3 Änderungen danach
     *   "v1.0.0-3-gabc1234-dirty"  → zusätzlich lokal geändert
     *   "abc1234" / "dev"          → null (noch kein Release-Tag)
     *
     * @return array{semver: string, danach: int, geaendert: bool}|null
     */
    public static function zerlege(string $describe): ?array
    {
        if (!preg_match('/^v?(\d+\.\d+\.\d+)(?:-(\d+)-g[0-9a-f]+)?(-dirty)?$/', $describe, $m)) {
            return null;
        }

        return [
            'semver' => $m[1],
            'danach' => (int) ($m[2] ?? 0),
            'geaendert' => ($m[3] ?? '') !== '',
        ];
    }

    /**
     * Pure: menschenlesbare Kurzanzeige nach SemVer (MAJOR.MINOR.PATCH).
     * Ein Release steht allein („v1.0.0"). Stände NACH einem Release hängen
     * die Zahl der Änderungen als SemVer-Build-Metadatum an („v1.0.0+3" =
     * drei Änderungen nach 1.0.0) — eine vierte Versionsstelle sieht SemVer
     * nicht vor. Commit-Hash nur im Tooltip (detailsAus). Ohne Release-Tag:
     * „dev".
     *
     * @param array{version: string, commit: string, datum: string} $info
     */
    public static function anzeigeAus(array $info): string
    {
        $teile = self::zerlege($info['version']);

        if ($teile === null) {
            return 'dev';
        }

        return 'v' . $teile['semver'] . ($teile['danach'] > 0 ? '+' . $teile['danach'] : '');
    }

    /**
     * Pure: ausführliche Beschreibung für den Tooltip, z.B. „Version 1.0.0,
     * 3 Änderungen danach · Commit abc1234 · Stand 19.12.2026".
     *
     * @param array{version: string, commit: string, datum: string} $info
     */
    public static function detailsAus(array $info): string
    {
        $zerlegt = self::zerlege($info['version']);

        if ($zerlegt === null) {
            $text = 'Entwicklungsstand ohne Release';
        } else {
            $text = 'Version ' . $zerlegt['semver'];

            if ($zerlegt['danach'] === 1) {
                $text .= ', 1 Änderung danach';
            } elseif ($zerlegt['danach'] > 1) {
                $text .= ', ' . $zerlegt['danach'] . ' Änderungen danach';
            }

            if ($zerlegt['geaendert']) {
                $text .= ', lokal geändert';
            }
        }

        $teile = [$text];

        if ($info['commit'] !== '') {
            $teile[] = 'Commit ' . substr($info['commit'], 0, 7);
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $info['datum'], $m)) {
            $teile[] = 'Stand ' . $m[3] . '.' . $m[2] . '.' . $m[1];
        }

        return implode(' · ', $teile);
    }

    /**
     * Liest den aktuellen Commit aus .git ohne git-Binary: HEAD ist entweder
     * ein Hash (detached, z.B. nach Tag-Checkout beim Deploy) oder
     * „ref: refs/heads/…" → loose ref oder packed-refs.
     */
    public static function commitAusGit(string $gitDir): ?string
    {
        $head = @file_get_contents($gitDir . '/HEAD');

        if ($head === false) {
            return null;
        }

        $head = trim($head);

        if (preg_match('/^[0-9a-f]{40}$/', $head)) {
            return $head;
        }

        if (!preg_match('#^ref: (refs/[\w./\-]+)$#', $head, $m) || str_contains($m[1], '..')) {
            return null;
        }

        $loose = @file_get_contents($gitDir . '/' . $m[1]);

        if ($loose !== false && preg_match('/^[0-9a-f]{40}/', trim($loose), $h)) {
            return $h[0];
        }

        $packed = @file_get_contents($gitDir . '/packed-refs');

        if ($packed !== false && preg_match('/^([0-9a-f]{40}) ' . preg_quote($m[1], '/') . '$/m', $packed, $p)) {
            return $p[1];
        }

        return null;
    }

    /** Nur für Tests: Cache zurücksetzen. */
    public static function vergiss(): void
    {
        self::$cache = null;
    }
}

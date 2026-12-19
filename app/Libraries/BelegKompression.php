<?php

namespace App\Libraries;

/**
 * BelegKompression - Graustufen-/Kompressions-KOPIEN von Beleg-Dateien für
 * den E-Mail-Versand.
 *
 * Handyfotos und gescannte PDFs machen das Abrechnungs-ZIP schnell größer
 * als viele Mail-Postfächer annehmen. Für den Versand reicht eine
 * lesbare Graustufen-Fassung. Die Original-Belege werden dabei NIE
 * verändert: jede Umwandlung schreibt eine Temp-Datei, die der Aufrufer
 * nach Gebrauch löscht.
 *
 * Parameter nach Recherche zu Dokument-Scans (statt ausgedacht):
 * - GRAUSTUFEN statt Schwarz-Weiß (bitonal): verblasste Thermobelege und
 *   Stempel bleiben lesbar, bitonal würde dort Schrift verlieren.
 * - ~200 dpi: Lesbarkeitsgrenze für Text-Dokumente; 150 dpi zeigt bei
 *   kleiner Schrift schon Treppen. MAX_KANTE 2400 px ≈ A4 bei 200 dpi.
 * - JPEG-Qualität 75: üblicher Kompromiss für Text ohne Artefakt-Säume.
 * - Ergebnis nur nehmen, wenn es wirklich kleiner ist — pdfwrite baut das
 *   PDF neu auf und kann es auch VERGRÖSSERN.
 * - Originale bleiben unverändert (GoBD: Aufbewahrung in bildlicher
 *   Übereinstimmung mit dem Original) — das hier sind nur Versand-Kopien.
 *
 * - Bilder (jpg/png) über GD + exif: EXIF-Drehung anwenden, verkleinern,
 *   Transparenz auf Weiß, Graustufen, JPEG. PNG wird dabei zu JPG.
 * - PDFs über Ghostscript (pdfwrite, Graustufen, Bilder auf 200 dpi) — nur
 *   wenn `gs` installiert ist. SICHERHEIT: Ghostscript hatte wiederholt
 *   -dSAFER-Umgehungen (zuletzt CVE-2026-125396, behoben in 10.08.0 bzw.
 *   Debian trixie 10.05.1~dfsg-1+deb13u2) → Paket aktuell halten; zusätzlich
 *   Zeitlimit und keine Verarbeitung kleiner Dateien (MIN_BYTES).
 *
 * Jede Stufe ist best-effort: kann eine Datei nicht umgewandelt werden oder
 * wird die Kopie nicht kleiner, liefert komprimiere() null und der Aufrufer
 * nimmt das Original.
 */
class BelegKompression
{
    public const MAX_KANTE = 2400;
    public const JPEG_QUALITAET = 75;
    public const PDF_DPI = 200;
    /** Kleinere Dateien bleiben unangetastet — lohnt nicht, und weniger gs-Aufrufe */
    public const MIN_BYTES = 300 * 1024;
    /** Sekunden, nach denen ein hängender Ghostscript-Lauf abgebrochen wird */
    public const GS_TIMEOUT = 60;
    /** Bytes je Pixel eines dekodierten GD-Truecolor-Bilds inkl. Puffer */
    private const BYTES_JE_PIXEL = 5;

    private ?string $ghostscript;

    /**
     * @param string|null $ghostscript Pfad zu gs; null = automatisch suchen
     *                                 (Override über vdst.ghostscript in .env),
     *                                 '' = PDF-Kompression aus
     */
    public function __construct(?string $ghostscript = null)
    {
        $gs = $ghostscript ?? self::findeGhostscript();
        $this->ghostscript = $gs !== null && trim($gs) !== '' ? $gs : null;
    }

    /**
     * Erzeugt eine komprimierte Graustufen-Kopie.
     *
     * @return array{pfad: string, endung: string}|null Temp-Datei (vom Aufrufer
     *         zu löschen) und ihre Endung — oder null, wenn das Original
     *         genommen werden soll
     */
    public function komprimiere(string $pfad, string $zielVerzeichnis): ?array
    {
        if (!is_file($pfad) || (int) filesize($pfad) < self::MIN_BYTES) {
            return null;
        }

        $endung = strtolower(pathinfo($pfad, PATHINFO_EXTENSION));
        $ziel = rtrim($zielVerzeichnis, '/') . '/' . uniqid('kompakt_', true);

        try {
            $ergebnis = match ($endung) {
                'jpg', 'jpeg', 'png' => $this->bild($pfad, $endung, $ziel . '.jpg'),
                'pdf' => $this->pdf($pfad, $ziel . '.pdf'),
                default => null,
            };
        } catch (\Throwable $e) {
            log_message('warning', 'Beleg-Kompression fehlgeschlagen ({datei}): {msg}', [
                'datei' => basename($pfad),
                'msg' => $e->getMessage(),
            ]);
            $ergebnis = null;
        }

        if ($ergebnis === null) {
            return null;
        }

        clearstatcache(true, $ergebnis['pfad']);

        if (!self::lohntSich((int) filesize($pfad), (int) @filesize($ergebnis['pfad']))) {
            @unlink($ergebnis['pfad']);

            return null;
        }

        return $ergebnis;
    }

    /** Ist Ghostscript für die PDF-Kompression verfügbar? */
    public function kannPdf(): bool
    {
        return $this->ghostscript !== null;
    }

    /** Kann GD JPEG lesen UND schreiben (Voraussetzung für die Bild-Kompression)? */
    public static function kannBild(): bool
    {
        return function_exists('imagecreatefromjpeg')
            && function_exists('imagejpeg')
            && (imagetypes() & IMG_JPG) !== 0;
    }

    /**
     * Pure: nur eine echte Ersparnis zählt — leere/fehlende Ausgabe oder eine
     * Kopie, die nicht mindestens 5 % kleiner ist, verwirft der Aufrufer.
     */
    public static function lohntSich(int $originalBytes, int $kopieBytes): bool
    {
        return $kopieBytes > 0 && $kopieBytes < $originalBytes * 0.95;
    }

    /**
     * Pure: Zielmaße bei begrenzter langer Kante, Seitenverhältnis bleibt.
     * Kleinere Bilder werden nie hochskaliert.
     *
     * @return array{0: int, 1: int}
     */
    public static function zielGroesse(int $breite, int $hoehe, int $maxKante = self::MAX_KANTE): array
    {
        $lang = max($breite, $hoehe);

        if ($lang <= $maxKante || $lang <= 0) {
            return [$breite, $hoehe];
        }

        $faktor = $maxKante / $lang;

        return [max(1, (int) round($breite * $faktor)), max(1, (int) round($hoehe * $faktor))];
    }

    /**
     * Pure: reicht der freie Speicher für das dekodierte Quellbild plus die
     * verkleinerte Leinwand (inkl. gedrehter Kopie)? 20 % des freien Rests
     * bleiben als Sicherheitsabstand für Spreadsheet/ZIP des Aufrufers.
     * limit <= 0 = unbegrenzt.
     */
    public static function passtInSpeicher(int $breite, int $hoehe, int $limitBytes, int $belegtBytes): bool
    {
        if ($breite <= 0 || $hoehe <= 0) {
            return false;
        }

        [$zielBreite, $zielHoehe] = self::zielGroesse($breite, $hoehe);
        $bedarf = ($breite * $hoehe + 2 * $zielBreite * $zielHoehe) * self::BYTES_JE_PIXEL;

        if ($limitBytes <= 0) {
            return true;
        }

        return $bedarf <= ($limitBytes - $belegtBytes) * 0.8;
    }

    /** Pure: php.ini-Wert wie "512M"/"1G"/"-1" → Bytes (-1 = unbegrenzt). */
    public static function speicherLimitBytes(string $wert): int
    {
        $wert = trim($wert);

        if ($wert === '' || $wert === '-1') {
            return -1;
        }

        $zahl = (int) $wert;

        return match (strtoupper(substr($wert, -1))) {
            'G' => $zahl * 1024 ** 3,
            'M' => $zahl * 1024 ** 2,
            'K' => $zahl * 1024,
            default => $zahl,
        };
    }

    /**
     * Pure: Ghostscript-Aufruf. -dSAFER sperrt Datei-/Prozesszugriffe aus dem
     * PDF heraus, alle Pfade gehen durch escapeshellarg.
     */
    public static function ghostscriptBefehl(string $gs, string $eingabe, string $ausgabe, ?string $timeout = null): string
    {
        $dpi = (string) self::PDF_DPI;

        return implode(' ', array_filter([
            $timeout !== null ? escapeshellarg($timeout) . ' ' . self::GS_TIMEOUT : null,
            escapeshellarg($gs),
            '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dQUIET',
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS=/ebook',
            '-sColorConversionStrategy=Gray',
            '-sColorConversionStrategyForImages=Gray',
            '-dProcessColorModel=/DeviceGray',
            '-dColorImageResolution=' . $dpi,
            '-dGrayImageResolution=' . $dpi,
            '-sOutputFile=' . escapeshellarg($ausgabe),
            escapeshellarg($eingabe),
        ]));
    }

    /**
     * Pure: EXIF-Orientation → Drehwinkel für imagerotate (gegen den
     * Uhrzeigersinn) und ob horizontal gespiegelt werden muss. Reihenfolge
     * beim Anwenden: ERST spiegeln, DANN drehen.
     *
     * @return array{0: int, 1: bool} [winkel, spiegeln]
     */
    public static function exifKorrektur(int $orientation): array
    {
        return match ($orientation) {
            2 => [0, true],
            3 => [180, false],
            4 => [180, true],
            5 => [90, true],
            6 => [270, false],
            7 => [270, true],
            8 => [90, false],
            default => [0, false],
        };
    }

    /** @return array{pfad: string, endung: string}|null */
    private function bild(string $pfad, string $endung, string $ziel): ?array
    {
        if (!self::kannBild()) {
            return null;
        }

        // Speicher VOR dem Dekodieren prüfen: ein Memory-Limit-Fehler ist
        // fatal und nicht per catch abfangbar (48-MP-Handyfoto, PNG-Bombe)
        $info = @getimagesize($pfad);

        if ($info === false || !self::passtInSpeicher(
            (int) $info[0],
            (int) $info[1],
            self::speicherLimitBytes((string) ini_get('memory_limit')),
            memory_get_usage(true)
        )) {
            return null;
        }

        $quelle = $endung === 'png' ? @imagecreatefrompng($pfad) : @imagecreatefromjpeg($pfad);

        if ($quelle === false) {
            return null;
        }

        $breite = imagesx($quelle);
        $hoehe = imagesy($quelle);
        [$zielBreite, $zielHoehe] = self::zielGroesse($breite, $hoehe);

        // Weißer Grund statt Schwarz für transparente PNG-Bereiche
        $leinwand = imagecreatetruecolor($zielBreite, $zielHoehe);
        imagefill($leinwand, 0, 0, imagecolorallocate($leinwand, 255, 255, 255));
        imagecopyresampled($leinwand, $quelle, 0, 0, 0, 0, $zielBreite, $zielHoehe, $breite, $hoehe);
        imagedestroy($quelle);

        // EXIF-Drehung erst auf dem VERKLEINERTEN Bild — sonst hielte
        // imagerotate eine zweite Vollbild-Kopie im Speicher
        if ($endung !== 'png' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($pfad);
            [$winkel, $spiegeln] = self::exifKorrektur((int) ($exif['Orientation'] ?? 1));

            if ($spiegeln) {
                imageflip($leinwand, IMG_FLIP_HORIZONTAL);
            }

            if ($winkel !== 0) {
                $gedreht = imagerotate($leinwand, $winkel, 0);

                if ($gedreht !== false) {
                    imagedestroy($leinwand);
                    $leinwand = $gedreht;
                }
            }
        }

        imagefilter($leinwand, IMG_FILTER_GRAYSCALE);
        $ok = imagejpeg($leinwand, $ziel, self::JPEG_QUALITAET);
        imagedestroy($leinwand);

        return $ok ? ['pfad' => $ziel, 'endung' => 'jpg'] : null;
    }

    /** @return array{pfad: string, endung: string}|null */
    private function pdf(string $pfad, string $ziel): ?array
    {
        if ($this->ghostscript === null || !function_exists('exec')) {
            return null;
        }

        $ausgabe = [];
        $code = 1;
        exec(self::ghostscriptBefehl($this->ghostscript, $pfad, $ziel, self::findeProgramm('timeout')) . ' 2>&1', $ausgabe, $code);

        if ($code !== 0 || !is_file($ziel)) {
            @unlink($ziel);
            log_message('warning', 'Ghostscript-Kompression fehlgeschlagen ({datei}, Code {code}): {out}', [
                'datei' => basename($pfad),
                'code' => $code,
                'out' => implode(' ', array_slice($ausgabe, 0, 3)),
            ]);

            return null;
        }

        return ['pfad' => $ziel, 'endung' => 'pdf'];
    }

    /**
     * Sucht gs: zuerst vdst.ghostscript aus der .env (leer = aus), sonst
     * `command -v gs`. null, wenn nichts ausführbar ist.
     */
    private static function findeGhostscript(): ?string
    {
        $konfig = env('vdst.ghostscript');

        if ($konfig !== null) {
            $konfig = trim((string) $konfig);

            return $konfig !== '' && is_executable($konfig) ? $konfig : null;
        }

        return self::findeProgramm('gs');
    }

    /** `command -v` für ein festes Programm (kein Nutzereingabe-Wert). */
    private static function findeProgramm(string $name): ?string
    {
        if (!function_exists('exec')) {
            return null;
        }

        $pfad = trim((string) @exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));

        return $pfad !== '' && is_executable($pfad) ? $pfad : null;
    }
}

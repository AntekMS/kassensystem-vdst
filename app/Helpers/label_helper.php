<?php

/**
 * Label-Helper - Zentrale Übersetzung von DB-Werten in Anzeige-Labels
 *
 * Wird über app/Config/Autoload.php automatisch geladen und ist damit
 * in Controllern, Models und Views verfügbar.
 */

if (!function_exists('person_normalisiere')) {
    /**
     * Trimmt einen Freitext-Personennamen und kollabiert Mehrfach-Whitespace
     * auf ein Leerzeichen. Muss auf Schreib- UND Lesepfad identisch angewandt
     * werden, sonst finden sich Namen mit Doppel-Leerzeichen nicht wieder.
     */
    function person_normalisiere(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', $name));
    }
}

if (!function_exists('person_schluessel')) {
    /**
     * Kanonischer Vergleichs-Schlüssel für einen Freitext-Personennamen
     * (whitespace-normalisiert + lowercase). EINZIGE Quelle für das
     * case-insensitive Matching zwischen schulden.person, dem Personen-Register
     * (persons via PersonModel) und getraenke_versand — nicht ad-hoc
     * mb_strtolower() daneben bauen.
     *
     * Seit Issue #61 vereinheitlicht PersonModel das Matching auf genau diesen
     * Schlüssel (anzeigename → person_schluessel): Soft-Link (person_id) und
     * E-Mail-Auflösung laufen darüber, statt über die frühere accent-insensitive
     * DB-Kollation von person_emails. Dieser Schlüssel ist NICHT accent-insensitiv
     * ('Müller' != 'Muller') — bewusst, um Namensdubletten nicht zu verschmelzen.
     */
    function person_schluessel(string $name): string
    {
        return mb_strtolower(person_normalisiere($name));
    }
}

if (!function_exists('person_anker')) {
    /**
     * HTML-/URL-sicherer Anker für eine Personenzeile (Issue #55).
     *
     * Scroll-Ziel nach den 1-Klick-Getränkeaktionen: der Controller hängt
     * `#` . person_anker($name) an das Redirect-Ziel, die Übersicht setzt
     * dieselbe id auf die `<tr>`. Baut bewusst auf person_schluessel() auf
     * (kein eigenes Slug-Schema), damit Fragment und id garantiert identisch
     * sind; Nicht-[a-z0-9] (Leerzeichen, Umlaute, Klammern) werden auf `-`
     * reduziert, damit die id/Fragment gültig bleibt.
     */
    function person_anker(string $name): string
    {
        $slug = preg_replace('/[^a-z0-9]+/', '-', person_schluessel($name));

        return 'person-' . trim((string) $slug, '-');
    }
}

if (!function_exists('kategorie_optionen')) {
    /**
     * @return array<string, string>
     */
    function kategorie_optionen(): array
    {
        return [
            'normal' => 'Normal',
            'ah_berechtigt' => 'AH² berechtigt',
            'hv_berechtigt' => 'HV berechtigt',
        ];
    }
}

if (!function_exists('kategorie_label')) {
    function kategorie_label(?string $kategorie): string
    {
        return kategorie_optionen()[$kategorie] ?? (string) $kategorie;
    }
}

if (!function_exists('ah_kategorie_optionen')) {
    /**
     * Ausgabenkategorien für AH²-berechtigte Belege (Issue #109) — EINZIGE
     * Quelle der Schlüssel/Labels. Reihenfolge = Reihenfolge der Gruppen in
     * den AH²-Abrechnungs-Exporten (Excel/PDF/Vorschau).
     *
     * @return array<string, string>
     */
    function ah_kategorie_optionen(): array
    {
        return [
            'semesterprogramm_erstellung' => 'Erstellung Semesterprogramme',
            'stiftungsfest' => 'Stiftungsfest',
            'thomastag' => 'Thomastag',
            'veranstaltung_semesterprogramm' => 'Veranstaltungen Semesterprogramm',
            'veranstaltung_verband' => 'Veranstaltungen Verband',
            'interkorporativ' => 'Interkorporatives',
            'sonstiges' => 'Sonstiges',
        ];
    }
}

if (!function_exists('ah_kategorie_label')) {
    /** NULL (Altbeleg/noch nicht zugeordnet) → „Ohne Kategorie". */
    function ah_kategorie_label(?string $ahKategorie): string
    {
        if ($ahKategorie === null || $ahKategorie === '') {
            return 'Ohne Kategorie';
        }

        return ah_kategorie_optionen()[$ahKategorie] ?? $ahKategorie;
    }
}

if (!function_exists('ah_kategorie_regel')) {
    /** CI4-Validierungsregel `in_list[...]` über die Whitelist. */
    function ah_kategorie_regel(): string
    {
        return 'in_list[' . implode(',', array_keys(ah_kategorie_optionen())) . ']';
    }
}

if (!function_exists('ah_kategorie_fuer_speichern')) {
    /**
     * Normalisiert die AH²-Ausgabenkategorie vor dem Speichern: nur
     * AH²-berechtigte Belege tragen eine (gültige) Kategorie, alle anderen
     * immer NULL — so bleibt nach einem Kategoriewechsel nichts Veraltetes
     * stehen.
     */
    function ah_kategorie_fuer_speichern(?string $kategorie, $ahKategorie): ?string
    {
        if ($kategorie !== 'ah_berechtigt' || !is_string($ahKategorie)) {
            return null;
        }

        return array_key_exists($ahKategorie, ah_kategorie_optionen()) ? $ahKategorie : null;
    }
}

if (!function_exists('ah_kategorie_gruppen')) {
    /**
     * Gruppiert Belege nach AH²-Ausgabenkategorie (Issue #109) — gemeinsame
     * Grundlage von Abrechnungs-Excel, -PDF und -Vorschau. Gruppen in der
     * Reihenfolge von ah_kategorie_optionen(), leere Gruppen entfallen,
     * Belege ohne (gültige) Kategorie landen zuletzt in „Ohne Kategorie"
     * (schluessel NULL). Reihenfolge der Belege innerhalb einer Gruppe
     * bleibt erhalten.
     *
     * @param list<array<string, mixed>> $belege
     * @return list<array{schluessel: ?string, label: string, belege: list<array<string, mixed>>, summe: float}>
     */
    function ah_kategorie_gruppen(array $belege): array
    {
        $gruppen = [];

        foreach (array_keys(ah_kategorie_optionen()) as $schluessel) {
            $gruppen[$schluessel] = [];
        }
        $ohne = [];

        foreach ($belege as $beleg) {
            $schluessel = $beleg['ah_kategorie'] ?? null;

            if (is_string($schluessel) && isset($gruppen[$schluessel])) {
                $gruppen[$schluessel][] = $beleg;
            } else {
                $ohne[] = $beleg;
            }
        }

        $ergebnis = [];
        $gruppen[''] = $ohne;

        foreach ($gruppen as $schluessel => $gruppenBelege) {
            if ($gruppenBelege === []) {
                continue;
            }

            $schluessel = $schluessel === '' ? null : (string) $schluessel;
            $ergebnis[] = [
                'schluessel' => $schluessel,
                'label' => ah_kategorie_label($schluessel),
                'belege' => $gruppenBelege,
                'summe' => round(array_sum(array_map(
                    static fn ($beleg): float => (float) ($beleg['betrag'] ?? 0),
                    $gruppenBelege
                )), 2),
            ];
        }

        return $ergebnis;
    }
}

if (!function_exists('beleg_status_optionen')) {
    /**
     * @return array<string, string>
     */
    function beleg_status_optionen(): array
    {
        return [
            'erfasst' => 'Erfasst',
            'in_abrechnung' => 'In Abrechnung',
            'abgerechnet' => 'Abgerechnet',
            'bezahlt' => 'Bezahlt',
        ];
    }
}

if (!function_exists('beleg_status_label')) {
    function beleg_status_label(?string $status): string
    {
        return beleg_status_optionen()[$status] ?? (string) $status;
    }
}

if (!function_exists('abrechnung_status_label')) {
    function abrechnung_status_label(?string $status): string
    {
        $labels = [
            'entwurf' => 'Entwurf',
            'ausstehend' => 'Ausstehend',
            'eingereicht' => 'Eingereicht',
            'bezahlt' => 'Bezahlt',
        ];

        return $labels[$status] ?? (string) $status;
    }
}

if (!function_exists('konto_optionen')) {
    /**
     * @return array<string, string>
     */
    function konto_optionen(): array
    {
        return [
            'aktivenkasse' => 'Aktivenkasse',
            'getraenkekasse' => 'Getränkekasse',
            'barkasse' => 'Barkasse',
        ];
    }
}

if (!function_exists('konto_label')) {
    function konto_label(?string $konto): string
    {
        return konto_optionen()[$konto] ?? (string) $konto;
    }
}

if (!function_exists('schuld_typ_optionen')) {
    /**
     * @return array<string, string>
     */
    function schuld_typ_optionen(): array
    {
        return [
            'forderung' => 'Forderung',
            'verbindlichkeit' => 'Verbindlichkeit',
        ];
    }
}

if (!function_exists('schuld_typ_label')) {
    function schuld_typ_label(?string $typ): string
    {
        return schuld_typ_optionen()[$typ] ?? (string) $typ;
    }
}

if (!function_exists('schuld_kategorie_optionen')) {
    /**
     * @return array<string, string>
     */
    function schuld_kategorie_optionen(): array
    {
        return [
            'getraenke' => 'Getränke',
            'abrechnung' => 'Abrechnung',
            'sonstige' => 'Sonstige',
        ];
    }
}

if (!function_exists('schuld_kategorie_label')) {
    function schuld_kategorie_label(?string $kategorie): string
    {
        return schuld_kategorie_optionen()[$kategorie] ?? (string) $kategorie;
    }
}

if (!function_exists('beleg_status_badge_class')) {
    /**
     * CSS-Klassen für den Soft-Status-Badge eines Belegs (Design-System app.css).
     */
    function beleg_status_badge_class(?string $status): string
    {
        $klassen = [
            'erfasst' => 'badge-status-neutral',
            'in_abrechnung' => 'badge-status-rot',
            'abgerechnet' => 'badge-status-amber',
            'bezahlt' => 'badge-status-gruen',
        ];

        return 'badge-status ' . ($klassen[$status] ?? 'badge-status-neutral');
    }
}

if (!function_exists('abrechnung_status_badge_class')) {
    /**
     * CSS-Klassen für den Soft-Status-Badge einer Abrechnung (Design-System app.css).
     */
    function abrechnung_status_badge_class(?string $status): string
    {
        $klassen = [
            'entwurf' => 'badge-status-neutral',
            'ausstehend' => 'badge-status-amber',
            'eingereicht' => 'badge-status-rot',
            'bezahlt' => 'badge-status-gruen',
        ];

        return 'badge-status ' . ($klassen[$status] ?? 'badge-status-neutral');
    }
}

if (!function_exists('kategorie_badge_class')) {
    /**
     * CSS-Klassen für den Kategorie-Badge eines Belegs: abrechnungsfähige
     * Kategorien (AH²/HV) bekommen den umrandeten Badge, Normales bleibt neutral.
     */
    function kategorie_badge_class(?string $kategorie): string
    {
        return 'badge-status ' . ($kategorie === 'normal' || $kategorie === null
            ? 'badge-status-neutral'
            : 'badge-status-outline');
    }
}

if (!function_exists('buchungsart_label')) {
    function buchungsart_label(?string $buchungsart): string
    {
        return $buchungsart === 'einnahme' ? 'Einnahme' : 'Ausgabe';
    }
}

if (!function_exists('formatiere_betrag')) {
    /**
     * Formatiert einen Betrag für die Anzeige (deutsches Format).
     */
    function formatiere_betrag($betrag): string
    {
        return number_format((float) $betrag, 2, ',', '.') . ' €';
    }
}

if (!function_exists('normalisiere_betrag')) {
    /**
     * Normalisiert deutsche Betrag-Eingaben für die Validierung.
     *
     * "10,50" → "10.50", "1.234,56" → "1234.56", "1.000" → "1000";
     * ein einzelner Punkt als Dezimaltrenner bleibt erhalten ("10.50" → "10.50",
     * "1.5" → "1.5"). Der Punkt wird nur dann als Tausendertrenner entfernt,
     * wenn die Eingabe wie Tausendergruppen aussieht (z.B. "1.000", "1.234.567").
     */
    function normalisiere_betrag(?string $eingabe): ?string
    {
        if ($eingabe === null) {
            return null;
        }

        $eingabe = trim($eingabe);

        if (str_contains($eingabe, ',')) {
            // Komma = Dezimaltrenner, Punkt(e) = Tausendertrenner
            $eingabe = str_replace('.', '', $eingabe);
            $eingabe = str_replace(',', '.', $eingabe);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $eingabe)) {
            // Nur Punkte in Tausendergruppen ("1.000", "1.234.567") → Tausendertrenner
            $eingabe = str_replace('.', '', $eingabe);
        }

        return $eingabe;
    }
}

if (!function_exists('schaetze_archiv_groesse')) {
    /**
     * Schätzt die Gesamtgröße eines Beleg-Archivs für die Vorschau.
     * Nutzt die tatsächliche Dateigröße, sonst eine Schätzung nach Dateityp.
     */
    function schaetze_archiv_groesse(array $belege): string
    {
        $gesamtgroesse = 0;

        foreach ($belege as $beleg) {
            if (isset($beleg['dateigroesse']) && $beleg['dateigroesse'] > 0) {
                $gesamtgroesse += $beleg['dateigroesse'];
            } else {
                $gesamtgroesse += ($beleg['dateityp'] ?? '') === 'pdf' ? 200000 : 500000;
            }
        }

        if ($gesamtgroesse < 1024 * 1024) {
            return number_format($gesamtgroesse / 1024, 0) . ' KB';
        }

        return number_format($gesamtgroesse / (1024 * 1024), 1) . ' MB';
    }
}

if (!function_exists('bank_daten')) {
    /**
     * Vereins-Bankverbindung aus der .env (Issue #96) — EINZIGE Quelle für die
     * `vdst.bank_*`-Keys, genutzt vom Mailtext (RechnungVersand::baueMail) und
     * dem allgemeinen Rechnungs-PDF (RechnungPdf::allgemein). `konfiguriert`
     * hängt allein an der IBAN: ohne IBAN kein Überweisungs-Block, weder in der
     * Mail noch auf der Rechnung.
     *
     * @return array{iban: string, kontoinhaber: string, bic: string, bankname: string, konfiguriert: bool}
     */
    function bank_daten(): array
    {
        $iban = trim((string) env('vdst.bank_iban', ''));

        return [
            'iban' => $iban,
            'kontoinhaber' => trim((string) env('vdst.bank_kontoinhaber', '')),
            'bic' => trim((string) env('vdst.bank_bic', '')),
            'bankname' => trim((string) env('vdst.bank_name', '')),
            'konfiguriert' => $iban !== '',
        ];
    }
}

if (!function_exists('seiten_bereich_text')) {
    /**
     * Bereichsanzeige über dem Pager der Listen (Issue #105), z.B.
     * „26–50 von 112". Leer ohne Treffer. Eine Seite hinter dem Ende liefert
     * ebenfalls '' — in der App tritt das nicht auf (CI4s Pager kappt ?page auf
     * die letzte Seite), die Funktion bleibt aber für jede Eingabe definiert.
     */
    function seiten_bereich_text(int $seite, int $proSeite, int $gesamt): string
    {
        $von = ($seite - 1) * $proSeite + 1;
        if ($gesamt < 1 || $von > $gesamt) {
            return '';
        }

        $bis = min($seite * $proSeite, $gesamt);

        return ($von === $bis ? (string) $von : $von . '–' . $bis) . ' von ' . $gesamt;
    }
}

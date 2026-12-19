<?php

use App\Helpers\ExcelHelper;
use App\Libraries\RechnungPdf;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * AH²-Ausgabenkategorien (Issue #109): Whitelist/Labels, Normalisierung
 * vor dem Speichern, Gruppierung für die Abrechnungs-Exporte und die
 * gegliederte AH²-Excel (HV bleibt flach). DB-los.
 *
 * @internal
 */
final class AhKategorieTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper('label');
    }

    public function testOptionenEnthaltenDieKategorienAusDemIssueInFesterReihenfolge(): void
    {
        $this->assertSame([
            'Erstellung Semesterprogramme',
            'Stiftungsfest',
            'Thomastag',
            'Veranstaltungen Semesterprogramm',
            'Veranstaltungen Verband',
            'Interkorporatives',
            'Sonstiges',
        ], array_values(ah_kategorie_optionen()));
    }

    public function testLabelFuerNullUndUnbekannt(): void
    {
        $this->assertSame('Stiftungsfest', ah_kategorie_label('stiftungsfest'));
        $this->assertSame('Ohne Kategorie', ah_kategorie_label(null));
        $this->assertSame('Ohne Kategorie', ah_kategorie_label(''));
    }

    public function testRegelIstInListUeberAlleSchluessel(): void
    {
        $this->assertSame(
            'in_list[' . implode(',', array_keys(ah_kategorie_optionen())) . ']',
            ah_kategorie_regel()
        );
    }

    /**
     * @dataProvider speichernProvider
     */
    public function testFuerSpeichern(?string $kategorie, $ahKategorie, ?string $erwartet): void
    {
        $this->assertSame($erwartet, ah_kategorie_fuer_speichern($kategorie, $ahKategorie));
    }

    public static function speichernProvider(): array
    {
        return [
            'AH² mit gültiger Kategorie'    => ['ah_berechtigt', 'thomastag', 'thomastag'],
            'AH² ohne Kategorie'            => ['ah_berechtigt', '', null],
            'AH² mit unbekanntem Wert'      => ['ah_berechtigt', 'urlaub', null],
            'AH² mit Array-Manipulation'    => ['ah_berechtigt', ['thomastag'], null],
            'HV verwirft Kategorie'         => ['hv_berechtigt', 'thomastag', null],
            'Normal verwirft Kategorie'     => ['normal', 'stiftungsfest', null],
        ];
    }

    public function testGruppenInOptionenReihenfolgeMitSummenUndOhneKategorieZuletzt(): void
    {
        $belege = [
            ['id' => 1, 'betrag' => '10.10', 'ah_kategorie' => 'sonstiges'],
            ['id' => 2, 'betrag' => '5.00', 'ah_kategorie' => null],
            ['id' => 3, 'betrag' => '20.20', 'ah_kategorie' => 'stiftungsfest'],
            ['id' => 4, 'betrag' => '0.10', 'ah_kategorie' => 'sonstiges'],
            ['id' => 5, 'betrag' => '1.00', 'ah_kategorie' => 'gibtsnicht'],
        ];

        $gruppen = ah_kategorie_gruppen($belege);

        $this->assertSame(['stiftungsfest', 'sonstiges', null], array_column($gruppen, 'schluessel'));
        $this->assertSame(['Stiftungsfest', 'Sonstiges', 'Ohne Kategorie'], array_column($gruppen, 'label'));
        $this->assertSame([20.2, 10.2, 6.0], array_column($gruppen, 'summe'));
        // Reihenfolge innerhalb der Gruppe bleibt erhalten
        $this->assertSame([1, 4], array_column($gruppen[1]['belege'], 'id'));
        $this->assertSame([2, 5], array_column($gruppen[2]['belege'], 'id'));
    }

    public function testGruppenOhneBelegeSindLeer(): void
    {
        $this->assertSame([], ah_kategorie_gruppen([]));
    }

    public function testAhExcelGliedertNachKategorieMitZwischensummen(): void
    {
        $sheet = ExcelHelper::erstelleAbrechnung(
            ['titel' => 'AH² Mai', 'gesamtsumme' => 135.0],
            $this->belege(),
            'ah'
        )->getActiveSheet();

        // Header in Zeile 2, danach: Gruppe Stiftungsfest, Beleg, Summe,
        // Gruppe Interkorporatives, Beleg, Summe, GESAMTSUMME
        $this->assertSame('Beschreibung', $sheet->getCell('A2')->getValue());
        $this->assertSame('Stiftungsfest', $sheet->getCell('A3')->getValue());
        $this->assertSame('Festsaal', $sheet->getCell('A4')->getValue());
        $this->assertSame('Summe Stiftungsfest:', $sheet->getCell('A5')->getValue());
        $this->assertEquals(60.0, $sheet->getCell('D5')->getValue());
        $this->assertSame('Interkorporatives', $sheet->getCell('A6')->getValue());
        $this->assertSame('Getränke Coleur', $sheet->getCell('A7')->getValue());
        $this->assertSame('Summe Interkorporatives:', $sheet->getCell('A8')->getValue());
        $this->assertEquals(75.0, $sheet->getCell('D8')->getValue());
        $this->assertSame('GESAMTSUMME:', $sheet->getCell('C9')->getValue());
        $this->assertEquals(135.0, $sheet->getCell('D9')->getValue());
    }

    public function testHvExcelBleibtFlach(): void
    {
        $sheet = ExcelHelper::erstelleAbrechnung(
            ['titel' => 'HV Mai', 'gesamtsumme' => 135.0],
            $this->belege(),
            'hv'
        )->getActiveSheet();

        $this->assertSame('Getränke Coleur', $sheet->getCell('A3')->getValue());
        $this->assertSame('Festsaal', $sheet->getCell('A4')->getValue());
        $this->assertSame('GESAMTSUMME:', $sheet->getCell('C5')->getValue());
    }

    public function testAhPdfMitKategorienLiefertPdf(): void
    {
        $bytes = (new RechnungPdf())->abrechnung(
            'AH²',
            'Mai 2026',
            ['titel' => 'AH² Mai', 'gesamtsumme' => 135.0],
            $this->belege(),
            '2026-05-31',
            true
        );

        $this->assertStringStartsWith('%PDF-', $bytes);
    }

    /** @return list<array<string, mixed>> */
    private function belege(): array
    {
        return [
            ['beschreibung' => 'Getränke Coleur', 'rechnungsdatum' => '2026-05-03', 'belegnummer' => '2026-05-03-001', 'betrag' => 75.0, 'lieferant' => 'Meyer', 'ah_kategorie' => 'interkorporativ'],
            ['beschreibung' => 'Festsaal', 'rechnungsdatum' => '2026-05-10', 'belegnummer' => '2026-05-10-001', 'betrag' => 60.0, 'lieferant' => 'Saal GmbH', 'ah_kategorie' => 'stiftungsfest'],
        ];
    }
}

<?php

use App\Models\HandbuchKapitelModel;
use App\Models\HandbuchVersionModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Handbuch-Kapitel (Issue #117): pure Seams für Slug, Verschieben,
 * Änderungserkennung und Versions-Pruning. DB-los.
 *
 * @internal
 */
final class HandbuchModelTest extends CIUnitTestCase
{
    public function testSlugAusTitelMitSonderzeichen(): void
    {
        $this->assertSame('belege-kassenbuch', HandbuchKapitelModel::slugAus('Belege & Kassenbuch', []));
        $this->assertSame('ah-und-hv-abrechnung', HandbuchKapitelModel::slugAus('AH²- und HV-Abrechnung', []));
    }

    public function testSlugUmlauteWerdenUmschrieben(): void
    {
        $this->assertSame('uebergabe-an-den-nachfolger', HandbuchKapitelModel::slugAus('Übergabe an den Nachfolger!', []));
        $this->assertSame('getraenke-strasse', HandbuchKapitelModel::slugAus('Getränke Straße', []));
    }

    public function testSlugNurSonderzeichenFaelltAufKapitelZurueck(): void
    {
        $this->assertSame('kapitel', HandbuchKapitelModel::slugAus('!!!', []));
        $this->assertSame('kapitel-2', HandbuchKapitelModel::slugAus('???', ['kapitel']));
    }

    public function testSlugKollisionHaengtNummerAn(): void
    {
        $this->assertSame('einstieg-2', HandbuchKapitelModel::slugAus('Einstieg', ['einstieg']));
        $this->assertSame('einstieg-3', HandbuchKapitelModel::slugAus('Einstieg', ['einstieg', 'einstieg-2']));
    }

    public function testSlugIstHoechstens80ZeichenLang(): void
    {
        $slug = HandbuchKapitelModel::slugAus(str_repeat('Kassenwart ', 20), []);
        $this->assertLessThanOrEqual(80, strlen($slug));
        $this->assertStringEndsNotWith('-', $slug);

        $mitNummer = HandbuchKapitelModel::slugAus(str_repeat('Kassenwart ', 20), [$slug]);
        $this->assertLessThanOrEqual(80, strlen($mitNummer));
        $this->assertStringEndsWith('-2', $mitNummer);
    }

    public function testTauschPartnerNachObenUndUnten(): void
    {
        $sortiert = [
            ['id' => 7, 'sortierung' => 10],
            ['id' => 3, 'sortierung' => 20],
            ['id' => 9, 'sortierung' => 30],
        ];

        $this->assertSame(7, HandbuchKapitelModel::tauschPartner($sortiert, 3, 'hoch'));
        $this->assertSame(9, HandbuchKapitelModel::tauschPartner($sortiert, 3, 'runter'));
    }

    public function testTauschPartnerAmRandUndUnbekannt(): void
    {
        $sortiert = [
            ['id' => 7, 'sortierung' => 10],
            ['id' => 9, 'sortierung' => 30],
        ];

        $this->assertNull(HandbuchKapitelModel::tauschPartner($sortiert, 7, 'hoch'));
        $this->assertNull(HandbuchKapitelModel::tauschPartner($sortiert, 9, 'runter'));
        $this->assertNull(HandbuchKapitelModel::tauschPartner($sortiert, 42, 'hoch'));
        $this->assertNull(HandbuchKapitelModel::tauschPartner($sortiert, 7, 'seitwaerts'));
    }

    public function testHatSichGeaendert(): void
    {
        $alt = ['titel' => 'Einstieg', 'inhalt' => "Text\n"];

        $this->assertFalse(HandbuchKapitelModel::hatSichGeaendert($alt, 'Einstieg', "Text\n"));
        $this->assertTrue(HandbuchKapitelModel::hatSichGeaendert($alt, 'Einstieg ', "Text\n"));
        $this->assertTrue(HandbuchKapitelModel::hatSichGeaendert($alt, 'Einstieg', 'Text'));
    }

    public function testZuLoeschendeIdsBehaeltDieNeuesten(): void
    {
        $idsNeuesteZuerst = range(25, 1);

        $this->assertSame([5, 4, 3, 2, 1], HandbuchVersionModel::zuLoeschendeIds($idsNeuesteZuerst, 20));
        $this->assertSame([], HandbuchVersionModel::zuLoeschendeIds([3, 2, 1], 20));
    }
}

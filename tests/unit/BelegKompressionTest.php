<?php

use App\Helpers\ZipHelper;
use App\Libraries\BelegKompression;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Graustufen-/Kompressions-Kopien der Belege für den E-Mail-Versand.
 * Pure Seams immer; die GD-Bildumwandlung nur, wenn GD JPEG kann.
 *
 * @internal
 */
final class BelegKompressionTest extends CIUnitTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = WRITEPATH . 'temp/kompressiontest_' . uniqid() . '/';
        mkdir($this->tmp, 0755, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmp . '*') ?: []);
        @rmdir($this->tmp);
        parent::tearDown();
    }

    public function testLohntSichNurBeiEchterErsparnis(): void
    {
        $this->assertTrue(BelegKompression::lohntSich(1000, 500));
        $this->assertFalse(BelegKompression::lohntSich(1000, 960), 'unter 5 % Ersparnis');
        $this->assertFalse(BelegKompression::lohntSich(1000, 1200), 'pdfwrite kann vergrößern');
        $this->assertFalse(BelegKompression::lohntSich(1000, 0), 'leere Ausgabe');
    }

    public function testZielGroesseBegrenztLangeKanteOhneHochskalieren(): void
    {
        $this->assertSame([2400, 1800], BelegKompression::zielGroesse(4000, 3000));
        $this->assertSame([1800, 2400], BelegKompression::zielGroesse(3000, 4000));
        $this->assertSame([800, 600], BelegKompression::zielGroesse(800, 600));
    }

    public function testExifKorrektur(): void
    {
        $this->assertSame([0, false], BelegKompression::exifKorrektur(1));
        $this->assertSame([270, false], BelegKompression::exifKorrektur(6), '90° im Uhrzeigersinn');
        $this->assertSame([90, false], BelegKompression::exifKorrektur(8));
        $this->assertSame([180, false], BelegKompression::exifKorrektur(3));
        $this->assertSame([0, false], BelegKompression::exifKorrektur(99));
    }

    public function testGhostscriptBefehlIstSicherUndGrau(): void
    {
        $befehl = BelegKompression::ghostscriptBefehl('/usr/bin/gs', "/x/a'; rm -rf /.pdf", '/x/out.pdf', '/usr/bin/timeout');

        $this->assertStringStartsWith("'/usr/bin/timeout' 60 '/usr/bin/gs'", $befehl);
        $this->assertStringContainsString('-dSAFER', $befehl);
        $this->assertStringContainsString('-sColorConversionStrategy=Gray', $befehl);
        $this->assertStringContainsString('-dGrayImageResolution=200', $befehl);
        // Eingabe sauber gequotet — kein ausbrechendes Semikolon
        $this->assertStringContainsString(escapeshellarg("/x/a'; rm -rf /.pdf"), $befehl);
        $this->assertStringNotContainsString('timeout', BelegKompression::ghostscriptBefehl('gs', 'a', 'b'));
    }

    public function testSpeicherpruefungVorDemDekodieren(): void
    {
        $limit = 512 * 1024 ** 2;
        // 48-MP-Handyfoto: ~290 MB Bedarf passt in 80 % des freien Rests von 512M
        $this->assertTrue(BelegKompression::passtInSpeicher(8064, 6048, $limit, 40 * 1024 ** 2));
        // PNG-Bombe 20000×20000 = 2 GB dekodiert → ablehnen
        $this->assertFalse(BelegKompression::passtInSpeicher(20000, 20000, $limit, 40 * 1024 ** 2));
        // Default-Limit 128M außerhalb von Docker: 48 MP passt nicht
        $this->assertFalse(BelegKompression::passtInSpeicher(8064, 6048, 128 * 1024 ** 2, 20 * 1024 ** 2));
        $this->assertTrue(BelegKompression::passtInSpeicher(8064, 6048, -1, 0), 'unbegrenzt');
        $this->assertFalse(BelegKompression::passtInSpeicher(0, 100, -1, 0));
    }

    public function testSpeicherLimitBytes(): void
    {
        $this->assertSame(512 * 1024 ** 2, BelegKompression::speicherLimitBytes('512M'));
        $this->assertSame(1024 ** 3, BelegKompression::speicherLimitBytes('1G'));
        $this->assertSame(-1, BelegKompression::speicherLimitBytes('-1'));
        $this->assertSame(1000, BelegKompression::speicherLimitBytes('1000'));
    }

    public function testMitEndung(): void
    {
        $this->assertSame('Belege/01_x.jpg', ZipHelper::mitEndung('Belege/01_x.png', 'jpg'));
        $this->assertSame('Belege/01_x.jpg', ZipHelper::mitEndung('Belege/01_x.jpeg', 'jpg'));
        $this->assertSame('Belege/01_x.PDF', ZipHelper::mitEndung('Belege/01_x.PDF', 'pdf'));
    }

    public function testKleineDateienBleibenUnangetastet(): void
    {
        $pfad = $this->tmp . 'klein.png';
        file_put_contents($pfad, str_repeat('x', 1000));

        $this->assertNull((new BelegKompression(''))->komprimiere($pfad, $this->tmp));
    }

    public function testUnbekannteEndungBleibtUnangetastet(): void
    {
        $pfad = $this->tmp . 'gross.xlsx';
        file_put_contents($pfad, random_bytes(BelegKompression::MIN_BYTES + 10));

        $this->assertNull((new BelegKompression(''))->komprimiere($pfad, $this->tmp));
    }

    public function testFarbigesPngWirdKleineresGraustufenJpg(): void
    {
        if (!BelegKompression::kannBild()) {
            $this->markTestSkipped('GD ohne JPEG-Unterstützung');
        }

        // Großes, farbiges, verrauschtes PNG (> MIN_BYTES)
        $bild = imagecreatetruecolor(3000, 1000);
        mt_srand(42);
        for ($y = 0; $y < 1000; $y += 2) {
            for ($x = 0; $x < 3000; $x += 2) {
                imagefilledrectangle($bild, $x, $y, $x + 1, $y + 1,
                    imagecolorallocate($bild, mt_rand(0, 255), mt_rand(0, 80), mt_rand(100, 255)));
            }
        }
        $pfad = $this->tmp . 'beleg.png';
        imagepng($bild, $pfad);
        imagedestroy($bild);
        $this->assertGreaterThan(BelegKompression::MIN_BYTES, filesize($pfad));

        $kopie = (new BelegKompression(''))->komprimiere($pfad, $this->tmp);

        $this->assertNotNull($kopie);
        $this->assertSame('jpg', $kopie['endung']);
        $this->assertLessThan(filesize($pfad), filesize($kopie['pfad']));
        $this->assertFileExists($pfad, 'Original bleibt erhalten');

        [$breite, $hoehe] = getimagesize($kopie['pfad']);
        $this->assertSame([2400, 800], [$breite, $hoehe]);

        $jpg = imagecreatefromjpeg($kopie['pfad']);
        $farbe = imagecolorsforindex($jpg, imagecolorat($jpg, 100, 100));
        $this->assertLessThanOrEqual(2, abs($farbe['red'] - $farbe['blue']), 'Graustufen');
        imagedestroy($jpg);
    }
}

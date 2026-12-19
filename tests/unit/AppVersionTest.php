<?php

use App\Libraries\AppVersion;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Versionsanzeige: Stempel aus writable/version.json (vom Deploy), sonst
 * Commit aus .git, sonst „dev". Dateisystem nur in einem Temp-Verzeichnis.
 *
 * @internal
 */
final class AppVersionTest extends CIUnitTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = WRITEPATH . 'temp/versiontest_' . uniqid() . '/';
        mkdir($this->tmp . 'git/refs/heads', 0755, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
        AppVersion::vergiss();
        parent::tearDown();
    }

    private const HASH = '0123456789abcdef0123456789abcdef01234567';

    public function testStempelHatVorrang(): void
    {
        file_put_contents($this->tmp . 'version.json', json_encode([
            'version' => 'v1.0.0', 'commit' => self::HASH, 'datum' => '2026-12-19T15:00:00+01:00',
        ]));
        file_put_contents($this->tmp . 'git/HEAD', 'ref: refs/heads/small');

        $info = AppVersion::ermittle($this->tmp . 'version.json', $this->tmp . 'git');

        $this->assertSame('v1.0.0', $info['version']);
        $this->assertSame('v1.0.0', AppVersion::anzeigeAus($info));
        $this->assertSame('Version 1.0.0 · Commit 0123456 · Stand 19.12.2026', AppVersion::detailsAus($info));
    }

    public function testOhneStempelCommitAusLooseRef(): void
    {
        file_put_contents($this->tmp . 'git/HEAD', "ref: refs/heads/feature/x\n");
        mkdir($this->tmp . 'git/refs/heads/feature');
        file_put_contents($this->tmp . 'git/refs/heads/feature/x', self::HASH . "\n");

        $info = AppVersion::ermittle($this->tmp . 'fehlt.json', $this->tmp . 'git');

        $this->assertSame('dev', AppVersion::anzeigeAus($info));
        $this->assertSame('Entwicklungsstand ohne Release · Commit 0123456', AppVersion::detailsAus($info));
    }

    public function testCommitAusPackedRefsUndDetachedHead(): void
    {
        file_put_contents($this->tmp . 'git/HEAD', 'ref: refs/heads/small');
        file_put_contents($this->tmp . 'git/packed-refs', "# pack-refs\n" . self::HASH . " refs/heads/small\n");
        $this->assertSame(self::HASH, AppVersion::commitAusGit($this->tmp . 'git'));

        file_put_contents($this->tmp . 'git/HEAD', self::HASH . "\n");
        $this->assertSame(self::HASH, AppVersion::commitAusGit($this->tmp . 'git'));
    }

    public function testRefMitPfadausbruchWirdIgnoriert(): void
    {
        file_put_contents($this->tmp . 'git/HEAD', 'ref: refs/../../etc/passwd');

        $this->assertNull(AppVersion::commitAusGit($this->tmp . 'git'));
    }

    public function testOhneAllesDev(): void
    {
        $info = AppVersion::ermittle($this->tmp . 'fehlt.json', $this->tmp . 'gibtsnicht');

        $this->assertSame('dev', AppVersion::anzeigeAus($info));
        $this->assertSame('Entwicklungsstand ohne Release', AppVersion::detailsAus($info));
    }

    /**
     * @dataProvider anzeigeProvider
     */
    public function testMenschenlesbareAnzeige(string $describe, string $kurz, string $lang): void
    {
        $info = ['version' => $describe, 'commit' => '', 'datum' => ''];

        $this->assertSame($kurz, AppVersion::anzeigeAus($info));
        $this->assertSame($lang, AppVersion::detailsAus($info));
    }

    public static function anzeigeProvider(): array
    {
        return [
            'Release'             => ['v1.0.0', 'v1.0.0', 'Version 1.0.0'],
            'eine Änderung'       => ['v1.0.0-1-gabc1234', 'v1.0.0+1', 'Version 1.0.0, 1 Änderung danach'],
            'drei Änderungen'     => ['v1.2.0-3-gabc1234', 'v1.2.0+3', 'Version 1.2.0, 3 Änderungen danach'],
            'lokal geändert'      => ['v1.0.0-dirty', 'v1.0.0', 'Version 1.0.0, lokal geändert'],
            'zweistellig'         => ['v2.10.11-12-g0a1b2c3-dirty', 'v2.10.11+12', 'Version 2.10.11, 12 Änderungen danach, lokal geändert'],
            'noch kein Tag'       => ['abc1234', 'dev', 'Entwicklungsstand ohne Release'],
        ];
    }

    /**
     * @dataProvider stempelProvider
     */
    public function testParseStempel(string $json, ?string $erwarteteVersion): void
    {
        $info = AppVersion::parseStempel($json);

        $this->assertSame($erwarteteVersion, $info['version'] ?? null);
    }

    public static function stempelProvider(): array
    {
        return [
            'Release-Tag'           => ['{"version":"v1.2.3","commit":"abc"}', 'v1.2.3'],
            'Commits nach Tag'      => ['{"version":"v1.2.3-4-gabc1234-dirty"}', 'v1.2.3-4-gabc1234-dirty'],
            'HTML wird entfernt'    => ['{"version":"<b>v1</b>"}', 'bv1b'],
            'kaputtes JSON'         => ['{version', null],
            'Version fehlt'         => ['{"commit":"abc"}', null],
            'Version leer'          => ['{"version":""}', null],
        ];
    }
}

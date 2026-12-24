<?php

use App\Libraries\HandbuchMarkdown;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Handbuch-Rendering (Issue #117): Markdown → sicheres HTML.
 * Kapiteltexte tippt der Kassenwart im Browser — eingegebenes HTML darf nie
 * roh ausgegeben werden, App-Links müssen auch im Non-Rewrite-Betrieb
 * (index.php im Pfad) funktionieren. DB-los.
 *
 * @internal
 */
final class HandbuchMarkdownTest extends CIUnitTestCase
{
    private function render(string $markdown): string
    {
        return HandbuchMarkdown::render($markdown, static fn (string $pfad): string => 'http://x/index.php/' . $pfad);
    }

    public function testLeererTextErgibtLeeresHtml(): void
    {
        $this->assertSame('', $this->render(''));
        $this->assertSame('', $this->render("  \n "));
    }

    public function testScriptWirdEscaped(): void
    {
        $html = $this->render("Hallo <script>alert(1)</script>\n\n<img src=x onerror=alert(1)>");

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script', $html);
    }

    public function testJavascriptLinkWirdEntfernt(): void
    {
        $html = $this->render('[klick](javascript:alert(1))');

        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function testAppPfadWirdUeberSiteUrlAufgeloest(): void
    {
        $html = $this->render('[Beleg erfassen](/belege/create)');

        $this->assertStringContainsString('href="http://x/index.php/belege/create"', $html);
        $this->assertStringNotContainsString('target="_blank"', $html);
    }

    public function testAppPfadMitQueryUndAnkerBleibtErhalten(): void
    {
        $html = $this->render('[Kapitel](/handbuch#einstieg) [Filter](/belege?status=erfasst)');

        $this->assertStringContainsString('href="http://x/index.php/handbuch#einstieg"', $html);
        $this->assertStringContainsString('href="http://x/index.php/belege?status=erfasst"', $html);
    }

    public function testReinerAnkerBleibtUnveraendert(): void
    {
        $html = $this->render('[weiter unten](#getraenkerechnung)');

        $this->assertStringContainsString('href="#getraenkerechnung"', $html);
    }

    public function testProtokollRelativerLinkIstKeinAppPfad(): void
    {
        $html = $this->render('[x](//evil.example/pfad)');

        $this->assertStringNotContainsString('index.php', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    public function testExternerLinkOeffnetImNeuenTab(): void
    {
        $html = $this->render('[VDSt](https://www.vdst.de)');

        $this->assertStringContainsString('href="https://www.vdst.de"', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);
    }

    public function testTasklisteWirdZurCheckbox(): void
    {
        $html = $this->render("- [ ] Inventur ziehen\n- [x] Belege erfasst");

        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('checked', $html);
    }

    public function testTabelleWirdGerendertUndBekommtBootstrapKlasse(): void
    {
        $html = $this->render("| Wann | Was |\n|---|---|\n| Monatsanfang | Convent |");

        $this->assertStringContainsString('<table class="table', $html);
        $this->assertStringContainsString('<td>Convent</td>', $html);
    }
}

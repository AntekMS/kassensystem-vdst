<?php

namespace App\Libraries;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\MarkdownConverter;

/**
 * HandbuchMarkdown - rendert Handbuch-Kapitel (Issue #117) von Markdown nach HTML
 *
 * Die Texte tippt der Kassenwart im Browser, daher SICHERHEIT zuerst:
 * eingegebenes HTML wird escaped (`html_input => escape`), gefährliche
 * Link-Schemata (`javascript:`, `data:` …) verwirft CommonMark
 * (`allow_unsafe_links => false`). Die Ausgabe darf deshalb ohne weiteres
 * esc() in die View — sie ist bereits sicher.
 *
 * Links:
 *  - `/pfad` (genau ein führender Slash) = Seite im Kassensystem → über
 *    `$appUrl` (Default `site_url()`) aufgelöst, damit sie auch im
 *    Non-Rewrite-Betrieb (`/index.php/…`) funktionieren; Query und Anker
 *    bleiben erhalten.
 *  - `#anker` bleibt unverändert (Sprung innerhalb der Handbuch-Seite).
 *  - alles andere (http/https, protokoll-relativ `//…`) ist extern und
 *    öffnet im neuen Tab mit `rel="noopener noreferrer"`.
 *
 * GFM bringt Tabellen und Checklisten (`- [ ]`) mit; Tabellen bekommen die
 * Bootstrap-Tabellenklassen.
 */
class HandbuchMarkdown
{
    /**
     * @param callable(string): string|null $appUrl bekommt den App-Pfad ohne
     *        führenden Slash und ohne Query/Anker, liefert die absolute URL
     */
    public static function render(string $markdown, ?callable $appUrl = null): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        $appUrl ??= static fn (string $pfad): string => site_url($pfad);

        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 50,
            'default_attributes' => [
                Table::class => ['class' => 'table table-sm table-bordered'],
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new DefaultAttributesExtension());
        $environment->addEventListener(
            DocumentParsedEvent::class,
            static function (DocumentParsedEvent $event) use ($appUrl): void {
                foreach ($event->getDocument()->iterator() as $node) {
                    if ($node instanceof Link) {
                        self::behandleLink($node, $appUrl);
                    }
                }
            }
        );

        return (string) (new MarkdownConverter($environment))->convert($markdown);
    }

    private static function behandleLink(Link $link, callable $appUrl): void
    {
        $url = $link->getUrl();

        if ($url === '' || $url[0] === '#') {
            return;
        }

        if ($url[0] === '/' && ! str_starts_with($url, '//')) {
            // Query/Anker abtrennen, damit site_url() sie nicht verschluckt/kodiert
            $pos = strcspn($url, '?#');
            $pfad = ltrim(substr($url, 0, $pos), '/');
            $link->setUrl($appUrl($pfad) . substr($url, $pos));

            return;
        }

        if (preg_match('~^(https?:)?//~i', $url) === 1) {
            $link->data->set('attributes/target', '_blank');
            $link->data->set('attributes/rel', 'noopener noreferrer');
        }
    }
}

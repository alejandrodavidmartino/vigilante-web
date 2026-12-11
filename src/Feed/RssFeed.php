<?php

declare(strict_types=1);

namespace Vigilante\Feed;

use DateTimeImmutable;
use DOMDocument;

/** Genera el RSS 2.0 de una vigilancia: un elemento por cambio detectado. */
final class RssFeed
{
    /**
     * @param array<string, mixed> $watch
     * @param list<array{id: int|string, created_at: string, change_percent: mixed, lines_added: mixed, lines_removed: mixed, diff_html: string}> $items
     */
    public static function build(array $watch, array $items, string $appUrl): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $rss = $doc->appendChild($doc->createElement('rss'));
        $rss->setAttribute('version', '2.0');
        $channel = $rss->appendChild($doc->createElement('channel'));

        $watchUrl = sprintf('%s/vigilancias/%d', $appUrl, $watch['id']);
        self::text($doc, $channel, 'title', 'Cambios en ' . $watch['name']);
        self::text($doc, $channel, 'link', (string) $watch['url']);
        self::text($doc, $channel, 'description', sprintf('Cambios detectados en %s', $watch['url']));
        self::text($doc, $channel, 'language', 'es');
        self::text($doc, $channel, 'generator', 'Vigilante web');

        foreach ($items as $item) {
            $date = new DateTimeImmutable((string) $item['created_at']);
            $link = sprintf('%s/cambios/%d', $watchUrl, $item['id']);
            $entry = $channel->appendChild($doc->createElement('item'));
            self::text($doc, $entry, 'title', sprintf(
                '%s: +%d / -%d líneas (%s %%)',
                $date->format('d/m/Y H:i'),
                $item['lines_added'],
                $item['lines_removed'],
                str_replace('.', ',', (string) (float) $item['change_percent'])
            ));
            self::text($doc, $entry, 'link', $link);
            $guid = self::text($doc, $entry, 'guid', $link);
            $guid->setAttribute('isPermaLink', 'true');
            self::text($doc, $entry, 'pubDate', $date->format(DATE_RSS));
            $description = $entry->appendChild($doc->createElement('description'));
            $description->appendChild($doc->createCDATASection(str_replace(']]>', ']]&gt;', $item['diff_html'])));
        }

        return (string) $doc->saveXML();
    }

    private static function text(DOMDocument $doc, \DOMNode $parent, string $name, string $value): \DOMElement
    {
        $element = $doc->createElement($name);
        $element->appendChild($doc->createTextNode($value));
        $parent->appendChild($element);

        return $element;
    }
}

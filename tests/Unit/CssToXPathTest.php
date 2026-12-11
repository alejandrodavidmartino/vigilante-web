<?php

declare(strict_types=1);

namespace Vigilante\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vigilante\Extract\CssToXPath;

final class CssToXPathTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function selectors(): iterable
    {
        $class = static fn (string $c): string => "[contains(concat(' ', normalize-space(@class), ' '), ' $c ')]";

        yield 'etiqueta' => ['h1', '//h1'];
        yield 'mayúsculas' => ['DIV', '//div'];
        yield 'id' => ['#convocatorias', "//*[@id='convocatorias']"];
        yield 'clase' => ['.precio', '//*' . $class('precio')];
        yield 'etiqueta con clases' => ['p.precio.oferta', '//p' . $class('precio') . $class('oferta')];
        yield 'descendiente' => ['#main  .precio', "//*[@id='main']//*" . $class('precio')];
        yield 'hijo' => ['ul > li', '//ul/li'];
        yield 'hijo sin espacios' => ['ul>li', '//ul/li'];
        yield 'atributo' => ['[data-sku]', '//*[@data-sku]'];
        yield 'atributo igual' => ['a[href="/ofertas"]', "//a[@href='/ofertas']"];
        yield 'atributo contiene' => ["a[href*='pdf']", "//a[contains(@href, 'pdf')]"];
        yield 'atributo empieza' => ['a[href^=http]', "//a[starts-with(@href, 'http')]"];
        yield 'grupo' => ['h1, h2', '//h1 | //h2'];
        yield 'comilla simple en valor' => ['[title="l\'agenda"]', "//*[@title=\"l'agenda\"]"];
    }

    #[DataProvider('selectors')]
    public function testConvierteSelectores(string $css, string $expected): void
    {
        self::assertSame($expected, CssToXPath::convert($css));
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        yield 'vacío' => ['  '];
        yield 'pseudo-clase' => ['li:first-child'];
        yield 'hermano' => ['h1 + p'];
        yield 'grupo vacío' => ['h1,,h2'];
        yield 'termina en combinador' => ['ul >'];
    }

    #[DataProvider('invalid')]
    public function testRechazaLoQueNoSoporta(string $css): void
    {
        $this->expectException(InvalidArgumentException::class);
        CssToXPath::convert($css);
    }
}

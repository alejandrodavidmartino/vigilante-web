<?php

declare(strict_types=1);

namespace Vigilante\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Vigilante\Extract\Extractor;
use Vigilante\Extract\SelectorNotFound;
use Vigilante\Fetch\Encoding;

final class ExtractorTest extends TestCase
{
    private Extractor $extractor;

    protected function setUp(): void
    {
        $this->extractor = new Extractor();
    }

    private static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/' . $name);
    }

    public function testExtraeSoloElSelector(): void
    {
        self::assertSame('49,99 €', $this->extractor->extract(self::fixture('tienda-v1.html'), '.precio'));
    }

    public function testUnaLineaPorBloqueYCeldasEnLaMismaLinea(): void
    {
        $text = $this->extractor->extract(self::fixture('convocatorias-v1.html'), '#convocatorias');

        self::assertSame(
            "Convocatorias abiertas\nPlaza Plazo\nAuxiliar administrativo hasta el 20 de diciembre de 2026\nTécnico de biblioteca hasta el 15 de enero de 2027",
            $text
        );
    }

    public function testSinSelectorUsaElBodySinScriptsNiEstilos(): void
    {
        $text = $this->extractor->extract(self::fixture('tienda-v1.html'));

        self::assertStringContainsString('Cafetera Express 2000', $text);
        self::assertStringContainsString("15 bares de presión\nDepósito de 1,2 litros", $text);
        self::assertStringNotContainsString('dataLayer', $text);
        self::assertStringNotContainsString('color: red', $text);
        self::assertStringNotContainsString('Tienda Ejemplo', $text, 'el <title> del <head> no cuenta');
    }

    public function testVariasCoincidenciasSeUnenPorLineas(): void
    {
        $text = $this->extractor->extract(self::fixture('tienda-v1.html'), 'ul.caracteristicas > li');

        self::assertSame("15 bares de presión\nDepósito de 1,2 litros", $text);
    }

    public function testSelectorSinCoincidenciasLanzaExcepcion(): void
    {
        $this->expectException(SelectorNotFound::class);
        $this->extractor->extract(self::fixture('tienda-v1.html'), '#no-existe');
    }

    public function testIgnoraElementosOcultosConHidden(): void
    {
        $html = '<body><p>Visible</p><div hidden><p>Oculto</p></div></body>';

        self::assertSame('Visible', $this->extractor->extract($html));
    }

    public function testRespetaUtf8YConvierteLatin1(): void
    {
        $latin1 = mb_convert_encoding('<html><head><meta charset="iso-8859-1"></head><body><p>Año, camión y café</p></body></html>', 'ISO-8859-1', 'UTF-8');
        $html = Encoding::toUtf8($latin1, 'text/html; charset=ISO-8859-1');

        self::assertSame('Año, camión y café', $this->extractor->extract($html));
    }

    public function testDetectaCharsetEnMetaSinCabecera(): void
    {
        $latin1 = mb_convert_encoding('<meta charset="windows-1252"><p>Señal</p>', 'Windows-1252', 'UTF-8');

        self::assertSame('Señal', $this->extractor->extract(Encoding::toUtf8($latin1)));
    }

    public function testNormalizaEspacios(): void
    {
        self::assertSame("uno dos\ntres", Extractor::normalize("  uno \t\u{00A0} dos \n\n\n   tres  "));
    }
}

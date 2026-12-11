<?php

declare(strict_types=1);

namespace Vigilante\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Vigilante\Diff\DiffFormatter;
use Vigilante\Diff\DiffLine;
use Vigilante\Diff\DiffResult;
use Vigilante\Diff\LineDiff;
use Vigilante\Extract\Extractor;

final class LineDiffTest extends TestCase
{
    /** @return list<string> */
    private static function ops(DiffResult $diff): array
    {
        return array_map(
            static fn (DiffLine $l): string => ['equal' => ' ', 'added' => '+', 'removed' => '-'][$l->type] . $l->text,
            $diff->lines
        );
    }

    public function testTextosIgualesNoTienenCambios(): void
    {
        $diff = (new LineDiff())->compare("a\nb", "a\nb");

        self::assertFalse($diff->hasChanges());
        self::assertSame(0.0, $diff->changePercent());
        self::assertSame([' a', ' b'], self::ops($diff));
    }

    public function testLineaSustituida(): void
    {
        $diff = (new LineDiff())->compare("a\nb\nc", "a\nB\nc");

        self::assertSame([' a', '-b', '+B', ' c'], self::ops($diff));
        self::assertSame(1, $diff->added);
        self::assertSame(1, $diff->removed);
        self::assertSame(33.33, $diff->changePercent());
    }

    public function testLineasAnadidasYQuitadasEnMedio(): void
    {
        $diff = (new LineDiff())->compare("uno\ndos\ntres\ncuatro", "uno\ntres\nnueva\ncuatro");

        self::assertSame([' uno', '-dos', ' tres', '+nueva', ' cuatro'], self::ops($diff));
    }

    public function testDesdeVacio(): void
    {
        $diff = (new LineDiff())->compare('', "a\nb");

        self::assertSame(['+a', '+b'], self::ops($diff));
        self::assertSame(100.0, $diff->changePercent());
    }

    public function testNumerosDeLinea(): void
    {
        $lines = (new LineDiff())->compare("a\nb\nc", "a\nc\nd")->lines;

        self::assertSame([1, 1], [$lines[0]->oldNumber, $lines[0]->newNumber]);
        self::assertSame([2, null], [$lines[1]->oldNumber, $lines[1]->newNumber]); // -b
        self::assertSame([3, 2], [$lines[2]->oldNumber, $lines[2]->newNumber]);    //  c
        self::assertSame([null, 3], [$lines[3]->oldNumber, $lines[3]->newNumber]); // +d
    }

    public function testBloqueEnormeSeMarcaComoSustituidoSinAgotarMemoria(): void
    {
        $old = implode("\n", range(1, 300));
        $new = implode("\n", array_map(static fn (int $n): string => "x$n", range(1, 300)));
        $diff = (new LineDiff(maxCells: 1000))->compare($old, $new);

        self::assertSame(300, $diff->added);
        self::assertSame(300, $diff->removed);
    }

    public function testDiffDeConvocatoriasReales(): void
    {
        $extractor = new Extractor();
        $fixtures = __DIR__ . '/../fixtures/';
        $old = $extractor->extract((string) file_get_contents($fixtures . 'convocatorias-v1.html'), '#convocatorias');
        $new = $extractor->extract((string) file_get_contents($fixtures . 'convocatorias-v2.html'), '#convocatorias');

        $diff = (new LineDiff())->compare($old, $new);

        self::assertSame(1, $diff->added);
        self::assertSame(0, $diff->removed);
        self::assertSame('+Arquitecto municipal hasta el 30 de enero de 2027', self::ops($diff)[3]);
    }

    public function testHtmlEscapaYMarcaColores(): void
    {
        $diff = (new LineDiff())->compare('<b>antes</b>', '<b>después</b>');
        $html = DiffFormatter::toHtml($diff);

        self::assertStringContainsString('class="diff-removed"', $html);
        self::assertStringContainsString('class="diff-added"', $html);
        self::assertStringContainsString('&lt;b&gt;después&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    public function testContextoPliegaLineasLejanas(): void
    {
        $old = implode("\n", range(1, 20));
        $new = str_replace("\n10\n", "\ndiez\n", $old);
        $diff = (new LineDiff())->compare($old, $new);

        $hunks = DiffFormatter::hunks($diff, 2);
        self::assertNull($hunks[0]);
        self::assertCount(6, $hunks[1]); // 8, 9, -10, +diez, 11, 12
        self::assertNull($hunks[2]);

        self::assertSame("…\n  9\n- 10\n+ diez\n  11\n…", DiffFormatter::toText($diff, 1));
    }

    public function testTextoRecortaAvisosLargos(): void
    {
        $diff = (new LineDiff())->compare('', implode("\n", range(1, 100)));
        $text = DiffFormatter::toText($diff, 1, 10);

        self::assertCount(11, explode("\n", $text));
        self::assertStringEndsWith('(90 líneas más en el historial)', $text);
    }
}

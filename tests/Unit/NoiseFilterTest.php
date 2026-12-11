<?php

declare(strict_types=1);

namespace Vigilante\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vigilante\Extract\NoiseFilter;

final class NoiseFilterTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function noise(): iterable
    {
        yield 'fecha con barras' => ['Actualizado el 10/12/2026', 'Actualizado el {fecha}'];
        yield 'fecha ISO con hora' => ['2026-12-11T10:15:00+01:00', '{fecha}'];
        yield 'fecha larga' => ['Publicado el 11 de diciembre de 2026', 'Publicado el {fecha}'];
        yield 'fecha inglesa' => ['December 11, 2026', '{fecha}'];
        yield 'hora' => ['a las 09:15 h', 'a las {hora} h'];
        yield 'hace minutos' => ['Última actualización: hace 5 minutos', 'Última actualización: {hace}'];
        yield 'ago' => ['posted 3 hours ago', 'posted {hace}'];
        yield 'contador de visitas' => ['1.234 visitas hoy', '{n} visitas hoy'];
        yield 'token' => ['token f9a8b7c6d5e4f3a2b1c0d9e8f7a6b5c4', 'token {token}'];
    }

    #[DataProvider('noise')]
    public function testReemplazaRuidoConocido(string $input, string $expected): void
    {
        self::assertSame($expected, (new NoiseFilter())->apply($input));
    }

    public function testNoTocaPreciosNiTextoNormal(): void
    {
        $text = "Cafetera Express 2000\n49,99 €\nDepósito de 1,2 litros\nQuedan 12 unidades";

        self::assertSame($text, (new NoiseFilter())->apply($text));
    }

    public function testSinReglasPorDefectoNoCambiaNada(): void
    {
        self::assertSame('10/12/2026', (new NoiseFilter(false))->apply('10/12/2026'));
    }

    public function testReglasPropiasLiteralesYRegex(): void
    {
        $filter = NoiseFilter::fromText(false, "Stock: bajo\n/Quedan \\d+ unidades/");

        self::assertSame('{ignorado} · {ignorado}', $filter->apply('Stock: bajo · Quedan 12 unidades'));
    }

    public function testRegexInvalidaSeRechaza(): void
    {
        $this->expectException(InvalidArgumentException::class);
        NoiseFilter::validateRule('/[sin cerrar/');
    }
}

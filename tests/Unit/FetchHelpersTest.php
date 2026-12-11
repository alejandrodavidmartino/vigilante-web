<?php

declare(strict_types=1);

namespace Vigilante\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vigilante\Fetch\DomainThrottle;
use Vigilante\Fetch\FetchException;
use Vigilante\Fetch\UrlGuard;

final class FetchHelpersTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function blocked(): iterable
    {
        yield 'localhost' => ['http://127.0.0.1/admin'];
        yield 'red privada' => ['http://192.168.1.10/'];
        yield 'metadatos cloud' => ['http://169.254.169.254/latest/meta-data/'];
        yield 'IPv6 local' => ['http://[::1]/'];
        yield 'dominio que resuelve a privada' => ['https://intranet.ejemplo.test/'];
    }

    #[DataProvider('blocked')]
    public function testBloqueaDireccionesInternas(string $url): void
    {
        $guard = new UrlGuard(false, static fn (string $host): array => ['10.0.0.5']);

        $this->expectException(FetchException::class);
        $guard->check($url);
    }

    public function testPermiteIpPublicaYDevuelveLaIpResuelta(): void
    {
        $guard = new UrlGuard(false, static fn (string $host): array => ['93.184.215.14']);

        self::assertSame('93.184.215.14', $guard->check('https://ejemplo.com/precios'));
    }

    public function testModoLocalPermitePrivadas(): void
    {
        self::assertSame('127.0.0.1', (new UrlGuard(true))->check('http://127.0.0.1:8080/'));
    }

    /** @return iterable<string, array{string}> */
    public static function badSchemes(): iterable
    {
        yield 'file' => ['file:///etc/passwd'];
        yield 'ftp' => ['ftp://ejemplo.com/'];
        yield 'sin esquema' => ['ejemplo.com'];
        yield 'gopher' => ['gopher://ejemplo.com/'];
    }

    #[DataProvider('badSchemes')]
    public function testSoloHttpYHttps(string $url): void
    {
        $this->expectException(FetchException::class);
        UrlGuard::assertHttpUrl($url);
    }

    public function testThrottleEsperaEntrePeticionesAlMismoDominio(): void
    {
        $now = 1000.0;
        $slept = [];
        $throttle = new DomainThrottle(
            5.0,
            static function (float $s) use (&$slept): void {
                $slept[] = $s;
            },
            static function () use (&$now): float {
                return $now;
            }
        );

        $throttle->wait('www.ejemplo.com');
        $now += 2;
        $throttle->wait('ejemplo.com');      // mismo dominio: espera 3 s
        $throttle->wait('otro.com');         // otro dominio: no espera

        self::assertSame([3.0], $slept);
    }
}

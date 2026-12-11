<?php

declare(strict_types=1);

namespace Vigilante\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Vigilante\Feed\RssFeed;
use Vigilante\Http\HttpError;
use Vigilante\Http\Router;
use Vigilante\Http\WatchForm;

final class WebTest extends TestCase
{
    public function testRouterExtraeParametros(): void
    {
        $router = new Router();
        $router->get('/vigilancias/{id}/cambios/{snapshotId}', static fn (string $id, string $snapshotId) => "$id-$snapshotId");
        $router->get('/feed/{token:hex}.xml', static fn (string $token) => $token);

        self::assertSame('7-42', $router->dispatch('GET', '/vigilancias/7/cambios/42'));
        self::assertSame('abc123', $router->dispatch('GET', '/feed/abc123.xml'));
    }

    public function testRouter404Y405(): void
    {
        $router = new Router();
        $router->post('/login', static fn () => 'ok');

        try {
            $router->dispatch('GET', '/login');
            self::fail('Debía lanzar 405');
        } catch (HttpError $e) {
            self::assertSame(405, $e->getCode());
        }

        $this->expectExceptionCode(404);
        $router->dispatch('GET', '/vigilancias/abc');
    }

    public function testFormularioValidoNormaliza(): void
    {
        $form = new WatchForm(5);
        $ok = $form->validate([
            'url' => 'https://ejemplo.com/ofertas',
            'name' => '',
            'selector' => '.precio',
            'frequency_minutes' => '30',
            'threshold_percent' => '2,5',
            'ignore_noise' => '1',
            'telegram_chat_id' => '-100123',
        ]);

        self::assertTrue($ok, implode(', ', $form->errors));
        self::assertSame('ejemplo.com', $form->data['name']);
        self::assertSame(30, $form->data['frequency_minutes']);
        self::assertSame(2.5, $form->data['threshold_percent']);
        self::assertSame(0, $form->data['notify_email']);
        self::assertSame(1, $form->data['ignore_noise']);
    }

    public function testFormularioDetectaErrores(): void
    {
        $form = new WatchForm(5);
        $form->validate([
            'url' => 'javascript:alert(1)',
            'selector' => 'li:hover',
            'frequency_minutes' => '1',
            'threshold_percent' => '150',
            'ignore_patterns' => '/(sin cerrar/',
            'telegram_chat_id' => 'hola mundo',
        ]);

        self::assertSame(
            ['url', 'selector', 'frequency_minutes', 'threshold_percent', 'ignore_patterns', 'telegram_chat_id'],
            array_keys($form->errors)
        );
    }

    public function testRssValido(): void
    {
        $xml = RssFeed::build(
            ['id' => 3, 'name' => 'Ofertas & más', 'url' => 'https://ejemplo.com/'],
            [['id' => 9, 'created_at' => '2026-12-11 10:00:00', 'change_percent' => '12.5', 'lines_added' => 1, 'lines_removed' => 1, 'diff_html' => '<table>…</table>']],
            'http://localhost:8080'
        );

        $doc = simplexml_load_string($xml);
        self::assertNotFalse($doc);
        self::assertSame('Cambios en Ofertas & más', (string) $doc->channel->title);
        self::assertSame('http://localhost:8080/vigilancias/3/cambios/9', (string) $doc->channel->item->link);
        self::assertStringContainsString('12,5 %', (string) $doc->channel->item->title);
        self::assertSame('<table>…</table>', (string) $doc->channel->item->description);
    }
}

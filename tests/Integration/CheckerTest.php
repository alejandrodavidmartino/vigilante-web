<?php

declare(strict_types=1);

namespace Vigilante\Tests\Integration;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Vigilante\Diff\LineDiff;
use Vigilante\Extract\Extractor;
use Vigilante\Fetch\FetchException;
use Vigilante\Fetch\FetchResult;
use Vigilante\Fetch\PageFetcher;
use Vigilante\Monitor\Checker;
use Vigilante\Monitor\CheckResult;
use Vigilante\Notify\Dispatcher;
use Vigilante\Notify\Message;
use Vigilante\Notify\NotificationFailed;
use Vigilante\Notify\Notifier;
use Vigilante\Storage\Database;
use Vigilante\Storage\SnapshotRepository;
use Vigilante\Storage\UserRepository;
use Vigilante\Storage\WatchRepository;

/**
 * Recorre el ciclo completo con SQLite en memoria, una "web" falsa que
 * devuelve los HTML de ejemplo y un notificador que guarda los avisos.
 */
final class CheckerTest extends TestCase
{
    private PDO $pdo;
    private WatchRepository $watches;
    private SnapshotRepository $snapshots;
    private FakeFetcher $fetcher;
    private RecordingNotifier $notifier;
    private Checker $checker;
    private int $userId;

    protected function setUp(): void
    {
        $this->pdo = Database::fromDsn('sqlite::memory:');
        Database::migrate($this->pdo, dirname(__DIR__, 2));
        $this->watches = new WatchRepository($this->pdo);
        $this->snapshots = new SnapshotRepository($this->pdo);
        $this->fetcher = new FakeFetcher();
        $this->notifier = new RecordingNotifier();
        $this->checker = new Checker(
            $this->watches,
            $this->snapshots,
            $this->fetcher,
            new Extractor(),
            new LineDiff(),
            new Dispatcher([$this->notifier]),
            'http://localhost:8080',
        );
        $this->userId = (new UserRepository($this->pdo))->create('ana@ejemplo.com', 'una contraseña larga');
    }

    /** @param array<string, mixed> $overrides */
    private function watch(array $overrides = []): array
    {
        $id = $this->watches->create($this->userId, $overrides + [
            'name' => 'Cafetera',
            'url' => 'https://tienda.ejemplo/cafetera',
            'selector' => null,
            'frequency_minutes' => 60,
            'threshold_percent' => 0,
            'ignore_noise' => 1,
            'notify_email' => 1,
            'active' => 1,
        ]);

        return $this->watches->findWithOwner($id);
    }

    private function serve(string $fixture): void
    {
        $this->fetcher->body = (string) file_get_contents(__DIR__ . '/../fixtures/' . $fixture);
    }

    public function testPrimeraComprobacionGuardaVersionInicialSinAvisar(): void
    {
        $watch = $this->watch();
        $this->serve('tienda-v1.html');

        $result = $this->checker->check($watch, new DateTimeImmutable('2026-12-11 10:00:00'));

        self::assertSame(CheckResult::BASELINE, $result->status);
        self::assertCount(1, $this->snapshots->listForWatch((int) $watch['id']));
        self::assertSame([], $this->notifier->sent);
        self::assertSame('2026-12-11 11:00:00', $this->watches->find((int) $watch['id'])['next_check_at']);
    }

    public function testMismaPaginaNoCreaVersion(): void
    {
        $watch = $this->watch();
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);

        self::assertSame(CheckResult::UNCHANGED, $this->checker->check($watch)->status);
        self::assertCount(1, $this->snapshots->listForWatch((int) $watch['id']));
    }

    public function testCambioDePrecioAvisaConElDiff(): void
    {
        $watch = $this->watch(['selector' => '.precio']);
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);

        $this->serve('tienda-v2.html');
        $result = $this->checker->check($watch);

        self::assertSame(CheckResult::CHANGED, $result->status);
        self::assertSame(100.0, $result->changePercent);
        self::assertCount(1, $this->notifier->sent);
        $message = $this->notifier->sent[0];
        self::assertSame('Cambio en «Cafetera» (100 %)', $message->subject);
        self::assertStringContainsString("- 49,99 €\n+ 44,99 €", $message->text);
        self::assertMatchesRegularExpression('#^http://localhost:8080/vigilancias/\d+/cambios/\d+$#', $message->link);
        self::assertNotNull($this->watches->find((int) $watch['id'])['last_changed_at']);
    }

    public function testElRuidoNoCuentaComoCambio(): void
    {
        // Solo cambian fecha, hora, contador de visitas y token… y el stock.
        $watch = $this->watch(['ignore_patterns' => '/Quedan \d+ unidades/']);
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);

        $this->serve('tienda-v2.html');
        $html = str_replace(['44,99'], ['49,99'], $this->fetcher->body);
        $this->fetcher->body = $html;

        self::assertSame(CheckResult::UNCHANGED, $this->checker->check($watch)->status);
    }

    public function testSinFiltroDeRuidoLaFechaSiCuenta(): void
    {
        $watch = $this->watch(['ignore_noise' => 0, 'selector' => 'footer']);
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);
        $this->serve('tienda-v2.html');

        self::assertSame(CheckResult::CHANGED, $this->checker->check($watch)->status);
    }

    public function testUmbralAcumulaCambiosPequenos(): void
    {
        $lines = static fn (int $changed): string => '<ul>' . implode('', array_map(
            static fn (int $i): string => '<li>' . ($i <= $changed ? "cambiada $i" : "línea $i") . '</li>',
            range(1, 20)
        )) . '</ul>';

        $watch = $this->watch(['threshold_percent' => 8, 'ignore_noise' => 0]);
        $this->fetcher->body = $lines(0);
        $this->checker->check($watch);

        $this->fetcher->body = $lines(1); // 2/40 = 5 %
        self::assertSame(CheckResult::BELOW_THRESHOLD, $this->checker->check($watch)->status);

        $this->fetcher->body = $lines(2); // 4/40 = 10 % respecto a la versión guardada
        self::assertSame(CheckResult::CHANGED, $this->checker->check($watch)->status);
        self::assertCount(1, $this->notifier->sent);
    }

    public function testErroresSeguidosAvisanUnaVez(): void
    {
        $watch = $this->watch();
        $this->fetcher->fail = 'timeout';

        for ($i = 1; $i <= Checker::ERROR_ALERT_AFTER + 1; $i++) {
            self::assertSame(CheckResult::ERROR, $this->checker->check($watch)->status);
        }

        self::assertCount(1, $this->notifier->sent);
        self::assertStringContainsString('está fallando', $this->notifier->sent[0]->subject);
        $row = $this->watches->find((int) $watch['id']);
        self::assertSame(Checker::ERROR_ALERT_AFTER + 1, (int) $row['error_count']);

        $this->fetcher->fail = null;
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);
        self::assertSame(0, (int) $this->watches->find((int) $watch['id'])['error_count']);
    }

    public function testHttp404EsError(): void
    {
        $watch = $this->watch();
        $this->fetcher->status = 404;
        $this->fetcher->body = 'No encontrado';

        $result = $this->checker->check($watch);

        self::assertSame(CheckResult::ERROR, $result->status);
        self::assertStringContainsString('404', $result->detail);
    }

    public function testSelectorQueDesapareceEsError(): void
    {
        $watch = $this->watch(['selector' => '#convocatorias']);
        $this->serve('tienda-v1.html');

        self::assertSame(CheckResult::ERROR, $this->checker->check($watch)->status);
        self::assertStringContainsString('#convocatorias', (string) $this->watches->find((int) $watch['id'])['last_error']);
    }

    public function testFalloDeEnvioNoPierdeElCambio(): void
    {
        $watch = $this->watch(['selector' => '.precio']);
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);
        $this->notifier->failWith = 'SMTP caído';
        $this->serve('tienda-v2.html');

        $result = $this->checker->check($watch);

        self::assertSame(CheckResult::CHANGED, $result->status);
        self::assertSame(['SMTP caído'], $result->notifyErrors);
        self::assertCount(2, $this->snapshots->listForWatch((int) $watch['id']));
    }

    public function testDueSoloDevuelveLasQueTocan(): void
    {
        $a = $this->watch(['name' => 'A']);
        $b = $this->watch(['name' => 'B']);
        $this->watch(['name' => 'Pausada', 'active' => 0]);
        $now = new DateTimeImmutable('2026-12-11 10:00:00');
        $this->serve('tienda-v1.html');
        $this->checker->check($a, $now);

        $due = array_column($this->watches->due($now->modify('+30 minutes')), 'name');

        self::assertSame(['B'], $due);
        // Las nunca comprobadas (next_check_at NULL) van primero.
        self::assertSame(['B', 'A'], array_column($this->watches->due($now->modify('+61 minutes')), 'name'));
        self::assertSame('ana@ejemplo.com', $this->watches->due($now)[0]['user_email']);
        unset($b);
    }

    public function testBorrarUsuarioBorraEnCascada(): void
    {
        $watch = $this->watch();
        $this->serve('tienda-v1.html');
        $this->checker->check($watch);

        $this->pdo->exec('DELETE FROM users');

        self::assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM snapshots')->fetchColumn());
    }
}

final class FakeFetcher implements PageFetcher
{
    public string $body = '';
    public int $status = 200;
    public ?string $fail = null;

    public function fetch(string $url): FetchResult
    {
        if ($this->fail !== null) {
            throw new FetchException($this->fail);
        }

        return new FetchResult($this->status, $this->body, $url, 'text/html; charset=utf-8');
    }
}

final class RecordingNotifier implements Notifier
{
    /** @var list<Message> */
    public array $sent = [];
    public ?string $failWith = null;

    public function supports(array $watch): bool
    {
        return true;
    }

    public function send(array $watch, Message $message): void
    {
        if ($this->failWith !== null) {
            throw new NotificationFailed($this->failWith);
        }
        $this->sent[] = $message;
    }
}

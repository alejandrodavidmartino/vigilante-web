<?php

declare(strict_types=1);

namespace Vigilante;

use PDO;
use Vigilante\Diff\LineDiff;
use Vigilante\Extract\Extractor;
use Vigilante\Fetch\CurlFetcher;
use Vigilante\Fetch\DomainThrottle;
use Vigilante\Fetch\PageFetcher;
use Vigilante\Fetch\UrlGuard;
use Vigilante\Monitor\Checker;
use Vigilante\Notify\Dispatcher;
use Vigilante\Notify\EmailNotifier;
use Vigilante\Notify\TelegramNotifier;
use Vigilante\Storage\Database;
use Vigilante\Storage\SnapshotRepository;
use Vigilante\Storage\UserRepository;
use Vigilante\Storage\WatchRepository;

/** Composición de dependencias: un único sitio donde se crean los servicios. */
final class App
{
    private ?PDO $pdo = null;
    private ?PageFetcher $fetcher = null;

    public function __construct(public readonly Config $config)
    {
        date_default_timezone_set($config->get('APP_TIMEZONE', 'Europe/Madrid'));
    }

    public static function boot(): self
    {
        return new self(Config::load(dirname(__DIR__)));
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= Database::connect($this->config);
    }

    public function users(): UserRepository
    {
        return new UserRepository($this->pdo());
    }

    public function watches(): WatchRepository
    {
        return new WatchRepository($this->pdo());
    }

    public function snapshots(): SnapshotRepository
    {
        return new SnapshotRepository($this->pdo());
    }

    public function urlGuard(): UrlGuard
    {
        return new UrlGuard($this->config->bool('FETCH_ALLOW_PRIVATE'));
    }

    public function fetcher(): PageFetcher
    {
        return $this->fetcher ??= new CurlFetcher(
            $this->urlGuard(),
            new DomainThrottle((float) $this->config->int('FETCH_DOMAIN_INTERVAL', 5)),
            $this->config->get('FETCH_USER_AGENT', 'VigilanteWeb/1.0 (+' . $this->config->appUrl() . ')'),
            $this->config->int('FETCH_TIMEOUT', 30),
            $this->config->int('FETCH_RETRIES', 2),
            $this->config->int('FETCH_MAX_KB', 5120) * 1024,
        );
    }

    public function dispatcher(): Dispatcher
    {
        $c = $this->config;

        return new Dispatcher([
            new EmailNotifier(
                $c->get('MAIL_HOST'),
                $c->int('MAIL_PORT', 587),
                $c->get('MAIL_USERNAME'),
                $c->get('MAIL_PASSWORD'),
                strtolower($c->get('MAIL_ENCRYPTION', 'tls')),
                $c->get('MAIL_FROM', 'vigilante@localhost'),
                $c->get('MAIL_FROM_NAME', 'Vigilante web'),
            ),
            new TelegramNotifier($c->get('TELEGRAM_BOT_TOKEN')),
        ]);
    }

    public function checker(): Checker
    {
        return new Checker(
            $this->watches(),
            $this->snapshots(),
            $this->fetcher(),
            new Extractor(),
            new LineDiff(),
            $this->dispatcher(),
            $this->config->appUrl(),
        );
    }
}

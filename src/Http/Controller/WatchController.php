<?php

declare(strict_types=1);

namespace Vigilante\Http\Controller;

use Throwable;
use Vigilante\Diff\DiffFormatter;
use Vigilante\Diff\LineDiff;
use Vigilante\Extract\Extractor;
use Vigilante\Extract\NoiseFilter;
use Vigilante\Fetch\PageFetcher;
use Vigilante\Http\HttpError;
use Vigilante\Http\Session;
use Vigilante\Http\View;
use Vigilante\Http\WatchForm;
use Vigilante\Monitor\Checker;
use Vigilante\Monitor\CheckResult;
use Vigilante\Storage\SnapshotRepository;
use Vigilante\Storage\WatchRepository;

final class WatchController
{
    public function __construct(
        private readonly int $userId,
        private readonly WatchRepository $watches,
        private readonly SnapshotRepository $snapshots,
        private readonly View $view,
        private readonly PageFetcher $fetcher,
        private readonly Checker $checker,
        private readonly int $minFrequency,
        private readonly string $appUrl,
    ) {
    }

    public function index(): string
    {
        return $this->view->render('watches/index', [
            'title' => 'Mis vigilancias',
            'watches' => $this->watches->allForUser($this->userId),
        ]);
    }

    public function create(): string
    {
        return $this->form(WatchForm::defaults(), [], null);
    }

    public function store(): string
    {
        $form = new WatchForm($this->minFrequency);
        $valid = $form->validate($_POST);
        if (isset($_POST['preview']) || !$valid) {
            return $this->form($form->data, $form->errors, null, $valid && isset($_POST['preview']));
        }
        $id = $this->watches->create($this->userId, $form->data);
        Session::flash('Vigilancia creada. La primera comprobación guarda la versión de partida.');
        redirect("/vigilancias/$id");
    }

    public function edit(string $id): string
    {
        $watch = $this->own((int) $id);

        return $this->form($watch, [], $watch);
    }

    public function update(string $id): string
    {
        $watch = $this->own((int) $id);
        $form = new WatchForm($this->minFrequency);
        $valid = $form->validate($_POST);
        if (isset($_POST['preview']) || !$valid) {
            return $this->form($form->data, $form->errors, $watch, $valid && isset($_POST['preview']));
        }
        $this->watches->update((int) $watch['id'], $this->userId, $form->data);
        Session::flash('Cambios guardados.');
        redirect('/vigilancias/' . $watch['id']);
    }

    public function delete(string $id): never
    {
        $watch = $this->own((int) $id);
        $this->watches->delete((int) $watch['id'], $this->userId);
        Session::flash(sprintf('Vigilancia «%s» borrada.', $watch['name']));
        redirect('/vigilancias');
    }

    public function checkNow(string $id): never
    {
        $this->own((int) $id);
        $watch = $this->watches->findWithOwner((int) $id);
        $result = $this->checker->check($watch);
        [$message, $type] = match ($result->status) {
            CheckResult::BASELINE => ['Versión inicial guardada.', 'ok'],
            CheckResult::UNCHANGED => ['Sin cambios desde la última versión.', 'ok'],
            CheckResult::BELOW_THRESHOLD => ['Hay cambios, pero por debajo del umbral (' . $result->detail . ').', 'ok'],
            CheckResult::CHANGED => ['¡Cambio detectado! ' . $result->detail . ' líneas.', 'ok'],
            default => ['Error: ' . $result->detail, 'error'],
        };
        Session::flash($message, $type);
        foreach ($result->notifyErrors as $error) {
            Session::flash('Aviso no enviado: ' . $error, 'error');
        }
        redirect('/vigilancias/' . $id);
    }

    public function show(string $id): string
    {
        $watch = $this->own((int) $id);

        return $this->view->render('watches/show', [
            'title' => $watch['name'],
            'watch' => $watch,
            'snapshots' => $this->snapshots->listForWatch((int) $watch['id']),
            'feedUrl' => sprintf('%s/feed/%s.xml', $this->appUrl, $watch['feed_token']),
        ]);
    }

    public function diff(string $id, string $snapshotId): string
    {
        $watch = $this->own((int) $id);
        $snapshot = $this->snapshots->find((int) $snapshotId, (int) $watch['id']) ?? throw HttpError::notFound();
        $previous = $this->snapshots->previous((int) $snapshot['id'], (int) $watch['id']);
        $diff = (new LineDiff())->compare((string) ($previous['content'] ?? ''), (string) $snapshot['content']);

        return $this->view->render('watches/diff', [
            'title' => 'Cambio en ' . $watch['name'],
            'watch' => $watch,
            'snapshot' => $snapshot,
            'previous' => $previous,
            'diffHtml' => DiffFormatter::toHtml($diff, isset($_GET['completo']) ? PHP_INT_MAX : 3),
            'full' => isset($_GET['completo']),
        ]);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     * @param array<string, mixed>|null $watch
     */
    private function form(array $values, array $errors, ?array $watch, bool $preview = false): string
    {
        $previewText = null;
        $previewError = null;
        if ($preview) {
            try {
                $page = $this->fetcher->fetch((string) $values['url']);
                if (!$page->isSuccess()) {
                    throw new \RuntimeException('La página respondió HTTP ' . $page->status);
                }
                $text = (new Extractor())->extract($page->body, $values['selector']);
                $previewText = NoiseFilter::fromText((bool) $values['ignore_noise'], $values['ignore_patterns'])->apply($text);
            } catch (Throwable $e) {
                $previewError = $e->getMessage();
            }
        }

        return $this->view->render('watches/form', [
            'title' => $watch === null ? 'Nueva vigilancia' : 'Editar «' . $watch['name'] . '»',
            'values' => $values,
            'errors' => $errors,
            'watch' => $watch,
            'previewText' => $previewText,
            'previewError' => $previewError,
            'minFrequency' => $this->minFrequency,
        ], $errors === [] ? 200 : 422);
    }

    /** @return array<string, mixed> */
    private function own(int $id): array
    {
        return $this->watches->findForUser($id, $this->userId) ?? throw HttpError::notFound();
    }
}

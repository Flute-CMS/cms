<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Action;

use Flute\Admin\UI\Support\UrlSanitizer;

/**
 * Declarative result of an admin action; EventSerializer turns it into HTMX response headers.
 */
final class ActionResult
{
    /** @var list<array{event: string, payload: mixed}> */
    private array $operations = [];

    private ?string $redirect = null;

    private ?string $location = null;

    private bool $ok = true;

    private bool $dedicatedAudit = false;

    public static function make(): self
    {
        return new self();
    }

    public function toast(string $message, string $type = 'success'): self
    {
        return $this->push('flute:toast', ['message' => $message, 'type' => $type]);
    }

    /**
     * $url is sanitized here: it is often built from entity data, and an unsafe scheme would become a live href.
     */
    public function toastWithAction(
        string $message,
        string $label,
        string $url,
        string $type = 'success',
        ?string $title = null,
    ): self {
        $href = UrlSanitizer::clean($url);

        if ($href === null) {
            return $this->toast($message, $type);
        }

        $payload = [
            'message' => $message,
            'type' => $type,
            'action' => ['label' => $label, 'href' => $href, 'dismiss' => true],
        ];

        if ($title !== null) {
            $payload['title'] = $title;
        }

        return $this->push('flute:toast', $payload);
    }

    /**
     * An unsafe link is dropped together with its button.
     *
     * @param list<array{label: string, href?: string, wire?: array{surface: string, action: string, params?: array<string, scalar>}}> $actions
     */
    public function toastWithActions(string $message, array $actions, string $type = 'success'): self
    {
        $offered = [];
        foreach (array_slice($actions, 0, 2) as $action) {
            if (isset($action['wire'])) {
                $offered[] = ['label' => $action['label'], 'wire' => $action['wire']];

                continue;
            }
            $href = UrlSanitizer::clean($action['href'] ?? '');
            if ($href !== null) {
                $offered[] = ['label' => $action['label'], 'href' => $href, 'dismiss' => true];
            }
        }

        return (
            $offered === []
                ? $this->toast($message, $type)
                : $this->push('flute:toast', ['message' => $message, 'type' => $type, 'actions' => $offered])
        );
    }

    public function openSurface(string $id, array $payload = []): self
    {
        return $this->push('flute:surface.open', ['id' => $id] + $payload);
    }

    public function closeSurface(string $id): self
    {
        return $this->push('flute:surface.close', ['id' => $id]);
    }

    /**
     * Re-fetch a component from its wire fragment endpoint.
     * The fragment GET is a fresh request: state the action received (e.g. a page number) must be passed in $params.
     *
     * @param array<string, scalar> $params Appended to the fragment query string.
     */
    public function reload(string $componentId, array $params = []): self
    {
        $payload = ['id' => $componentId];
        if ($params !== []) {
            $payload['params'] = $params;
        }

        return $this->push('flute:component.reload', $payload);
    }

    /** `$morph`: the new markup is morphed onto the live element — what did not change keeps its nodes, state and motion. */
    public function replace(string $selector, string $html, bool $morph = false): self
    {
        return $this->push(
            'flute:component.replace',
            $morph
                ? ['target' => $selector, 'html' => $html, 'morph' => true]
                : ['target' => $selector, 'html' => $html],
        );
    }

    public function markClean(string $formId, ?string $snapshot = null): self
    {
        $payload = ['id' => $formId];
        if ($snapshot !== null) {
            $payload['snapshot'] = $snapshot;
        }

        return $this->push('flute:form.clean', $payload);
    }

    public function event(string $name, array $payload = []): self
    {
        return $this->push($name, $payload);
    }

    public function redirect(string $url): self
    {
        $this->redirect = UrlSanitizer::sanitize($url);

        return $this;
    }

    public function location(string $url): self
    {
        $this->location = UrlSanitizer::sanitize($url);

        return $this;
    }

    /**
     * A handler's own result, sent from a window that only collected its input: a success closes that window and
     * refreshes the page behind it, unless the result already leads somewhere or opens the next window.
     */
    public function finishing(string $surface, string $url): self
    {
        if (!$this->ok || in_array('flute:surface.open', array_column($this->operations, 'event'), true)) {
            return $this;
        }
        $this->closeSurface($surface);

        return $this->redirect === null && $this->location === null ? $this->location($url) : $this;
    }

    /**
     * @param array<string, string|string[]> $errors
     */
    public function validationErrors(array $errors): self
    {
        $this->ok = false;

        return $this->push('flute:form.errors', ['errors' => $errors]);
    }

    /**
     * A soft stop shown as a caution, not an error: the handler lets the same submit through on the second try.
     *
     * @param array<string, string> $warnings
     */
    public function fieldWarnings(array $warnings): self
    {
        $this->ok = false;

        return $this->push('flute:form.errors', ['errors' => $warnings, 'tone' => 'warning']);
    }

    public function isOk(): bool
    {
        return $this->ok;
    }

    /**
     * Skips the generic ActionExecutor audit row: the handler already wrote a richer one.
     */
    public function withDedicatedAudit(): self
    {
        $this->dedicatedAudit = true;

        return $this;
    }

    public function hasDedicatedAudit(): bool
    {
        return $this->dedicatedAudit;
    }

    public function getRedirect(): ?string
    {
        return $this->redirect;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    /**
     * @return list<array{event: string, payload: mixed}>
     */
    public function operations(): array
    {
        return $this->operations;
    }

    private function push(string $event, mixed $payload): self
    {
        // A refusal told by an error toast is not a success: no audit row, no follow-up step.
        if ($event === 'flute:toast' && ( $payload['type'] ?? null ) === 'error') {
            $this->ok = false;
        }
        $this->operations[] = ['event' => $event, 'payload' => $payload];

        return $this;
    }
}

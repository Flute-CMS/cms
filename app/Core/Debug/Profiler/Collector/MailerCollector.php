<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Services\EmailService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mailer panel: emails sent this request. EmailService builds its Mailer without a dispatcher and keeps no
 * per-request send log, so there is nothing to tap without a hook inside it.
 *
 * ponytail: so we degrade honestly. We resolve the real, shared EmailService and,
 * if it exposes a sent-messages accessor ({@see EmailService::getSentMessages()}),
 * render its rows; otherwise the panel shows an honest "capture not wired" state
 * rather than faking sends. The moment such an accessor is added, this lights up
 * with zero further change here.
 */
final class MailerCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        [$emails, $available] = $this->readSentMessages();

        $this->setData([
            'available' => $available,
            'count' => count($emails),
            'emails' => $emails,
        ]);
    }

    public function getName(): string
    {
        return 'mailer';
    }

    /** Hidden in the toolbar when no mail was sent. */
    public function getToolbarSegment(): ?string
    {
        $count = $this->getInt('count');

        return $count > 0 ? (string) $count : null;
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<rect x="3" y="5" width="18" height="14" rx="2"></rect>'
            . '<path d="M3 7l9 6l9 -6"></path></svg>'
        );
    }

    /**
     * @return array{0:array<int,array{to:string,subject:string,from:string}>,1:bool}
     *         [rows, availableFlag] — availableFlag is false when the service exposes
     *         no per-request sent-message accessor (honest "capture not wired").
     */
    private function readSentMessages(): array
    {
        try {
            $service = function_exists('app') ? app(EmailService::class) : null;

            // ponytail: capability probe — no parallel mail-log infra is invented;
            // we read the real service's log only if it publishes one.
            if ($service !== null && method_exists($service, 'getSentMessages')) {
                $rows = [];
                foreach ($service->getSentMessages() as $msg) {
                    $rows[] = $this->normalizeMessage($msg);
                }

                return [$rows, true];
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a profiler collector must never throw into the kernel.
        }

        return [[], false];
    }

    /**
     * @param mixed $msg
     * @return array{to:string,subject:string,from:string}
     */
    private function normalizeMessage(mixed $msg): array
    {
        $get = static function (string $key) use ($msg): string {
            if (is_array($msg)) {
                return (string) ( $msg[$key] ?? '' );
            }
            if (is_object($msg) && isset($msg->{$key})) {
                return (string) $msg->{$key};
            }

            return '';
        };

        return [
            'to' => $get('to'),
            'subject' => $get('subject'),
            'from' => $get('from'),
        ];
    }
}

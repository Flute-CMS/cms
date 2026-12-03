<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Services\EmailService;

final class SendEmailJob implements JobInterface
{
    public function handle(array $payload): void
    {
        $to = (string) ( $payload['to'] ?? '' );
        $subject = (string) ( $payload['subject'] ?? '' );
        $body = (string) ( $payload['body'] ?? '' );
        $text = isset($payload['text']) ? (string) $payload['text'] : null;

        if ($to === '' || $subject === '') {
            return;
        }

        app(EmailService::class)->send($to, $subject, $body, sync: true, text: $text);
    }
}

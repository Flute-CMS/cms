<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Exception;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Mail\EmailRenderer;
use Flute\Core\Mail\EmailTemplateCatalog;
use Flute\Core\Modules\Auth\Events\PasswordResetRequestedEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Queue\Jobs\SendEmailJob;
use Flute\Core\Queue\QueueService;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;
use Throwable;

class EmailService
{
    private ?MailerInterface $mailer = null;

    /**
     * @var array|null
     */
    private ?array $mailConfig = null;

    /**
     * Per-request log of send() calls, read by the profiler's Mailer panel
     * (dev-only). Static so the collector sees it regardless of how it resolves
     * the service. @var array<int,array{to:string,subject:string,from:string,queued:bool}>
     */
    private static array $sentMessages = [];

    /** @return array<int,array{to:string,subject:string,from:string,queued:bool}> */
    public function getSentMessages(): array
    {
        return self::$sentMessages;
    }

    /** Mail can leave the site: SMTP is switched on and has a host. */
    public static function isConfigured(): bool
    {
        return !empty(config('mail.smtp')) && trim((string) config('mail.host')) !== '';
    }

    /**
     * @param string|null $text plain-text alternative; omitted = HTML only
     * @throws Throwable when a synchronous send fails
     */
    public function send(string $to, string $subject, string $body, bool $sync = false, ?string $text = null): void
    {
        $willQueue = !$sync && config('queue.default') !== 'sync';

        if (function_exists('is_debug') && is_debug()) {
            self::$sentMessages[] = [
                'to' => $to,
                'subject' => $subject,
                'from' => (string) ( $this->mailConfig['from'] ?? '' ),
                'queued' => $willQueue,
            ];
        }

        if ($willQueue) {
            // Mail switched off: a queued job could only fail, and fail again on every retry.
            if (empty(config('mail.smtp'))) {
                return;
            }

            app(QueueService::class)->push(SendEmailJob::class, [
                'to' => $to,
                'subject' => $subject,
                'body' => $body,
                'text' => $text,
            ]);

            return;
        }

        try {
            $this->configureMail();

            $defaultDomain = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
            $fromEmail = $this->mailConfig['from'] ?? 'no-reply@' . $defaultDomain;

            $email = (new Email())
                ->from($fromEmail)
                ->to($to)
                ->subject($subject)
                ->html($body);

            if ($text !== null && $text !== '') {
                $email->text($text);
            }

            $this->mailer->send($email);
        } catch (Throwable $e) {
            logs()->error("Email send failed: {$e->getMessage()}");

            throw $e;
        }
    }

    /**
     * Render an editable template (EmailTemplateCatalog key) through the global
     * layout and send it with its plain-text part.
     *
     * @param array<string, mixed> $data
     * @throws Throwable when a synchronous send fails
     */
    public function sendTemplate(
        string $to,
        string $key,
        array $data = [],
        ?string $locale = null,
        bool $sync = false,
    ): void {
        $mail = app(EmailRenderer::class)->render($key, $data, $locale);

        $this->send($to, $mail['subject'], $mail['html'], $sync, $mail['text']);
    }

    public function handlePasswordReset(PasswordResetRequestedEvent $event): void
    {
        try {
            $user = $event->getUser();

            if (!$this->hasValidRecipient($user->email ?? null)) {
                logs()->warning('Email reset skipped: user has no valid email.', [
                    'user_id' => $user->id ?? null,
                ]);

                return;
            }

            $rawToken = $event->getToken()->rawToken;

            if (empty($rawToken)) {
                logs()->error('Email reset skipped: reset token has no raw value (hashed-at-rest).', [
                    'user_id' => $user->id ?? null,
                ]);

                return;
            }

            $this->sendTemplate(
                $user->email,
                EmailTemplateCatalog::PASSWORD_RESET,
                [
                    'url' => url('reset/' . $rawToken)->get(),
                    'name' => $user->name,
                ],
                $user->locale,
            );
        } catch (Throwable $e) {
            logs()->error("Email reset failed: {$e->getMessage()}");
        }
    }

    public function handleRegistered(UserRegisteredEvent $event): void
    {
        if (!config('auth.registration.confirm_email')) {
            return;
        }

        $this->sendConfirmation($event->getUser());
    }

    /** Sends the sign-up link again at most once in the cooldown of its token. */
    public function sendConfirmation(User $user): void
    {
        try {
            if (!$this->hasValidRecipient($user->email ?? null)) {
                logs()->warning('Email registration skipped: user has no valid email.', [
                    'user_id' => $user->id ?? null,
                ]);

                return;
            }

            $verificationToken = auth()->createVerificationToken($user)->rawToken;

            $this->sendTemplate(
                $user->email,
                EmailTemplateCatalog::EMAIL_CONFIRMATION,
                [
                    'url' => url('confirm/' . $verificationToken)->get(),
                    'name' => $user->name,
                ],
                $user->locale,
            );
        } catch (AccountNotVerifiedException) {
            return;
        } catch (Throwable $e) {
            logs()->error("Email registration failed: {$e->getMessage()}");
        }
    }

    private function hasValidRecipient(?string $email): bool
    {
        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Configures email parameters.
     * Initialization occurs only on the first call.
     */
    private function configureMail(): void
    {
        if ($this->mailer !== null) {
            return;
        }

        $this->mailConfig = (array) config('mail');

        if (empty($this->mailConfig['smtp'])) {
            throw new Exception('SMTP is disabled.');
        }

        $host = (string) ( $this->mailConfig['host'] ?? '' );
        if ($host === '') {
            throw new Exception('SMTP host is not configured.');
        }

        $port = (int) ( $this->mailConfig['port'] ?? 0 );
        if ($port < 1 || $port > 65535) {
            $port = 0;
        }

        $secure = strtolower((string) ( $this->mailConfig['secure'] ?? 'tls' ));
        $scheme = $secure === 'ssl' ? 'smtps' : 'smtp';

        $username = (string) ( $this->mailConfig['username'] ?? '' );
        $password = (string) ( $this->mailConfig['password'] ?? '' );

        $timeout = $this->mailConfig['timeout'] ?? 5;
        $timeout = is_numeric($timeout) ? (float) $timeout : 5.0;
        if ($timeout <= 0) {
            $timeout = 5.0;
        }

        $query = [
            'timeout' => $timeout,
        ];

        $authMode = (string) ( $this->mailConfig['auth_mode'] ?? '' );
        if ($authMode !== '') {
            $query['auth_mode'] = $authMode;
        }

        // STARTTLS: smtp://... ?encryption=tls
        if ($secure === 'tls') {
            $query['encryption'] = 'tls';
        }

        $dsn = $scheme . '://';
        if ($username !== '') {
            $dsn .= rawurlencode($username);
            if ($password !== '') {
                $dsn .= ':' . rawurlencode($password);
            }
            $dsn .= '@';
        }
        $dsn .= $host;
        if ($port > 0) {
            $dsn .= ':' . $port;
        }
        $dsn .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $transport = Transport::fromDsn($dsn);
        $this->mailer = new Mailer($transport);
    }
}

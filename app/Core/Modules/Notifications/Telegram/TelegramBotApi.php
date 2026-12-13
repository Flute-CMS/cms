<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Resilience\ProxyUrl;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Bot API client: `call()` returns `result` or throws a TelegramApiException; the token sits in the URL, so never in a message.
 */
final class TelegramBotApi
{
    public function __construct(
        private readonly string $token,
        private readonly ?ClientInterface $client = null,
    ) {
    }

    public static function configured(?ClientInterface $client = null): self
    {
        return new self(trim((string) config('app.telegram_bot_token', '')), $client);
    }

    public static function client(): ClientInterface
    {
        $options = ProxyUrl::guzzle((string) config('app.telegram_proxy', ''));
        if ($options !== []) {
            // The default 2 s connect budget also has to cover the proxy handshake, its own connect and TLS:
            // through a distant proxy it runs out, the call fails and five such failures shut Telegram off for a minute.
            $options += ['connect_timeout' => 5.0, 'timeout' => 10.0];
        }

        return OutboundHttp::client('telegram', $options);
    }

    /**
     * `app.telegram_api_url` points at a self-hosted Bot API server or a mirror
     * where api.telegram.org is blocked.
     */
    public static function base(): string
    {
        $url = rtrim(trim((string) config('app.telegram_api_url', '')), '/');

        return ( $url !== '' ? $url : 'https://api.telegram.org' ) . '/bot';
    }

    /**
     * @param array<string, mixed> $params
     * @param float $timeout seconds for this call alone (a long poll), 0 = the client's budget
     * @throws TelegramApiException
     */
    public function call(string $method, array $params = [], float $timeout = 0): mixed
    {
        if (preg_match('/^\d{3,15}:[A-Za-z0-9_-]{20,}$/', $this->token) !== 1) {
            throw new TelegramApiException(TelegramApiException::TOKEN);
        }

        try {
            $response = ( $this->client ?? self::client() )->request(
                'POST',
                self::base() . $this->token . '/' . $method,
                ['json' => (object) $params, 'http_errors' => false] + ( $timeout > 0 ? ['timeout' => $timeout] : [] ),
            );
        } catch (GuzzleException $e) {
            throw new TelegramApiException(TelegramApiException::NETWORK, str_replace(
                $this->token,
                '***',
                $e->getMessage(),
            ));
        }

        $body = json_decode((string) $response->getBody(), true);
        if (is_array($body) && ( $body['ok'] ?? false ) === true) {
            return $body['result'] ?? null;
        }

        $wait = is_array($body) ? $body['parameters']['retry_after'] ?? null : null;

        throw TelegramApiException::fromResponse(
            (int) ( is_array($body) ? $body['error_code'] ?? $response->getStatusCode() : $response->getStatusCode() ),
            is_array($body) ? (string) ( $body['description'] ?? '' ) : '',
            is_numeric($wait) ? max(1, (int) $wait) : null,
        );
    }

    /**
     * The bytes of a file `getFile` named. Past `$maxBytes` the download stops and fails with status 413;
     * the file host never redirects, so a redirect is refused.
     *
     * @throws TelegramApiException
     */
    public function download(string $filePath, int $maxBytes): string
    {
        if (preg_match('/^\d{3,15}:[A-Za-z0-9_-]{20,}$/', $this->token) !== 1) {
            throw new TelegramApiException(TelegramApiException::TOKEN);
        }
        if (preg_match('#\A[A-Za-z0-9_./-]{1,256}\z#', $filePath) !== 1 || str_contains($filePath, '..')) {
            throw new TelegramApiException(TelegramApiException::API, 'bad file path');
        }

        try {
            $response = ( $this->client ?? self::client() )->request(
                'GET',
                substr(self::base(), 0, -strlen('/bot')) . '/file/bot' . $this->token . '/' . $filePath,
                ['http_errors' => false, 'stream' => true, 'allow_redirects' => false],
            );
            if ($response->getStatusCode() !== 200) {
                throw TelegramApiException::fromResponse($response->getStatusCode(), '');
            }
            $body = $response->getBody();
            $bytes = '';
            while (!$body->eof()) {
                $bytes .= $body->read(65536);
                if (strlen($bytes) > $maxBytes) {
                    throw new TelegramApiException(TelegramApiException::API, 'file too large', 413);
                }
            }
        } catch (GuzzleException|\RuntimeException $e) {
            if ($e instanceof TelegramApiException) {
                throw $e;
            }

            throw new TelegramApiException(TelegramApiException::NETWORK, str_replace(
                $this->token,
                '***',
                $e->getMessage(),
            ));
        }

        return $bytes;
    }

    /**
     * @return array{id: int, username: string, name: string}
     * @throws TelegramApiException
     */
    public function getMe(): array
    {
        $me = $this->call('getMe');
        if (!is_array($me) || !isset($me['id'], $me['username'])) {
            throw new TelegramApiException(TelegramApiException::API, 'getMe returned no bot');
        }

        return [
            'id' => (int) $me['id'],
            'username' => (string) $me['username'],
            'name' => (string) ( $me['first_name'] ?? $me['username'] ),
        ];
    }
}

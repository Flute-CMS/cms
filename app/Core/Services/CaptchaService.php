<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Resilience\OutboundHttp;
use Throwable;

class CaptchaService
{
    public function verify(string $response, string $type): bool
    {
        if (empty($response)) {
            return false;
        }

        $action = '';
        if (str_contains($type, ':')) {
            [$type, $action] = explode(':', $type, 2);
        }

        switch ($type) {
            case 'recaptcha_v2':
                return $this->verifyRecaptcha($response);
            case 'recaptcha_v3':
                return $this->verifyRecaptchaV3($response, $action);
            case 'hcaptcha':
                return $this->verifyHcaptcha($response);
            case 'turnstile':
                return $this->verifyTurnstile($response);
            case 'yandex':
                return $this->verifyYandex($response);
            default:
                return false;
        }
    }

    public function isEnabled(string $action): bool
    {
        return config("auth.captcha.enabled.{$action}", false);
    }

    public function getType(): string
    {
        return config('auth.captcha.type', 'recaptcha_v2');
    }

    public function getSiteKey(): string
    {
        $type = $this->getType();

        switch ($type) {
            case 'recaptcha_v2':
                return config('auth.captcha.recaptcha.site_key', '');
            case 'recaptcha_v3':
                return config('auth.captcha.recaptcha_v3.site_key', '');
            case 'hcaptcha':
                return config('auth.captcha.hcaptcha.site_key', '');
            case 'turnstile':
                return config('auth.captcha.turnstile.site_key', '');
            case 'yandex':
                return config('auth.captcha.yandex.client_key', '');
            default:
                return '';
        }
    }

    public function getScriptUrl(): string
    {
        $type = $this->getType();

        switch ($type) {
            case 'recaptcha_v2':
                return 'https://www.google.com/recaptcha/api.js';
            case 'recaptcha_v3':
                $siteKey = $this->getSiteKey();
                if (empty($siteKey)) {
                    return '';
                }

                return 'https://www.google.com/recaptcha/api.js?render=' . urlencode($siteKey);
            case 'hcaptcha':
                return 'https://js.hcaptcha.com/1/api.js';
            case 'turnstile':
                return 'https://challenges.cloudflare.com/turnstile/v0/api.js';
            case 'yandex':
                return 'https://smartcaptcha.cloud.yandex.ru/captcha.js';
            default:
                return '';
        }
    }

    /**
     * Timeouts come from OutboundHttp: a 3 s budget keeps login and register responsive when the provider is slow.
     *
     * @return array<string, mixed>|null null on any transport/decode failure
     */
    private function verifyRequest(string $label, string $url, array $data): ?array
    {
        try {
            $response = OutboundHttp::client('captcha', ['timeout' => 3, 'connect_timeout' => 3])->post($url, [
                'form_params' => $data,
                'headers' => ['User-Agent' => 'Flute-CMS/1.0'],
            ]);

            $json = json_decode((string) $response->getBody(), true);

            if (json_last_error() !== JSON_ERROR_NONE || !is_array($json)) {
                logs()->error($label . ' verification failed: Invalid JSON response');

                return null;
            }

            return $json;
        } catch (Throwable $e) {
            logs()->error($label . ' verification failed: ' . $e->getMessage());

            return null;
        }
    }

    protected function verifyRecaptcha(string $response): bool
    {
        $secretKey = config('auth.captcha.recaptcha.secret_key');

        if (empty($secretKey)) {
            return false;
        }

        $json = $this->verifyRequest('reCAPTCHA', 'https://www.google.com/recaptcha/api/siteverify', [
            'secret' => $secretKey,
            'response' => $response,
            'remoteip' => request()->ip(),
        ]);

        return $json !== null && isset($json['success']) && $json['success'] === true;
    }

    protected function verifyRecaptchaV3(string $response, string $expectedAction): bool
    {
        $secretKey = config('auth.captcha.recaptcha_v3.secret_key');

        if (empty($secretKey)) {
            return false;
        }

        $threshold = (float) config('auth.captcha.recaptcha_v3.score_threshold', 0.5);
        $threshold = max(0.0, min(1.0, $threshold));

        $json = $this->verifyRequest('reCAPTCHA v3', 'https://www.google.com/recaptcha/api/siteverify', [
            'secret' => $secretKey,
            'response' => $response,
            'remoteip' => request()->ip(),
        ]);

        if ($json === null || !isset($json['success']) || $json['success'] !== true) {
            return false;
        }

        if (isset($json['score']) && (float) $json['score'] < $threshold) {
            return false;
        }

        return !( !empty($expectedAction) && isset($json['action']) && (string) $json['action'] !== $expectedAction );
    }

    protected function verifyHcaptcha(string $response): bool
    {
        $secretKey = config('auth.captcha.hcaptcha.secret_key');

        if (empty($secretKey)) {
            return false;
        }

        $json = $this->verifyRequest('hCaptcha', 'https://hcaptcha.com/siteverify', [
            'secret' => $secretKey,
            'response' => $response,
            'remoteip' => request()->ip(),
        ]);

        return $json !== null && isset($json['success']) && $json['success'] === true;
    }

    protected function verifyTurnstile(string $response): bool
    {
        $secretKey = config('auth.captcha.turnstile.secret_key');

        if (empty($secretKey)) {
            return false;
        }

        $json = $this->verifyRequest('Turnstile', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
            'secret' => $secretKey,
            'response' => $response,
            'remoteip' => request()->ip(),
        ]);

        return $json !== null && isset($json['success']) && $json['success'] === true;
    }

    protected function verifyYandex(string $response): bool
    {
        $secretKey = config('auth.captcha.yandex.server_key');

        if (empty($secretKey)) {
            return false;
        }

        $json = $this->verifyRequest('Yandex SmartCaptcha', 'https://smartcaptcha.cloud.yandex.ru/validate', [
            'secret' => $secretKey,
            'token' => $response,
            'ip' => request()->ip(),
        ]);

        return $json !== null && isset($json['status']) && $json['status'] === 'ok';
    }
}

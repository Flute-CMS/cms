<?php

declare(strict_types = 1);

namespace Flute\Core\Legal;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserConsent;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Auth\Services\AuthenticationService;

/**
 * Who accepted which edition of the legal documents, and when. The journal is append-only.
 */
final class Consents
{
    /** Name of the checkbox every consent form posts. */
    public const FIELD = 'legal_consent';

    public const SOURCES = ['register', 'social', 'login', 'purchase'];

    private const HISTORY_LIMIT = 200;

    public function __construct(
        private readonly LegalDocuments $documents,
    ) {
    }

    /**
     * Documents a user must accept. A document the site left as the shipped template
     * is never asked for: consent starts when the owner publishes their own text or address.
     *
     * @return list<string>
     */
    public function required(): array
    {
        if (!filter_var(config('legal.consent.required', false), FILTER_VALIDATE_BOOLEAN)) {
            return [];
        }

        $required = [];
        foreach ((array) config('legal.consent.documents', []) as $document) {
            if (
                is_string($document)
                && !in_array($document, $required, true)
                && $this->documents->isConfigured($document)
            ) {
                $required[] = $document;
            }
        }

        return $required;
    }

    public function reconfirms(): bool
    {
        return filter_var(config('legal.consent.reconfirm', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Required documents the user has not accepted — or, with `reconfirm`, accepted in
     * an edition that is no longer the current one. A row journaled before editions covered
     * every language holds the hash of the one text it was read in and stays valid while that text does.
     *
     * @return list<string>
     */
    public function missing(User $user): array
    {
        $required = $this->required();
        if ($required === []) {
            return [];
        }

        $latest = [];
        $rows = UserConsent::query()
            ->where('user_id', $user->id)
            ->where('document', 'IN', new Parameter($required))
            ->orderBy('id', 'DESC')
            ->fetchAll();
        foreach ($rows as $row) {
            $latest[$row->document] ??= $row;
        }

        $reconfirm = $this->reconfirms();

        return array_values(array_filter(
            $required,
            fn(string $document): bool => (
                !isset($latest[$document])
                || $reconfirm
                && !in_array(
                    $latest[$document]->version,
                    [$this->version($document), $this->version($document, $latest[$document]->locale)],
                    true,
                )
            ),
        ));
    }

    /**
     * @param list<string> $documents
     * @param string $source one of {@see self::SOURCES}
     */
    public function record(User $user, array $documents, string $source, ?string $ip = null): void
    {
        $documents = array_values(array_unique(array_filter($documents, LegalDocuments::exists(...))));
        if ($documents === [] || !in_array($source, self::SOURCES, true)) {
            return;
        }

        $locale = substr(LocaleText::currentLocale(), 0, 8);
        $ip ??= function_exists('request') ? request()->getClientIp() : null;
        $now = new DateTimeImmutable();

        db()
            ->insert('user_consents')
            ->values(array_map(fn(string $document): array => [
                'user_id' => $user->id,
                'document' => $document,
                'version' => $this->version($document),
                'locale' => $locale,
                'source' => $source,
                'ip_hash' => $ip === null || $ip === '' ? null : self::ipHash($ip),
                'accepted_at' => $now,
            ], $documents))
            ->run();
    }

    /** @return list<UserConsent> newest first */
    public function history(User $user): array
    {
        return array_values(
            UserConsent::query()
                ->where('user_id', $user->id)
                ->orderBy('id', 'DESC')
                ->limit(self::HISTORY_LIMIT)
                ->fetchAll(),
        );
    }

    /**
     * Edition of a document: hash of the external address, else of the site's own texts in
     * every language — an edit in any of them is a new edition for everyone. With a locale:
     * the hash of that one text, the way rows were journaled before.
     */
    public function version(string $document, ?string $locale = null): string
    {
        $external = $this->documents->externalUrl($document);
        if ($external !== '') {
            return hash('sha256', 'url:' . $external);
        }
        if ($locale !== null) {
            return hash('sha256', $this->documents->source($document, $locale));
        }

        $texts = $this->documents->stored($document);
        ksort($texts);

        return hash('sha256', (string) json_encode($texts));
    }

    /** The address itself is never stored. */
    public static function ipHash(string $ip): string
    {
        return hash_hmac('sha256', $ip, AuthenticationService::hmacKey());
    }
}

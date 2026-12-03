<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Legal;

use Flute\Core\Legal\LegalDocuments;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClassConstant;

final class LegalDocumentsTest extends FluteTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/legal_config_stub.php';
    }

    public function test_fill_replaces_every_placeholder(): void
    {
        $text = 'Operator {company} of {site_name} ({site_url}), write to {contact_email}. {unknown} stays.';

        $filled = LegalDocuments::fill($text, [
            '{site_name}' => 'Frag Club',
            '{site_url}' => 'https://frag.example',
            '{company}' => 'ИП Иванов',
            '{contact_email}' => 'help@frag.example',
        ]);

        self::assertSame(
            'Operator ИП Иванов of Frag Club (https://frag.example), write to help@frag.example. {unknown} stays.',
            $filled,
        );
    }

    public function test_fill_does_not_recurse_into_substituted_values(): void
    {
        $filled = LegalDocuments::fill('{company}', ['{company}' => '{site_name}', '{site_name}' => 'X']);

        self::assertSame('{site_name}', $filled);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function templates(): iterable
    {
        foreach (['ru', 'en'] as $locale) {
            foreach (LegalDocuments::DOCUMENTS as $document) {
                yield $locale . '/' . $document => [$document, $locale];
            }
        }
    }

    #[DataProvider('templates')]
    public function test_every_template_ships_and_uses_placeholders(string $document, string $locale): void
    {
        $template = ( new LegalDocuments() )->template($document, $locale);

        self::assertNotSame('', trim($template));
        self::assertStringContainsString('{site_name}', $template);
        self::assertStringContainsString('{contact_email}', $template);
    }

    public function test_unknown_locale_falls_back_to_english(): void
    {
        $documents = new LegalDocuments();

        self::assertSame($documents->template('terms', 'en'), $documents->template('terms', 'zz'));
    }

    public function test_unknown_document_has_no_template(): void
    {
        self::assertFalse(LegalDocuments::exists('../../config/database'));
        self::assertSame('', ( new LegalDocuments() )->template('../../config/database', 'en'));
    }

    public function test_every_document_can_be_pointed_at_an_external_page(): void
    {
        $keys = ( new ReflectionClassConstant(LegalDocuments::class, 'EXTERNAL_URL_KEYS') )->getValue();

        self::assertSame(LegalDocuments::DOCUMENTS, array_keys($keys));
        self::assertSame('legal.rules_url', $keys['rules']);
    }

    public function test_a_document_with_its_own_address_has_no_built_in_page_and_links_to_that_address(): void
    {
        $documents = new LegalDocuments();

        LegalDocumentsConfigStub::$values = [];
        self::assertSame(LegalDocuments::DOCUMENTS, $documents->builtIn(), 'no addresses set: every page as before');

        LegalDocumentsConfigStub::$values = [
            'legal.rules_url' => '/rules',
            'lk.oferta_url' => 'https://docs.example/offer',
        ];
        self::assertSame(['terms', 'privacy'], $documents->builtIn(), 'the slug is left to whoever serves the address');
        self::assertSame('https://docs.example/offer', $documents->url('offer'));

        LegalDocumentsConfigStub::$values = ['legal.rules_url' => 'javascript:alert(1)'];
        self::assertSame('', $documents->externalUrl('rules'), 'a link that runs code is never drawn');

        LegalDocumentsConfigStub::$values = [];
    }
}

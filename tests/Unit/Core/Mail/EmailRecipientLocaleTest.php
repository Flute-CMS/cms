<?php

declare(strict_types = 1);

namespace Flute\Core\Mail {
    // Namespace-local stand-ins: the request (translator / app lang) is 'en', the site default is 'de'.
    if (!function_exists(__NAMESPACE__ . '\\translation')) {
        function translation(): object
        {
            return new class {
                public function getLocale(): string
                {
                    return 'en';
                }
            };
        }

        function config(string $key, mixed $default = null): mixed
        {
            return ['lang.locale' => 'de', 'lang.available' => ['en', 'ru', 'de']][$key] ?? $default;
        }

        // @mago-expect lint:function-name — stands in for the global helper of the same name.
        /** Like the real helper: no locale → the request's. */
        function transConfig(string $key, ?string $locale = null): string
        {
            return ['ru' => 'Сайт', 'de' => 'Seite'][$locale ?? 'en'] ?? 'Site';
        }

        // @mago-expect lint:function-name — stands in for the global helper of the same name.
        /** Like the real helper: a {"en":…} map picks the locale, no locale → the request's. */
        function transValue(mixed $value, ?string $locale = null): string
        {
            $map = json_decode((string) $value, true);

            return is_array($map) ? (string) ( $map[$locale ?? 'en'] ?? '' ) : (string) $value;
        }

        function __(string $key, array $replacements = [], ?string $locale = null): string
        {
            return ( $locale ?? 'en' ) . ':' . $key;
        }

        function url(string $path = ''): string
        {
            return 'https://site.test' . $path;
        }

        function template(): object
        {
            return new class {
                public function getBlade(): object
                {
                    return $this;
                }

                /** @param array<string, mixed> $data */
                public function file(string $path, array $data): object
                {
                    return new class($data) {
                        /** @param array<string, mixed> $data */
                        public function __construct(
                            private readonly array $data,
                        ) {
                        }

                        public function render(): string
                        {
                            return 'site=' . (string) ( $this->data['siteName'] ?? '' );
                        }
                    };
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Mail {
    use Flute\Core\Database\Entities\FooterSocial;
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Mail\EmailRenderer;
    use Flute\Core\Mail\EmailTemplateCatalog;
    use Flute\Tests\Support\FluteTestCase;

    final class EmailRecipientLocaleTest extends FluteTestCase
    {
        public function test_mail_renders_in_the_site_locale_not_the_request_locale(): void
        {
            $mail = ( new EmailRenderer() )->render(EmailTemplateCatalog::PASSWORD_RESET, ['name' => 'Eve']);

            self::assertSame('de:auth.reset.subject', $mail['subject']);
            self::assertStringContainsString('site=Seite', $mail['html']);
            self::assertSame('en', \Flute\Core\Mail\translation()->getLocale(), 'request locale untouched');
        }

        public function test_a_russian_user_gets_russian_mail_on_an_english_request(): void
        {
            $user = new User();
            $user->locale = 'ru';

            $mail = ( new EmailRenderer() )->render(
                EmailTemplateCatalog::PASSWORD_RESET,
                ['name' => 'Eve'],
                $user->locale,
            );

            self::assertSame('ru:auth.reset.subject', $mail['subject']);
            self::assertStringContainsString('site=Сайт', $mail['html']);
            self::assertStringContainsString('ru:notification-templates.email.footer', $mail['text']);
        }

        public function test_footer_social_names_are_resolved_in_the_recipient_locale(): void
        {
            $social = new FooterSocial();
            $social->name = '{"en":"Discord","ru":"Дискорд"}';
            $social->url = 'https://discord.gg/flute';

            self::assertSame(
                [['name' => 'Дискорд', 'url' => 'https://discord.gg/flute']],
                EmailRenderer::socialLinks([$social], 'ru'),
            );
        }

        public function test_footer_social_links_follow_the_site_link_rule_and_are_absolute(): void
        {
            $links = [];
            foreach ([
                't.me/site',
                '/discord',
                '//cdn.test/x',
                'mailto:a@b.test',
                '#top',
                'javascript:alert(1)',
            ] as $url) {
                $social = new FooterSocial();
                $social->name = 'x';
                $social->url = $url;
                $links[] = $social;
            }

            self::assertSame(
                ['https://t.me/site', 'https://site.test/discord', 'https://cdn.test/x', 'mailto:a@b.test'],
                array_column(EmailRenderer::socialLinks($links, 'en'), 'url'),
            );
        }

        public function test_an_unknown_user_locale_falls_back_to_the_site_default(): void
        {
            $mail = ( new EmailRenderer() )->render(EmailTemplateCatalog::PASSWORD_RESET, [], 'xx');

            self::assertSame('de:auth.reset.subject', $mail['subject']);
        }
    }
}

<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Starters\StarterSite;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Seed a starter section-based home page (slug "home") via SectionPageService.
 *
 * Idempotent: an existing published "home" or a page named "Home" is left alone.
 * `--replace` overwrites the page with the starter and publishes it, discarding the owner's edits.
 * A published "home" section page takes over GET / as soon as it exists, so seed before content is ready.
 */
class SectionsSeedHomeCommand extends Command
{
    public function __construct(
        private SectionPageService $service,
        private SlugMap $slugMap,
        private SectionRegistry $registry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('sections:seed-home')
            ->setDescription('Seed a starter section-based home page (slug "home"). Idempotent.')
            ->addOption(
                'replace',
                null,
                InputOption::VALUE_NONE,
                'Overwrite an existing home page with the starter content and publish it',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $existingId = $this->slugMap->resolve('home') ?? SectionPage::findOne(['name' => 'Home'])?->id;

        if ($existingId !== null && !$input->getOption('replace')) {
            $io->success('Home section page already exists — nothing to do (use --replace to overwrite it).');

            return Command::SUCCESS;
        }

        try {
            if ($existingId !== null) {
                $page = SectionPage::findByPK($existingId);
                $rev = $this->service->saveDraft($page->id, $this->starter(), (int) $page->revision);
            } else {
                $page = $this->service->create('Home');
                $rev = $this->service->saveDraft($page->id, $this->starter(), 0);
            }
            $this->service->publish($page->id, $rev);
        } catch (Throwable $e) {
            $io->error('Home seed failed: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Seeded home section page id=%d.', $page->id));
        $io->writeln('Public: <info>/home</info>  (GET / serves it while it stays published — theme cutover, no flag)');

        return Command::SUCCESS;
    }

    private function starter(): array
    {
        $serverBlock = StarterSite::serverBlocks()[0];
        $doc = [
            'version' => 1,
            'meta' => ['title' => 'Главная', 'slug' => 'home', 'seo' => ['description' => '']],
            'sections' => [
                [
                    'id' => 'home_hero',
                    'type' => 'hero',
                    'settings' => [
                        'title' => 'Играй вместе с сообществом',
                        'subtitle' => 'Серверы, ивенты и живое общение в одном месте. Заходи, следи за онлайном и собирай команду.',
                        'cta_label' => 'Присоединиться',
                        'cta_url' => '/register',
                        'cta2_label' => $serverBlock !== '' ? 'Все серверы' : '',
                        'cta2_url' => $serverBlock !== '' ? '/servers' : '',
                        'image' => 'assets/img/games/scenes/730.webp',
                    ],
                    'overrides' => ['layout' => ['media' => 'background', 'align' => 'start']],
                ],
                [
                    'id' => 'home_servers',
                    'type' => $serverBlock,
                    'settings' => [
                        'title' => 'Наши серверы',
                        'subtitle' => 'Онлайн обновляется сам. Выбирай, где сейчас веселее.',
                        'limit' => '6',
                    ],
                ],
                [
                    'id' => 'home_features',
                    'type' => 'feature-cards',
                    'settings' => [
                        'title' => 'Почему у нас',
                        'subtitle' => 'Мы следим за порядком, чтобы тебе оставалось только играть.',
                        'columns' => '3',
                        'cards' => [
                            [
                                'icon' => 'sl.linear.shield-check',
                                'title' => 'Честная игра',
                                'text' => 'Античит и живые админы: нарушителей видно сразу.',
                            ],
                            [
                                'icon' => 'sl.linear.users-group-two-rounded',
                                'title' => 'Живое сообщество',
                                'text' => 'Находи тиммейтов, общайся и участвуй в жизни проекта.',
                            ],
                            [
                                'icon' => 'sl.linear.cup-star',
                                'title' => 'Ивенты и розыгрыши',
                                'text' => 'Регулярные события с призами для каждого уровня игры.',
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'home_faq',
                    'type' => 'faq',
                    'settings' => [
                        'title' => 'Частые вопросы',
                        'subtitle' => 'Не нашёл ответ? Напиши в поддержку.',
                        'open_first' => '1',
                        'items' => [
                            [
                                'question' => 'Как начать играть?',
                                'answer' => $serverBlock !== ''
                                    ? 'Выбери сервер из списка выше, скопируй адрес и подключись из игры.'
                                    : 'Скопируй адрес сервера и подключись к нему из игры.',
                            ],
                            [
                                'question' => 'Нужна ли регистрация?',
                                'answer' => 'Играть можно и без неё, но с аккаунтом появятся профиль, статистика и доступ к магазину.',
                            ],
                            [
                                'question' => 'Куда писать, если нашёл нарушителя?',
                                'answer' => 'Отправь жалобу через сайт или напиши администрации в Discord.',
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'home_cta',
                    'type' => 'cta-banner',
                    // A call to sign up means nothing to someone already signed in.
                    'visibility' => ['auth' => 'guest'],
                    'settings' => [
                        'title' => 'Готов присоединиться?',
                        'subtitle' => 'Создай аккаунт за минуту и забирай стартовый бонус.',
                        'cta_label' => 'Создать аккаунт',
                        'cta_url' => '/register',
                        'accent' => '1',
                    ],
                ],
            ],
        ];
        // No module offers a server block: the home page goes without one.
        $doc['sections'] = array_values(array_filter($doc['sections'], static fn(array $s): bool => $s['type'] !== ''));

        $english = [
            '@meta:title' => 'Home',
            'home_hero:title' => 'Play with the community',
            'home_hero:subtitle' => 'Find servers, events and teammates in one place. See who’s online and join a game.',
            'home_hero:cta_label' => 'Join us',
            'home_hero:cta2_label' => 'All servers',
            'home_servers:title' => 'Our servers',
            'home_servers:subtitle' => 'Player counts update automatically. Pick a server and jump in.',
            'home_features:title' => 'Why play here?',
            'home_features:subtitle' => 'We take care of moderation so you can focus on the game.',
            'home_features:cards.0.title' => 'Fair play',
            'home_features:cards.0.text' => 'Anti-cheat tools and active admins help us spot rule violations quickly.',
            'home_features:cards.1.title' => 'An active community',
            'home_features:cards.1.text' => 'Find teammates, chat and get involved in the community.',
            'home_features:cards.2.title' => 'Events and giveaways',
            'home_features:cards.2.text' => 'Regular events with prizes for players of all skill levels.',
            'home_faq:title' => 'Frequently asked questions',
            'home_faq:subtitle' => 'Still have questions? Contact support.',
            'home_faq:items.0.question' => 'How do I start playing?',
            'home_faq:items.0.answer' => $serverBlock !== ''
                ? 'Choose a server from the list above, copy its address and connect in the game.'
                : 'Copy the server address and connect in the game.',
            'home_faq:items.1.question' => 'Do I need an account?',
            'home_faq:items.1.answer' => 'You can play without one. An account gives you a profile, player stats and access to the shop.',
            'home_faq:items.2.question' => 'How do I report a player?',
            'home_faq:items.2.answer' => 'Submit a report on the website or message the admins on Discord.',
            'home_cta:title' => 'Ready to join?',
            'home_cta:subtitle' => 'Create your account in a minute and claim your welcome bonus.',
            'home_cta:cta_label' => 'Create an account',
        ];
        foreach (DocumentTranslations::texts($doc, $this->registry) as $key => $row) {
            if (isset($english[$key])) {
                $doc['i18n']['en'][$key] = ['t' => $english[$key], 'h' => DocumentTranslations::hash($row['text'])];
            }
        }

        return $doc;
    }
}

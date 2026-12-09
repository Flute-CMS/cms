<?php

declare(strict_types = 1);

namespace Flute\Core\Console\Command;

use Flute\Core\Database\Entities\SectionPage;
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
                    ],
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
                        'accent' => '0',
                    ],
                ],
            ],
        ];
        // No module offers a server block: the home page goes without one.
        $doc['sections'] = array_values(array_filter($doc['sections'], static fn(array $s): bool => $s['type'] !== ''));

        return $doc;
    }
}

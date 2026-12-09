<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Cosmetics\Pages;

use Flute\Admin\Packages\AvatarFrames\Support\CosmeticAdmin;
use Flute\Admin\Packages\Cosmetics\Handlers\InstallCosmeticPackAction;
use Flute\Admin\Packages\Cosmetics\Handlers\InstallCosmeticPackFromUrlAction;
use Flute\Admin\Packages\Cosmetics\Handlers\SaveCosmeticPackSourceAction;
use Flute\Admin\Packages\Cosmetics\Handlers\SetCosmeticPackPriceAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Services\CosmeticPackService;
use Flute\Core\Services\CosmeticsService;

/**
 * Built-in frame and effect packs, each filled from the repository the admin names, plus an install-from-URL form; a custom page with no data table.
 */
final class CosmeticPackListPage extends Page
{
    private const URL = '/admin/cosmetic-packs';

    public function title(): ?string
    {
        return 'admin-cosmetics.title.list';
    }

    public function permission(): string|array|null
    {
        return 'admin.boss';
    }

    /**
     * Packs seed frames and effects, so the screen survives while either type is
     * on in Settings → Cosmetics; with both off the direct url closes too.
     */
    public function authorize(PageContext $ctx): bool
    {
        return ( CosmeticsService::framesEnabled() || CosmeticsService::effectsEnabled() ) && parent::authorize($ctx);
    }

    public static function priceModeField(string $packId): string
    {
        return 'price_mode-' . $packId;
    }

    public function schema(PageContext $ctx): Schema
    {
        $service = new CosmeticPackService();

        $cards = [];
        foreach ($service->catalog() as $pack) {
            if (self::kindOf($pack['type'])->enabled()) {
                $cards[] = $this->packCard($pack);
            }
        }

        return Schema::make([
            Component::make('page-header', 'cosmetic-packs-header')->props([
                'title' => 'admin-cosmetics.title.list',
                'description' => 'admin-cosmetics.title.description',
                'icon' => 'sl.linear.crop',
                'docs' => 'appearance/cosmetics#packs',
            ]),
            CosmeticAdmin::tabs(),
            Component::make('grid', 'cosmetic-packs-grid')
                ->props(['columns' => 2, 'gap' => 'md'])
                ->children([...$cards, $this->urlCard()]),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('installPack')
                ->requiresElevation(self::sendsToken(...))
                ->authorize('admin.boss')
                ->handler(InstallCosmeticPackAction::class),
        );

        $registry->register(
            ActionDescriptor::make('setPackPrice')->authorize('admin.boss')->handler(SetCosmeticPackPriceAction::class),
        );

        $registry->register(
            ActionDescriptor::make('savePackSource')
                ->requiresElevation(self::sendsToken(...))
                ->authorize('admin.boss')
                ->handler(SaveCosmeticPackSourceAction::class),
        );

        $registry->register(
            ActionDescriptor::make('installFromUrl')
                ->requiresElevation()
                ->authorize('admin.boss')
                ->handler(InstallCosmeticPackFromUrlAction::class),
        );

        return $registry;
    }

    private static function kindOf(string $type): CosmeticKind
    {
        return match ($type) {
            CosmeticPackService::TYPE_EFFECTS => CosmeticKind::Effect,
            CosmeticPackService::TYPE_PROFILE_FRAMES => CosmeticKind::ProfileFrame,
            default => CosmeticKind::Frame,
        };
    }

    private static function sendsToken(PageContext $ctx): bool
    {
        return trim((string) $ctx->input('token', '')) !== '';
    }

    /**
     * @param array{id: string, type: string, rel: string, status: array<string, mixed>, source: array{repo: string, branch: string, path: string}, default_source: array<string, mixed>, has_token: bool} $pack
     */
    private function packCard(array $pack): Component
    {
        $status = $pack['status'];
        $installed = (bool) ( $status['installed'] ?? false );
        $summary = $installed
            ? __('admin-cosmetics.status.summary', [
                '%seeded%' => (string) ( $status['seeded'] ?? 0 ),
                '%files%' => (string) ( $status['files'] ?? 0 ),
            ])
            : __('admin-cosmetics.status.summary_new');

        return Component::make('card', 'cosmetic-pack-' . $pack['id'])
            ->props([
                'title' => 'admin-cosmetics.types.' . $pack['type'],
                'description' => $summary,
                'icon' => $pack['type'] === CosmeticPackService::TYPE_EFFECTS
                    ? 'sl.linear.magic-stick-3'
                    : 'sl.linear.crop',
            ])
            ->children([
                $this->installForm($pack, $installed, (int) ( $status['files'] ?? 0 ) === 0),
                ...(
                    $installed
                        ? [Component::make('button', 'cosmetic-pack-' . $pack['id'] . '-items')->props([
                            'label' => 'admin-cosmetics.buttons.items',
                            'variant' => 'secondary',
                            'href' => (string) url(CosmeticAdmin::url(self::kindOf($pack['type']))),
                        ])]
                        : []
                ),
            ]);
    }

    /**
     * @param array{id: string, source: array{repo: string, branch: string, path: string}, default_source: array<string, mixed>, has_token: bool} $pack
     */
    private function installForm(array $pack, bool $installed, bool $isEmpty): Form
    {
        $id = $pack['id'];
        $source = $pack['source'];

        $advanced = [
            Input::make('repo', __('admin-cosmetics.source.repo'))
                ->type('url')
                ->value($source['repo'])
                ->placeholder('https://github.com/owner/repo')
                ->help(__('admin-cosmetics.source.repo_help')),
            Input::make('branch', __('admin-cosmetics.source.branch'))->type('text')->value($source['branch']),
            Input::make('path', __('admin-cosmetics.source.path'))->type('text')->value($source['path']),
            Input::make('token', __('admin-cosmetics.source.token'))
                ->type('password')
                ->placeholder($pack['has_token'] ? __('admin-cosmetics.source.token_set') : '')
                ->help(__('admin-cosmetics.source.token_help')),
        ];

        if ($pack['has_token']) {
            $advanced[] = Component::make('button', 'cosmetic-source-' . $id . '-token-remove')->props([
                'type' => 'button',
                'action' => 'savePackSource',
                'params' => ['packId' => $id, 'removeToken' => '1'],
                'variant' => 'ghost',
                'icon' => 'sl.linear.trash-bin-minimalistic',
                'label' => 'admin-cosmetics.source.token_remove',
            ]);
        }

        if ($source != $pack['default_source']) {
            $advanced[] = Component::make('button', 'cosmetic-source-' . $id . '-reset')->props([
                'type' => 'button',
                'action' => 'savePackSource',
                'params' => ['packId' => $id, 'reset' => '1'],
                'variant' => 'ghost',
                'icon' => 'sl.linear.refresh',
                'label' => 'admin-cosmetics.source.reset',
            ]);
        }

        return Form::make('cosmetic-install-' . $id)
            ->action((string) url(self::URL . '?_action=installPack'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                Hidden::make('packId')->value($id),
                // The mode is named per pack: the kit derives radio ids from the name, and every card is on one page.
                ButtonGroup::make(self::priceModeField($id), __('admin-cosmetics.price.label'))->options([
                    'keep' => 'admin-cosmetics.price.keep',
                    'free' => 'admin-cosmetics.price.free',
                    'set' => 'admin-cosmetics.price.set',
                ]),
                Component::make('when', 'cosmetic-price-' . $id)
                    ->props(['field' => self::priceModeField($id), 'value' => 'set'])
                    ->children([
                        Input::make('price', __('admin-cosmetics.price.amount'))
                            ->type('number')
                            ->suffix((string) config('lk.currency_view')),
                    ]),
                ...(
                    $isEmpty && $source['repo'] === ''
                        ? $advanced
                        : [Component::make('disclosure', 'cosmetic-source-' . $id)
                            ->props(['hint' => 'admin-cosmetics.source.hint'])
                            ->children($advanced)]
                ),
                Component::make('button', 'cosmetic-install-' . $id . '-submit')->props([
                    'type' => 'submit',
                    'variant' => 'secondary',
                    'icon' => $installed ? 'sl.linear.refresh' : 'sl.linear.download',
                    'label' => $installed ? 'admin-cosmetics.buttons.sync' : 'admin-cosmetics.buttons.install',
                ]),
            ]);
    }

    private function urlCard(): Component
    {
        $submit = Component::make('button', 'cosmetic-url-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.download',
            'label' => 'admin-cosmetics.url.submit',
        ]);

        $form = Form::make('cosmetic-url-form')
            ->action((string) url(self::URL . '?_action=installFromUrl'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                ButtonGroup::make('type', __('admin-cosmetics.url.fields.type'))->options(array_filter(
                    [
                        CosmeticPackService::TYPE_FRAMES => __('admin-cosmetics.types.frames'),
                        CosmeticPackService::TYPE_EFFECTS => __('admin-cosmetics.types.effects'),
                        CosmeticPackService::TYPE_PROFILE_FRAMES => __('admin-cosmetics.types.profile-frames'),
                    ],
                    static fn(string $type): bool => self::kindOf($type)->enabled(),
                    ARRAY_FILTER_USE_KEY,
                )),
                Input::make('name', __('admin-cosmetics.url.fields.name'))
                    ->type('text')
                    ->placeholder(__('admin-cosmetics.url.fields.name_placeholder'))
                    ->required(),
                Input::make('url', __('admin-cosmetics.url.fields.url'))
                    ->type('text')
                    ->placeholder('https://example.com/pack.zip')
                    ->help(__('admin-cosmetics.url.fields.url_help'))
                    ->required(),
                $submit,
            ])
            ->rules([
                'name' => ['required', 'max:255'],
                'url' => ['required'],
            ]);

        return Component::make('card', 'cosmetic-url-card')
            ->props([
                'title' => 'admin-cosmetics.url.title',
                'description' => 'admin-cosmetics.url.rights',
                'icon' => 'sl.linear.link',
            ])
            ->children([$form]);
    }
}

<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Handlers;

use Flute\Admin\Packages\Translations\Pages\TranslationsPage;
use Flute\Admin\Packages\Translations\Support\TranslationRows;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Localization\LocaleText;
use InvalidArgumentException;
use Throwable;

/**
 * Saves t[<source>:<id>][<locale>] cells; each write goes through its source's permission and record gate.
 * `ui:` keys are interface phrases (Translations → Interface).
 */
final class SaveTranslationsAction
{
    private const MAX_TEXT = 200000;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $posted = $ctx->input('t', []);
        if (!is_array($posted)) {
            $posted = [];
        }

        $scope = array_key_exists('ui', $this->sourcesOf($posted)) ? 'interface' : 'content';
        $sources = TranslationRows::sources($ctx, $scope);
        $current = [];
        foreach (TranslationRows::all($ctx, $scope) as $row) {
            $current[$row['key']] = $row['map'];
        }

        $saved = 0;
        $failed = 0;
        $reason = '';

        foreach ($posted as $key => $texts) {
            $key = (string) $key;
            if (!array_key_exists($key, $current) || !is_array($texts)) {
                continue;
            }

            $texts = array_map(static fn(mixed $text): string => is_scalar($text)
                ? mb_substr((string) $text, 0, self::MAX_TEXT)
                : '', $texts);
            $map = LocaleText::merge($current[$key], $texts);
            if ($map === $current[$key]) {
                continue;
            }

            [$sourceKey, $id] = explode(':', $key, 2);

            try {
                $sources[$sourceKey]->write($id, $map);
                $saved++;
            } catch (InvalidArgumentException $e) {
                $reason = $reason ?: $e->getMessage();
                $failed++;
            } catch (Throwable $e) {
                logs()->warning('Translation save failed for ' . $key . ': ' . $e->getMessage());
                $failed++;
            }
        }

        if ($saved > 0) {
            if ($scope === 'content') {
                TranslationRows::refreshCount();
            }
            ( new AdminAuditRecorder() )->record('admin.translations.saved', 'translations', 'bulk', [
                ':count' => $saved,
            ]);
        }

        $result = ActionResult::make()->toast(
            $failed > 0
                ? __('admin-translations.messages.partial', [':saved' => $saved, ':failed' => $failed])
                . ( $reason !== '' ? ' ' . $reason : '' )
                : __('admin-translations.messages.saved', [':count' => $saved]),
            $failed > 0 ? 'warning' : 'success',
        );

        // A rejected phrase stays in its cell for the admin to fix: no reload.
        if ($failed > 0) {
            return $result->withDedicatedAudit();
        }

        return $result
            ->markClean('translations-form')
            ->location((string) url($this->back($ctx)))
            ->withDedicatedAudit();
    }

    /**
     * @param array<array-key, mixed> $posted
     * @return array<string, true>
     */
    private function sourcesOf(array $posted): array
    {
        $out = [];
        foreach (array_keys($posted) as $key) {
            $out[explode(':', (string) $key, 2)[0]] = true;
        }

        return $out;
    }

    /** The screen the admin saved from (scope, tab, search, page), never another URL. */
    private function back(PageContext $ctx): string
    {
        $back = (string) $ctx->input('_back', '');

        return preg_match('~^' . preg_quote(TranslationsPage::URL, '~') . '(?:/interface)?(?:\?[^\s#]*)?$~', $back)
        === 1
            ? $back
            : TranslationsPage::URL;
    }
}

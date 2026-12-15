<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Handlers;

use Cycle\ORM\EntityManager;
use Flute\Admin\Packages\Redirects\Support\ClearsRedirectCache;
use Flute\Admin\Packages\Redirects\Support\ConditionCatalog;
use Flute\Admin\Packages\Redirects\Support\ConditionValidator;
use Flute\Admin\Packages\Redirects\Support\RedirectTargetCheck;
use Flute\Admin\Packages\Redirects\Surfaces\RedirectFormSurface;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\ConditionGroup;
use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Database\Entities\RedirectCondition;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Core\Support\RedirectChain;

/**
 * The condition tree is replaced, not merged: an emptied editor really clears the rule's conditions.
 * URLs are normalised to the rooted form the resolver matches literally, or the rule can never match.
 */
final class SaveRedirectAction
{
    use ClearsRedirectCache;

    private const MAX_URL = 255;
    private const CONFIRM = 'admin.redirects.confirm_target';

    public function __invoke(PageContext $ctx): ActionResult
    {
        $fromUrl = $this->normalizePath((string) $ctx->input('from_url', ''));
        $toUrl = $this->normalizeTarget((string) $ctx->input('to_url', ''));

        $errors = [];
        if ($fromUrl === '') {
            $errors['from_url'] = __('admin-redirects.messages.from_url_required');
        }
        if ($toUrl === '') {
            $errors['to_url'] = __('admin-redirects.messages.to_url_required');
        }
        foreach (['from_url' => $fromUrl, 'to_url' => $toUrl] as $field => $url) {
            if (preg_match('~\s~u', $url) === 1) {
                $errors[$field] = __('admin-redirects.messages.url_spaces');
            } elseif (mb_strlen($url) > self::MAX_URL) {
                $errors[$field] = __('validator.max-str-len', [
                    'attribute' => __('admin-redirects.fields.' . $field . '.label'),
                    'max' => self::MAX_URL,
                ]);
            }
        }
        if ($errors === [] && $fromUrl === $toUrl) {
            $errors['to_url'] = __('admin-redirects.messages.same_urls');
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $posted = $this->parseConditions($ctx->input('conditions'));

        // An unfinished row must refuse the save: the resolver reads an empty value as "always true".
        if ($posted['incomplete']) {
            return ActionResult::make()->validationErrors([
                '_form' => __('admin-redirects.messages.condition_incomplete'),
            ]);
        }

        $groups = $posted['groups'];

        $problem = ConditionValidator::firstProblem($groups);
        if ($problem !== null) {
            return ActionResult::make()->validationErrors(['_form' => $problem]);
        }

        $id = (int) $ctx->input('id');

        if ($groups === [] && $this->loops($id, $fromUrl, $toUrl)) {
            return ActionResult::make()->validationErrors(['to_url' => __('admin-redirects.status.loop_help')]);
        }

        // A target that ends in a 404 is asked about once; the second submit with the same address saves.
        $targetIssue = ( new RedirectTargetCheck() )->issueFor($toUrl);
        if ($targetIssue !== null && session()->get(self::CONFIRM) !== $toUrl) {
            session()->set(self::CONFIRM, $toUrl);

            return ActionResult::make()->fieldWarnings([
                'to_url' => __('admin-redirects.messages.' . $targetIssue . '_confirm'),
            ]);
        }
        session()->remove(self::CONFIRM);

        $em = new EntityManager(orm());

        if ($id > 0) {
            /** @var Redirect|null $redirect */
            $redirect = rep(Redirect::class)
                ->select()
                ->load('conditionGroups')
                ->load('conditionGroups.conditions')
                ->wherePK($id)
                ->fetchOne();

            if ($redirect === null) {
                return ActionResult::make()->validationErrors(['_form' => __('admin-redirects.messages.not_found')]);
            }

            // The id comes from the form body: re-authorize before mutating. Falls back to admin.redirects until a RedirectPolicy exists.
            app(AdminAuthorization::class)->authorizeRecord($redirect, 'redirects.update', 'admin.redirects');

            foreach ($redirect->conditionGroups as $group) {
                foreach ($group->conditions as $condition) {
                    $em->delete($condition);
                }
                $em->delete($group);
            }

            $redirect->fromUrl = $fromUrl;
            $redirect->toUrl = $toUrl;
            $redirect->removeConditions();

            $action = 'admin.redirect.updated';
            $message = __('admin-redirects.messages.update_success');
        } else {
            $redirect = new Redirect($fromUrl, $toUrl);

            $action = 'admin.redirect.created';
            $message = __('admin-redirects.messages.save_success');
        }

        $redirect->statusCode = (string) $ctx->input('status_code', '302') === '301' ? 301 : 302;

        $em->persist($redirect);
        $this->attachConditions($em, $redirect, $groups);
        $em->run();

        ( new ContentAuditRecorder() )->redirect($action, $redirect, ['conditions' => count($groups)]);

        $this->clearRedirectCache();

        $result = $targetIssue === null
            ? ActionResult::make()->toastWithAction($message, __('def.open'), (string) url($fromUrl))
            : ActionResult::make()->toastWithAction(
                __('admin-redirects.status.' . $targetIssue . '_help'),
                __('def.open'),
                (string) url($fromUrl),
                'warning',
                $message,
            );

        return $result
            ->closeSurface(RedirectFormSurface::ID)
            ->reload('redirects-table')
            // Counters live in their own fragment; reload it or they show pre-mutation numbers.
            ->reload('redirects-tabs')
            ->withDedicatedAudit();
    }

    private function loops(int $id, string $from, string $to): bool
    {
        $targets = [];

        foreach (Redirect::query()->load('conditionGroups')->fetchAll() as $rule) {
            if ($rule->id !== $id && $rule->conditionGroups === []) {
                $targets[RedirectsListener::decoded($rule->fromUrl)] ??= $rule->toUrl;
            }
        }

        return RedirectChain::loops(RedirectsListener::decoded($from), $to, $targets);
    }

    /**
     * Editor state to condition groups; `incomplete` flags a row with no value or slot name, which would widen the rule.
     *
     * @return array{groups: list<list<array{type: string, operator: string, value: string}>>, incomplete: bool}
     */
    private function parseConditions(mixed $posted): array
    {
        if (!is_array($posted)) {
            return ['groups' => [], 'incomplete' => false];
        }

        $groups = [];
        $incomplete = false;

        foreach ($posted as $rows) {
            if (!is_array($rows)) {
                continue;
            }

            $conditions = [];

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $type = ConditionCatalog::encode((string) ( $row['kind'] ?? '' ), (string) ( $row['name'] ?? '' ));
                $operator = trim((string) ( $row['operator'] ?? '' ));
                $value = trim((string) ( $row['value'] ?? '' ));

                if ($type === null || $value === '' || !ConditionCatalog::isOperator($operator)) {
                    $incomplete = true;
                    continue;
                }

                $conditions[] = ['type' => $type, 'operator' => $operator, 'value' => $value];
            }

            if ($conditions !== []) {
                $groups[] = $conditions;
            }
        }

        return ['groups' => $groups, 'incomplete' => $incomplete];
    }

    /**
     * @param list<list<array{type: string, operator: string, value: string}>> $groups
     */
    private function attachConditions(EntityManager $em, Redirect $redirect, array $groups): void
    {
        foreach ($groups as $conditions) {
            $group = new ConditionGroup();
            $group->redirect = $redirect;

            foreach ($conditions as $condition) {
                $group->addCondition(
                    new RedirectCondition($condition['type'], $condition['value'], $condition['operator']),
                );
            }

            $redirect->addConditionGroup($group);
            $em->persist($group);
        }
    }

    /**
     * The resolver matches the request URI literally, so a rule has to be stored
     * as a rooted path.
     */
    private function normalizePath(string $url): string
    {
        $url = trim($url);

        if ($url === '' || str_starts_with($url, '/')) {
            return $url;
        }

        return '/' . $url;
    }

    private function normalizeTarget(string $url): string
    {
        $url = trim($url);

        if ($url === '' || preg_match('~^(https?:)?//~i', $url) === 1) {
            return $url;
        }

        return $this->normalizePath($url);
    }
}

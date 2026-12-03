<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Search\Controllers;

use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select\Repository;
use Flute\Admin\Packages\Search\SelectRegistry;
use Flute\Admin\UI\Support\SelectOptionsBuilder;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\PlayerService;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function mb_strlen;
use function trim;

class AdminSelectController
{
    protected SelectRegistry $registry;

    protected ORMInterface $orm;

    public function __construct(SelectRegistry $registry, ORMInterface $orm)
    {
        $this->registry = $registry;
        $this->orm = $orm;
    }

    public function search(FluteRequest $request): JsonResponse
    {
        $text = static fn(string $key): string => is_string($value = $request->input($key)) ? $value : '';
        $alias = $text('entity');
        $query = trim($text('query'));
        $page = max(1, (int) $request->input('page', 1));

        $config = $this->registry->get($alias);
        if (!$config) {
            return response()->json(['error' => 'Unknown entity'], Response::HTTP_FORBIDDEN);
        }

        if (!$this->registry->canUserAccessAlias($alias)) {
            return response()->json(['error' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        }

        // A source that finds its rows itself: what it matches lives outside the entity's own columns.
        if (isset($config['rows']) && is_callable($config['rows'])) {
            return response()->json(array_values($config['rows']($query, $page)));
        }

        $class = $config['class'];
        $displayField = $config['displayField'];
        $valueField = $config['valueField'] ?? 'id';
        $limit = $config['limit'] ?? 20;
        $extraFields = $config['extraFields'] ?? [];
        $optionView = $config['optionView'] ?? null;
        $itemView = $config['itemView'] ?? null;

        $requestExtraFields = $text('extraFields');
        if ($requestExtraFields !== '') {
            $parsed = json_decode($requestExtraFields, true);
            if (is_array($parsed)) {
                // The request may only narrow the allow-list: public entity properties would leak hashes and secrets otherwise.
                $extraFields = array_values(array_intersect($extraFields, $parsed));
            }
        }

        $requestOptionView = $text('optionView');
        $requestItemView = $text('itemView');
        if ($requestOptionView !== '' && $this->isAllowedView($requestOptionView)) {
            $optionView = $requestOptionView;
        }
        if ($requestItemView !== '' && $this->isAllowedView($requestItemView)) {
            $itemView = $requestItemView;
        }

        if (mb_strlen($query) < 2 && $query !== '') {
            return response()->json([]);
        }

        // A source that finds its rows itself: what it matches lives outside the entity's own columns.
        if (isset($config['rows']) && is_callable($config['rows'])) {
            return response()->json(array_values($config['rows']($query, $page)));
        }

        /** @var Repository $repository */
        $repository = $this->orm->getRepository($class);
        $select = $repository->select();

        if (!empty($config['scope']) && is_callable($config['scope'])) {
            $config['scope']($select);
        }

        $searchFields = $config['searchFields'] ?? [];
        if ($query !== '') {
            $escapedQuery = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query);
            $pattern = empty($config['prefix']) ? "%{$escapedQuery}%" : "{$escapedQuery}%";
            $select->where(static function ($q) use ($searchFields, $pattern) {
                foreach ($searchFields as $field) {
                    $q->orWhere($field, 'LIKE', $pattern);
                }
            });
        }

        $displayField ??= 'name';

        if ($query === '') {
            $preloadLimit = $config['preloadLimit'] ?? $limit;
            $select->limit($preloadLimit);
            $select->offset(( $page - 1 ) * $preloadLimit);
            $select->orderBy('id', 'DESC');
        } else {
            $select->limit($limit);
            $select->offset(( $page - 1 ) * $limit);
            if ($displayField) {
                $select->orderBy($displayField, 'ASC');
            }
        }

        if ($class === Player::class) {
            $select->load('identities');
        }

        $items = $select->fetchAll();

        if ($class === Player::class) {
            // Warms the linked-account memo the option views read: one query for the page, not one per row.
            PlayerService::linkedUsers(array_values(array_filter(
                $items,
                static fn(object $item): bool => $item instanceof Player,
            )));
        }

        $results = [];

        foreach ($items as $item) {
            $text = $item->{$displayField};
            $value = $item->{$valueField};

            $row = [
                'value' => $value,
                'text' => $text,
            ];

            foreach ($extraFields as $field) {
                if (isset($item->{$field})) {
                    $row[$field] = SelectOptionsBuilder::metaValue($field, $item->{$field});
                }
            }

            try {
                if ($optionView) {
                    $row['optionHtml'] = view($optionView, [
                        'item' => $item,
                        'text' => $text,
                        'value' => $value,
                    ])->render();
                }

                if ($itemView) {
                    $row['itemHtml'] = view($itemView, [
                        'item' => $item,
                        'text' => $text,
                        'value' => $value,
                    ])->render();
                }
            } catch (Throwable $e) {
                logs()->warning($e);
            }

            $results[] = $row;
        }

        return response()->json($results);
    }

    /**
     * Only allow views from admin namespace to prevent arbitrary view rendering.
     */
    protected function isAllowedView(string $view): bool
    {
        if (!str_starts_with($view, 'admin::')) {
            return false;
        }

        $name = substr($view, strlen('admin::'));

        return (
            $name !== ''
            && !str_contains($name, '..')
            && !str_contains($name, '\\')
            && !str_contains($name, '//')
            && preg_match('/^[A-Za-z0-9_\/.-]+$/', $name) === 1
        );
    }
}
